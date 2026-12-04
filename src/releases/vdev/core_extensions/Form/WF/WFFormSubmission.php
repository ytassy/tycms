<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\WF;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\AutomationPrincipalType;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\AutomationTrigger;
use YTassy\Tycms\CoreExts\Core\Event\EventActorType;
use YTassy\Tycms\CoreExts\Core\Event\EventAudience;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Traits\TraitCoreSharedHelpers;
use YTassy\Tycms\CoreExts\Core\Captcha\PowCaptchaProvider;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Captcha\CaptchaException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Captcha\ICaptchaProvider;
use YTassy\Tycms\CoreExts\Form\Definition\LocalizedText;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormRendererMode;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Runtime\FormCaptchaContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Runtime\FormRuntimeContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Runtime\FormRuntimeException;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Runtime\FormSubmissionToken;
use YTassy\Tycms\CoreExts\Form\Permissions;
use YTassy\Tycms\CoreExts\Form\Plugin;
use YTassy\Tycms\CoreExts\Form\Traits\TraitFormHelpers;
use YTassy\Tycms\WF\BaseWF;

/**
 * Soumission publique d'une réponse.
 *
 * Le WF recharge la définition et la version depuis le jeton signé : le
 * navigateur ne choisit ni le formulaire, ni la version, ni l'hôte. Il vérifie
 * l'état, l'authentification demandée, la cardinalité et la limitation de débit
 * avant de normaliser les réponses et de les persister.
 */
final class WFFormSubmission extends BaseWF
{
    use TraitCoreSharedHelpers;
    use TraitFormHelpers;

    private const MAX_PAYLOAD_BYTES = 524_288;
    private const RATE_WINDOW_SECONDS = 600;
    private const RATE_LIMIT = 10;

    /**
     * @param array<string, mixed> $answers
     * @return array<string, mixed>
     *
     * @throws FormRuntimeException
     */
    public function submit(
        string $token,
        array $answers,
        ?string $captchaChallengeId = null,
        ?string $captchaNonce = null,
    ): array {
        $encoded = json_encode($answers, JSON_UNESCAPED_UNICODE);

        if ($encoded === false || strlen($encoded) > self::MAX_PAYLOAD_BYTES) {
            throw new FormRuntimeException('payload_too_large');
        }

        $tokenService = $this->tokenService();
        $claims = $tokenService->verify($token);

        // Le jeton n'est valable que dans la session qui l'a reçu.
        $fingerprint = $tokenService->sessionFingerprint($this->session->getCsrfToken());

        if (!is_string($claims['session_fingerprint'] ?? null)
            || !hash_equals($fingerprint, $claims['session_fingerprint'])) {
            throw new FormRuntimeException('session_mismatch');
        }

        $plugin = $this->formPlugin();

        if ($plugin === null) {
            throw new FormRuntimeException('extension_unavailable');
        }

        // L'ordre de verrouillage commence toujours par la définition.
        $definition = $this->formDefinitionHelper->findByIdForUpdate((int) $claims['form_id']);

        if ($definition === null || $definition->status !== 'active') {
            throw new FormRuntimeException('form_unavailable');
        }

        $version = $this->formVersionHelper->findById((int) $claims['version_id']);

        if ($version === null || $version->status !== 'published' || $version->form_id !== $definition->id) {
            throw new FormRuntimeException('version_unavailable');
        }

        $content = $this->formVersionHelper->decode($version->content);
        $settings = is_array($content['settings'] ?? null) ? $content['settings'] : [];
        $userId = $this->session->getUserId();

        if (($settings['require_authentication'] ?? false) === true && $userId === null) {
            throw new FormRuntimeException('authentication_required');
        }

        if (($settings['one_response_per_user'] ?? false) === true) {
            if ($userId === null) {
                throw new FormRuntimeException('authentication_required');
            }

            if ($this->formResponseHelper->findSubmittedByRespondent($definition->id, $userId) !== null) {
                throw new FormRuntimeException('already_responded');
            }
        }

        // L'empreinte de débit ne conserve pas l'adresse IP en clair.
        $secret = (string) ($this->app->getConf()->secret ?? '');
        $bucket = $this->formRateLimiter->fingerprint($secret, $definition->id, self::RATE_WINDOW_SECONDS);

        if (!$this->formRateLimiter->hit($bucket, 'submission', self::RATE_WINDOW_SECONDS, self::RATE_LIMIT)) {
            throw new FormRuntimeException('throttled');
        }

        $locale = $this->defaultLocale($definition->space_id);
        $binding = [
            'owner_extension' => (string) ($claims['owner_extension'] ?? ''),
            'owner_type' => (string) ($claims['owner_type'] ?? ''),
            'owner_id' => (string) ($claims['owner_id'] ?? ''),
        ];

        // Rejouer la préparation à la soumission garantit que l'option choisie
        // existe encore et que la version n'est pas devenue indisponible.
        $content = $plugin->getPublicRuntime()->prepareRuntimeContent(
            $content,
            $locale,
            $definition->space_id,
            [
                ...$binding,
                'form_id' => $definition->id,
                'version_id' => $version->id,
                'visitor_user_id' => $userId,
                'run_preparation' => true,
            ],
        );
        $plugin->getPublicRuntime()->assertAvailable($content);

        $context = new FormRuntimeContext(
            content: $content,
            mode: FormRendererMode::CREATE,
            locale: $locale,
            spaceId: $definition->space_id,
            userId: $userId,
            serverData: [
                'owner_extension' => (string) ($claims['owner_extension'] ?? ''),
                'owner_type' => (string) ($claims['owner_type'] ?? ''),
                'owner_id' => (string) ($claims['owner_id'] ?? ''),
            ],
        );

        $result = $plugin->getRuntimeEngine()->normalize($answers, $context);

        if (!$result->isValid()) {
            return ['submitted' => false, 'errors' => $result->errors()];
        }

        // Le challenge est consommé seulement après toutes les validations
        // métier, juste avant l'insertion de la réponse et dans la même
        // transaction. Une erreur de saisie ne le consomme donc pas.
        if (FormCaptchaContext::declaresCaptcha($content)) {
            $this->verifyCaptcha(
                $claims,
                $captchaChallengeId,
                $captchaNonce,
            );
        }

        $storeResponses = ($content['settings']['store_responses'] ?? true) !== false;
        $responseId = null;

        if ($storeResponses) {
            try {
                $responseId = $plugin->getResponseService()->createSubmitted(
                    $definition,
                    $version,
                    $result->answers(),
                    $userId,
                    $tokenService->hash($token),
                    $binding,
                );
            } catch (FormRuntimeException $exception) {
                // Un rejeu du même jeton renvoie le même succès sans doublon et
                // sans réémettre d'événement, de notification ni de scénario.
                if ($exception->errorCode !== 'duplicate_submission') {
                    throw $exception;
                }

                return [
                    'submitted' => true,
                    'message' => $this->successMessage($content, $locale, $definition->space_id),
                ];
            }

            $this->coreEventEmitter->emit(
                type: 'form.response.submitted',
                spaceId: $definition->space_id,
                data: [
                    'form' => ['id' => $definition->id, 'title' => $definition->admin_title],
                    'version' => ['id' => $version->id, 'number' => $version->version_number],
                    'response' => ['id' => $responseId, 'status' => 'submitted'],
                ],
                audience: EventAudience::globalPermission(Permissions::RESPONSE_READ, $definition->space_id),
                actorId: $userId,
                actorType: $userId === null ? EventActorType::ANONYMOUS : EventActorType::USER,
                subjectType: 'form_response',
                subjectId: $responseId,
            );

            $this->logInfo('Réponse soumise.', [
                'space_id' => $definition->space_id,
                'form_id' => $definition->id,
                'version_id' => $version->id,
                'response_id' => $responseId,
            ], 'FORM_RESPONSE_SUBMITTED', 'form');
        } elseif (!$plugin->getResponseService()->consumeToken(
            $tokenService->hash($token),
            $definition->space_id,
            $definition->id,
            $version->id,
        )) {
            // Le jeton a déjà été consommé, y compris si une réponse a été
            // supprimée entre-temps.
            return [
                'submitted' => true,
                'message' => $this->successMessage($content, $locale, $definition->space_id),
            ];
        }

        $automation = $this->runSubmissionScenarios(
            $content,
            $definition,
            $version,
            $result->answers(),
            $responseId,
            $binding,
            $userId,
            $locale,
        );

        $message = $this->successMessage($content, $locale, $definition->space_id);

        $showAutomation = ($content['settings']['show_scenario_result'] ?? false) === true
            || ($automation['status'] ?? 'success') !== 'success';
        $automation['show'] = $showAutomation;

        if ($showAutomation
            && is_string($automation['output'] ?? null)
            && $automation['output'] !== '') {
            // Une valeur scalaire est ajoutée au message de succès. Une map
            // `res::*` passe par l'alerte dédiée du composant public.
            $message .= '<p>' . htmlspecialchars($automation['output'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
        }

        return [
            'submitted' => true,
            'message' => $message,
            'automation' => $automation,
        ];
    }

    /**
     * Exécute les scénarios de soumission et retourne leur résultat commun.
     *
     * Le run reste dans la transaction de la route : la réponse est écrite
     * avant, mais n'est validée qu'au commit. Un échec de scénario ne lève pas
     * d'exception : la réponse reste valide et le formulaire affiche l'erreur.
     *
     * @param array<string, mixed> $content
     * @param array<string, mixed> $answers
     * @param array{owner_extension: string, owner_type: string, owner_id: string}|null $binding
     * @return array{status: string, message: ?string, output: ?string, level: string}
     */
    private function runSubmissionScenarios(
        array $content,
        \YTassy\Tycms\CoreExts\Form\Models\FormDefinition $definition,
        \YTassy\Tycms\CoreExts\Form\Models\FormVersion $version,
        array $answers,
        ?int $responseId,
        ?array $binding,
        ?int $userId,
        string $locale,
    ): array {
        $key = $content['automations']['submission_scenario'] ?? null;

        // Compatibilité transitoire avec le brouillon qui avait une liste.
        if (!is_string($key) && is_array($content['automations']['submission_scenarios'] ?? null)) {
            $key = $content['automations']['submission_scenarios'][0] ?? null;
        }

        if (!is_string($key) || $key === '') {
            return ['status' => 'success', 'message' => null, 'output' => null, 'level' => 'SUCCESS'];
        }

        $automationPlugin = $this->app->getExtensions()['plg_automation'] ?? null;

        if ($automationPlugin === null) {
            $this->logWarning('Automatisation de soumission indisponible.', [
                'space_id' => $definition->space_id,
                'form_id' => $definition->id,
                'version_id' => $version->id,
            ], 'FORM_AUTOMATION_UNAVAILABLE', 'form');

            return [
                'status' => 'failed',
                'message' => 'Le scénario de soumission n’est pas disponible.',
                'output' => null,
                'level' => 'ERROR',
            ];
        }

        $trigger = $this->getSharedExtensionsClass(AutomationTrigger::class);
        $payload = [
            'space_id' => $definition->space_id,
            'form_id' => $definition->id,
            'version_id' => $version->id,
            'response_id' => $responseId,
            'locale' => $locale,
            'owner_extension' => $binding['owner_extension'] ?? '',
            'owner_type' => $binding['owner_type'] ?? '',
            'owner_id' => $binding['owner_id'] ?? '',
        ];

        // Les valeurs sont toujours disponibles dans le scénario, que la
        // réponse soit enregistrée ou non. Elles sont indexées par nom
        // technique stable ; `form::getAnswer` reste disponible pour une
        // lecture ciblée d'une réponse enregistrée.
        $payload['answers'] = $this->scenarioAnswers($content, $answers);

        $principalType = $userId === null ? AutomationPrincipalType::ANONYMOUS : AutomationPrincipalType::USER;

        try {
            $eventId = $trigger->emit(
                $definition->space_id,
                'form.response.submitted',
                $payload,
                $principalType,
                $userId,
                $key,
            );

            if ($eventId === null) {
                $this->logWarning('Émission du scénario de soumission refusée.', [
                    'space_id' => $definition->space_id,
                    'form_id' => $definition->id,
                    'version_id' => $version->id,
                ], 'FORM_AUTOMATION_UNAVAILABLE', 'form');

                return [
                    'status' => 'failed',
                    'message' => 'Le scénario de soumission n’a pas pu être émis.',
                    'output' => null,
                    'level' => 'ERROR',
                ];
            }

            $results = $trigger->drainEvent($eventId);
            $result = $results[0] ?? null;

            if (!is_array($result) || ($result['status'] ?? '') !== 'success') {
                $this->logWarning('Scénario de soumission en échec.', [
                    'space_id' => $definition->space_id,
                    'form_id' => $definition->id,
                    'version_id' => $version->id,
                ], 'FORM_AUTOMATION_FAILED', 'form');

                return [
                    'status' => 'failed',
                    'message' => is_string($result['message'] ?? null) && $result['message'] !== ''
                        ? $result['message']
                        : 'Le scénario de soumission a échoué.',
                    'output' => null,
                    'level' => 'ERROR',
                ];
            }

            $output = $result['output'] ?? null;

            // `res::warning`, `res::info`, etc. retournent une map au format
            // ApiResponse. Son message est le texte à afficher et son niveau
            // choisit la couleur de l'alerte.
            if (is_array($output) && is_string($output['message'] ?? null)) {
                return [
                    'status' => 'success',
                    'message' => $output['message'],
                    'output' => null,
                    'level' => is_string($output['message_level'] ?? null)
                        ? strtoupper($output['message_level'])
                        : 'INFO',
                ];
            }

            return [
                'status' => 'success',
                'message' => null,
                'output' => is_string($output) || is_int($output) || is_float($output) || is_bool($output)
                    ? (string) $output
                    : null,
                'level' => 'SUCCESS',
            ];
        } catch (\Throwable $exception) {
            $this->logWarning('Scénario de soumission en échec.', [
                'space_id' => $definition->space_id,
                'form_id' => $definition->id,
                'version_id' => $version->id,
            ], 'FORM_AUTOMATION_FAILED', 'form');
            $this->logException($exception);

            return [
                'status' => 'failed',
                'message' => 'Le scénario de soumission a échoué.',
                'output' => null,
                'level' => 'ERROR',
            ];
        }
    }

    /**
     * @param array<string, mixed> $content
     * @param array<string, mixed> $answers
     * @return array<string, scalar|array<mixed>|null>
     */
    private function scenarioAnswers(array $content, array $answers): array
    {
        $result = [];

        foreach ($content['pages'] ?? [] as $page) {
            foreach ($page['sections'] ?? [] as $section) {
                foreach ($section['elements'] ?? [] as $element) {
                    if (($element['kind'] ?? null) !== 'question' || !is_string($element['technical_name'] ?? null)) {
                        continue;
                    }

                    $value = $answers[$element['id']] ?? null;

                    if ($value !== null) {
                        $result[$element['technical_name']] = $value;
                    }
                }
            }
        }

        return $result;
    }

    /**
     * Vérifie et consomme le challenge lié à cette soumission.
     *
     * Le contexte vient du jeton, jamais du corps de la requête : une preuve
     * obtenue pour un autre formulaire ou une autre version est refusée.
     *
     * @param array<string, mixed> $claims
     *
     * @throws FormRuntimeException
     */
    private function verifyCaptcha(array $claims, ?string $challengeId, ?string $nonce): void
    {
        if ($challengeId === null || trim($challengeId) === '' || $nonce === null || trim($nonce) === '') {
            throw new FormRuntimeException('captcha_required');
        }

        $provider = $this->app->getOrAddSharedExtensionsClass(PowCaptchaProvider::class);

        if (!$provider instanceof ICaptchaProvider) {
            throw new FormRuntimeException('captcha_unavailable');
        }

        try {
            $verification = $provider->verifyAndConsume(
                $challengeId,
                $nonce,
                FormCaptchaContext::PURPOSE,
                FormCaptchaContext::fromClaims($claims),
            );
        } catch (CaptchaException $exception) {
            $this->logWarning('Captcha indisponible pendant une soumission.', [
                'form_id' => (int) ($claims['form_id'] ?? 0),
                'version_id' => (int) ($claims['version_id'] ?? 0),
            ], 'FORM_CAPTCHA_UNAVAILABLE', 'form');

            throw new FormRuntimeException('captcha_unavailable');
        }

        if (!$verification->valid) {
            // Le détail exact n'est jamais renvoyé au navigateur.
            throw new FormRuntimeException('captcha_invalid');
        }
    }

    private function tokenService(): FormSubmissionToken
    {
        return new FormSubmissionToken((string) ($this->app->getConf()->secret ?? ''));
    }

    private function successMessage(array $content, string $locale, int $spaceId): string
    {
        $selected = LocalizedText::resolve($content['settings']['success_message'] ?? '', $locale);

        return $this->coreLanguageProjectionHelper->projectLocalizedTextValue($selected, $locale, $spaceId);
    }

    private function defaultLocale(int $spaceId): string
    {
        $locale = $this->coreSpaceLanguageHelper->getDefaultLocale($spaceId);

        return $locale !== '' ? $locale : 'fr';
    }

    private function formPlugin(): ?Plugin
    {
        $plugin = $this->app->getExtensions()['plg_form'] ?? null;

        return $plugin instanceof Plugin ? $plugin : null;
    }
}
