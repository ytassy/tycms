<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\WF;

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

        // Les conditions et les options dynamiques ne sont pas encore livrées :
        // une version qui en dépend est refusée plutôt que mal interprétée.
        $plugin->getPublicRuntime()->assertAvailable($content);

        // L'empreinte de débit ne conserve pas l'adresse IP en clair.
        $secret = (string) ($this->app->getConf()->secret ?? '');
        $bucket = $this->formRateLimiter->fingerprint($secret, $definition->id, self::RATE_WINDOW_SECONDS);

        if (!$this->formRateLimiter->hit($bucket, 'submission', self::RATE_WINDOW_SECONDS, self::RATE_LIMIT)) {
            throw new FormRuntimeException('throttled');
        }

        $locale = $this->defaultLocale($definition->space_id);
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

        $binding = [
            'owner_extension' => (string) ($claims['owner_extension'] ?? ''),
            'owner_type' => (string) ($claims['owner_type'] ?? ''),
            'owner_id' => (string) ($claims['owner_id'] ?? ''),
        ];

        $responseId = null;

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
            // sans réémettre d'événement ni de notification.
            if ($exception->errorCode !== 'duplicate_submission') {
                throw $exception;
            }
        }

        if ($responseId !== null) {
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
        }

        $scenarios = $content['automations']['submission_scenarios'] ?? [];

        if (is_array($scenarios) && $scenarios !== []) {
            $this->logWarning(
                'Automatisation de soumission indisponible.',
                [
                    'space_id' => $definition->space_id,
                    'form_id' => $definition->id,
                    'version_id' => $version->id,
                ],
                'FORM_AUTOMATION_UNAVAILABLE',
                'form',
            );
        }

        return [
            'submitted' => true,
            'message' => $this->successMessage($content, $locale, $definition->space_id),
        ];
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
