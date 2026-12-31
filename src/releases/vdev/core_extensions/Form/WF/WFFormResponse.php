<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\WF;

use YTassy\Tycms\CoreExts\Core\Event\EventAudience;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Traits\TraitCoreSharedHelpers;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormRendererMode;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeException;
use YTassy\Tycms\CoreExts\Form\Models\FormDefinition;
use YTassy\Tycms\CoreExts\Form\Models\FormResponse;
use YTassy\Tycms\CoreExts\Form\Models\FormVersion;
use YTassy\Tycms\CoreExts\Form\Permissions;
use YTassy\Tycms\CoreExts\Form\Plugin;
use YTassy\Tycms\CoreExts\Form\Traits\TraitFormHelpers;
use YTassy\Tycms\Lib\HtmlSanitizer\HtmlSanitizer;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\WF\BaseWF;

/**
 * Administration des réponses.
 *
 * Le WF contrôle le Space réel, la version liée et les permissions. Il ne
 * modifie jamais `submitted_at`, ni la version utilisée par la réponse.
 */
final class WFFormResponse extends BaseWF
{
    use TraitCoreSharedHelpers;
    use TraitFormHelpers;

    private const MAX_PER_PAGE = 100;

    /**
     * @param array{status?: ?string, respondent_id?: ?int, date_from?: ?string, date_to?: ?string} $filters
     * @return array<string, mixed>
     */
    public function list(int $formId, array $filters, int $page = 1, int $perPage = 20): array
    {
        $definition = $this->formDefinitionHelper->findById($formId);

        if ($definition === null) {
            ExceptionResponse::throwWarning('Formulaire introuvable.');
        }

        $this->assertRead($definition->space_id);

        $status = $filters['status'] ?? null;

        if ($status !== null && $status !== '' && !in_array($status, ['draft', 'submitted'], true)) {
            ExceptionResponse::throwWarning('Le statut de réponse est invalide.');
        }

        $dateFrom = $this->normalizeDateFilter($filters['date_from'] ?? null);
        $dateTo = $this->normalizeDateFilter($filters['date_to'] ?? null);

        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            ExceptionResponse::throwWarning('La plage de dates est invalide.');
        }

        $page = max(1, $page);
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $normalized = [
            'status' => $status !== '' ? $status : null,
            'respondent_id' => isset($filters['respondent_id']) ? (int) $filters['respondent_id'] : null,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];

        $total = $this->formResponseHelper->countForAdmin($formId, $normalized);
        $responses = $this->formResponseHelper->listForAdmin(
            $formId,
            $normalized,
            $perPage,
            ($page - 1) * $perPage,
        );
        $versions = [];
        $respondentNames = [];

        foreach ($this->formVersionHelper->listByFormId($formId) as $version) {
            $versions[$version->id] = $version;
        }

        // Une seule lecture de compte par répondant de la page, pas une requête
        // par ligne dans le tableau.
        foreach ($responses as $response) {
            if ($response->respondent_user_id !== null) {
                $respondentNames[$response->respondent_user_id] ??=
                    $this->respondentName($response->respondent_user_id);
            }
        }

        return [
            'form' => [
                'id' => $definition->id,
                'space_id' => $definition->space_id,
                'admin_title' => $definition->admin_title,
                'status' => $definition->status,
                'default_locale' => $this->defaultLocale($definition->space_id),
                'can_edit' => $this->can(Permissions::EDIT, $definition->space_id),
                'can_publish' => $this->can(Permissions::PUBLISH, $definition->space_id),
            ],
            'items' => array_map(
                fn (FormResponse $response): array => $this->presentSummary($response, $versions, $respondentNames),
                $responses,
            ),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'permissions' => $this->permissions($definition->space_id),
        ];
    }

    /** @return array<string, mixed> */
    public function read(int $responseId): array
    {
        $response = $this->formResponseHelper->findById($responseId);

        if ($response === null) {
            ExceptionResponse::throwWarning('Réponse introuvable.');
        }

        $this->assertRead($response->space_id);
        $definition = $this->formDefinitionHelper->findById($response->form_id);

        if ($definition === null || $definition->space_id !== $response->space_id) {
            ExceptionResponse::throwWarning('La définition de cette réponse est introuvable.');
        }

        $version = $this->formVersionHelper->findById($response->version_id);

        if ($version === null || $version->form_id !== $definition->id) {
            ExceptionResponse::throwWarning('La version de cette réponse est introuvable.');
        }

        $plugin = $this->formPlugin();

        if ($plugin === null) {
            ExceptionResponse::throwDanger('L’extension Formulaires est indisponible.');
        }

        $content = $this->formVersionHelper->decode($version->content);
        $locale = $this->defaultLocale($definition->space_id);
        $projected = $plugin->getContentProjector()->project(
            $content,
            $locale,
            fn (mixed $value, string $target): string => $this->coreLanguageProjectionHelper
                ->projectLocalizedTextValue(is_array($value) ? (object) $value : $value, $target, $definition->space_id),
        );

        $rawAnswers = $this->decodeAnswers($response->answers);
        $initial = $plugin->getContentDefaults()->initialAnswers($content, $locale);
        $initial = array_replace($initial, $rawAnswers);
        $binding = $this->formResponseBindingHelper->findForResponse($response->id);

        return [
            'response' => $this->presentMetadata($response, $version),
            'answers' => $this->presentAnswers($projected, $rawAnswers),
            'content' => $projected,
            'initial_answers' => $initial,
            'binding' => $binding !== null ? [
                'owner_extension' => $binding->owner_extension,
                'owner_type' => $binding->owner_type,
                'owner_id' => $binding->owner_id,
                'created' => $binding->created->format('Y-m-d H:i:s'),
            ] : null,
            'evaluation' => $this->decodeEvaluation($response->evaluation),
            'evaluation_algorithm_version' => $response->evaluation_algorithm_version,
            'permissions' => $this->permissions($response->space_id),
        ];
    }

    /**
     * @param array<string, mixed> $answers
     * @return array<string, mixed>
     */
    public function update(int $responseId, array $answers): array
    {
        $response = $this->formResponseHelper->findByIdForUpdate($responseId);

        if ($response === null) {
            ExceptionResponse::throwWarning('Réponse introuvable.');
        }

        $this->assertEdit($response->space_id);

        if ($response->evaluation !== null || $response->evaluation_algorithm_version !== null) {
            $this->logWarning('Modification de réponse refusée.', [
                'space_id' => $response->space_id,
                'form_id' => $response->form_id,
                'response_id' => $response->id,
                'kind' => 'FORM_RESPONSE_EVALUATION_UNAVAILABLE',
            ], 'FORM_RESPONSE_EDIT_REFUSED', 'form');

            return [
                'saved' => false,
                'code' => 'FORM_RESPONSE_EVALUATION_UNAVAILABLE',
                'message' => 'La modification d’une réponse évaluée sera livrée avec le lot Évaluation.',
            ];
        }

        $definition = $this->formDefinitionHelper->findById($response->form_id);
        $version = $this->formVersionHelper->findById($response->version_id);

        if ($definition === null || $definition->space_id !== $response->space_id
            || $version === null || $version->form_id !== $definition->id) {
            ExceptionResponse::throwWarning('La version de cette réponse est introuvable.');
        }

        $plugin = $this->formPlugin();

        if ($plugin === null) {
            ExceptionResponse::throwDanger('L’extension Formulaires est indisponible.');
        }

        $content = $this->formVersionHelper->decode($version->content);

        if (($content['evaluation'] ?? null) !== null) {
            $this->logWarning('Modification de réponse refusée.', [
                'space_id' => $response->space_id,
                'form_id' => $response->form_id,
                'response_id' => $response->id,
                'kind' => 'FORM_RESPONSE_EVALUATION_UNAVAILABLE',
            ], 'FORM_RESPONSE_EDIT_REFUSED', 'form');

            return [
                'saved' => false,
                'code' => 'FORM_RESPONSE_EVALUATION_UNAVAILABLE',
                'message' => 'La modification d’une version évaluée sera livrée avec le lot Évaluation.',
            ];
        }

        try {
            $plugin->getPublicRuntime()->assertAvailable($content);
        } catch (FormRuntimeException $exception) {
            $this->logWarning('Modification de réponse refusée.', [
                'space_id' => $response->space_id,
                'form_id' => $response->form_id,
                'response_id' => $response->id,
                'kind' => 'FORM_RESPONSE_CONTEXT_UNAVAILABLE',
            ], 'FORM_RESPONSE_EDIT_REFUSED', 'form');

            return [
                'saved' => false,
                'code' => 'FORM_RESPONSE_CONTEXT_UNAVAILABLE',
                'message' => 'Cette version dépend d’un contexte qui n’est pas encore éditable dans l’administration.',
            ];
        }

        $oldAnswers = $this->decodeAnswers($response->answers);
        $serverData = $this->hiddenContextData($content, $oldAnswers);
        $locale = $this->defaultLocale($definition->space_id);
        $context = new FormRuntimeContext(
            content: $content,
            mode: FormRendererMode::EDIT,
            locale: $locale,
            spaceId: $definition->space_id,
            userId: $this->session->getUserId(),
            serverData: $serverData,
        );

        $result = $plugin->getRuntimeEngine()->normalize($answers, $context);
        $errors = $result->errors();

        if ($response->status === 'draft') {
            foreach ($errors as $questionId => $codes) {
                $filtered = array_values(array_diff($codes, ['required']));

                if ($filtered === []) {
                    unset($errors[$questionId]);
                    continue;
                }

                $errors[$questionId] = $filtered;
            }
        }

        if ($errors !== []) {
            return [
                'saved' => false,
                'errors' => $errors,
            ];
        }

        $actorId = $this->session->getUserId();
        $plugin->getResponseService()->updateAnswers($response->id, $result->answers(), $actorId);

        $this->coreEventEmitter->emit(
            type: 'form.response.updated',
            spaceId: $response->space_id,
            data: [
                'form' => ['id' => $definition->id, 'title' => $definition->admin_title],
                'version' => ['id' => $version->id, 'number' => $version->version_number],
                'response' => ['id' => $response->id, 'status' => $response->status],
            ],
            audience: EventAudience::globalPermission(Permissions::RESPONSE_READ, $response->space_id),
            actorId: $actorId,
            subjectType: 'form_response',
            subjectId: $response->id,
        );

        $this->logInfo('Réponse modifiée.', [
            'space_id' => $response->space_id,
            'form_id' => $response->form_id,
            'version_id' => $response->version_id,
            'response_id' => $response->id,
        ], 'FORM_RESPONSE_UPDATED', 'form');

        return ['saved' => true, 'response' => $this->read($response->id)];
    }

    /** @return array<string, mixed> */
    public function delete(int $responseId): array
    {
        $response = $this->formResponseHelper->findByIdForUpdate($responseId);

        if ($response === null) {
            ExceptionResponse::throwWarning('Réponse introuvable.');
        }

        $this->assertDelete($response->space_id);
        $definition = $this->formDefinitionHelper->findById($response->form_id);
        $version = $this->formVersionHelper->findById($response->version_id);
        $this->formResponseBindingHelper->deleteForResponse($response->id);
        $this->formResponseHelper->delete($response->id);

        if ($definition !== null) {
            $this->coreEventEmitter->emit(
                type: 'form.response.deleted',
                spaceId: $response->space_id,
                data: [
                    'form' => ['id' => $definition->id, 'title' => $definition->admin_title],
                    'version' => [
                        'id' => $response->version_id,
                        'number' => $version->version_number ?? 0,
                    ],
                    'response' => ['id' => $response->id, 'status' => $response->status],
                ],
                audience: EventAudience::globalPermission(Permissions::RESPONSE_READ, $response->space_id),
                actorId: $this->session->getUserId(),
                subjectType: 'form_response',
                subjectId: $response->id,
            );
        }

        $this->logInfo('Réponse supprimée.', [
            'space_id' => $response->space_id,
            'form_id' => $response->form_id,
            'version_id' => $response->version_id,
            'response_id' => $response->id,
        ], 'FORM_RESPONSE_DELETED', 'form');

        return ['deleted' => true];
    }

    /**
     * @param array<string, mixed> $rawAnswers
     * @return array<string, mixed>
     */
    private function hiddenContextData(array $content, array $rawAnswers): array
    {
        $serverData = [];

        foreach ($content['pages'] ?? [] as $page) {
            foreach ($page['sections'] ?? [] as $section) {
                foreach ($section['elements'] ?? [] as $element) {
                    if (($element['kind'] ?? null) !== 'question'
                        || ($element['type'] ?? null) !== 'form.question.hidden'
                        || ($element['config']['source'] ?? null) !== 'context') {
                        continue;
                    }

                    $key = (string) ($element['config']['key'] ?? '');
                    $value = $rawAnswers[$element['id']] ?? null;

                    if ($key !== '' && is_string($value)) {
                        $serverData[$key] = $value;
                    }
                }
            }
        }

        return $serverData;
    }

    /**
     * @param array<string, mixed> $projected
     * @param array<string, mixed> $answers
     * @return list<array<string, mixed>>
     */
    private function presentAnswers(array $projected, array $answers): array
    {
        $items = [];

        foreach ($projected['pages'] ?? [] as $page) {
            foreach ($page['sections'] ?? [] as $section) {
                foreach ($section['elements'] ?? [] as $element) {
                    if (($element['kind'] ?? null) !== 'question') {
                        continue;
                    }

                    $value = $answers[$element['id']] ?? null;
                    $items[] = [
                        'question_id' => $element['id'],
                        'label' => $element['label'] ?? '',
                        'type' => $element['type'] ?? '',
                        'value' => $value,
                        'display' => $this->displayValue($element, $value),
                        'is_html' => ($element['type'] ?? null) === 'form.question.rich_text',
                    ];
                }
            }
        }

        return $items;
    }

    /** @param array<string, mixed> $question */
    private function displayValue(array $question, mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $type = (string) ($question['type'] ?? '');
        $options = $this->optionLabels($question);

        if ($type === 'form.question.checkbox') {
            if (!is_array($value)) {
                return '';
            }

            return implode(', ', array_map(
                static fn (mixed $item): string => $options[(string) $item] ?? (string) $item,
                $value,
            ));
        }

        if ($type === 'form.question.select' || $type === 'form.question.radio') {
            return $options[(string) $value] ?? (string) $value;
        }

        if ($type === 'form.question.legal') {
            return $value === true ? 'Oui' : 'Non';
        }

        if ($type === 'form.question.rich_text') {
            return HtmlSanitizer::sanitize((string) $value);
        }

        if (is_bool($value)) {
            return $value ? 'Oui' : 'Non';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
    }

    /**
     * @param array<string, mixed> $question
     * @return array<string, string>
     */
    private function optionLabels(array $question): array
    {
        $labels = [];

        foreach ($question['config']['options_source']['options'] ?? [] as $option) {
            if (is_array($option) && isset($option['value'])) {
                $labels[(string) $option['value']] = (string) ($option['label'] ?? $option['value']);
            }
        }

        return $labels;
    }

    /**
     * @param array<int, FormVersion> $versions
     * @param array<int, string> $respondentNames
     * @return array<string, mixed>
     */
    private function presentSummary(FormResponse $response, array $versions, array $respondentNames = []): array
    {
        $version = $versions[$response->version_id] ?? null;

        return [
            'id' => $response->id,
            'status' => $response->status,
            'version_id' => $response->version_id,
            'version_number' => $version?->version_number,
            'respondent_user_id' => $response->respondent_user_id,
            'respondent_name' => $response->respondent_user_id !== null
                ? ($respondentNames[$response->respondent_user_id] ?? $this->respondentName($response->respondent_user_id))
                : 'Anonyme',
            'submitted_at' => $response->submitted_at?->format('Y-m-d H:i:s'),
            'created' => $response->created->format('Y-m-d H:i:s'),
            'updated' => $response->updated?->format('Y-m-d H:i:s'),
            'has_evaluation' => $response->evaluation !== null,
        ];
    }

    /** @return array<string, mixed> */
    private function presentMetadata(FormResponse $response, FormVersion $version): array
    {
        return [
            'id' => $response->id,
            'space_id' => $response->space_id,
            'form_id' => $response->form_id,
            'status' => $response->status,
            'version_id' => $response->version_id,
            'version_number' => $version->version_number,
            'respondent_user_id' => $response->respondent_user_id,
            'respondent_name' => $this->respondentName($response->respondent_user_id),
            'submitted_at' => $response->submitted_at?->format('Y-m-d H:i:s'),
            'created' => $response->created->format('Y-m-d H:i:s'),
            'updated' => $response->updated?->format('Y-m-d H:i:s'),
        ];
    }

    private function respondentName(?int $userId): string
    {
        if ($userId === null) {
            return 'Anonyme';
        }

        $user = $this->coreUserHelper->getUser($userId);
        $name = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));

        return $name !== '' ? $name : 'Compte #' . $userId;
    }

    /** @return array<string, mixed> */
    private function permissions(int $spaceId): array
    {
        return [
            'read' => $this->can(Permissions::RESPONSE_READ, $spaceId),
            'edit' => $this->can(Permissions::RESPONSE_EDIT, $spaceId),
            'delete' => $this->can(Permissions::RESPONSE_DELETE, $spaceId),
        ];
    }

    /** @return array<string, mixed> */
    private function decodeAnswers(string $encoded): array
    {
        $decoded = json_decode($encoded, true);

        return is_array($decoded) ? $decoded : [];
    }

    /** @return array<string, mixed>|null */
    private function decodeEvaluation(?string $encoded): ?array
    {
        if ($encoded === null || $encoded === '') {
            return null;
        }

        $decoded = json_decode($encoded, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function normalizeDateFilter(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === false || $date->format('Y-m-d') !== $value) {
            ExceptionResponse::throwWarning('La date de filtre est invalide.');
        }

        return $value;
    }

    private function assertRead(int $spaceId): void
    {
        if (!$this->can(Permissions::RESPONSE_READ, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour consulter les réponses.');
        }
    }

    private function assertEdit(int $spaceId): void
    {
        if (!$this->can(Permissions::RESPONSE_EDIT, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour modifier les réponses.');
        }
    }

    private function assertDelete(int $spaceId): void
    {
        if (!$this->can(Permissions::RESPONSE_DELETE, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour supprimer les réponses.');
        }
    }

    private function can(string $permission, int $spaceId): bool
    {
        return $this->coreAclHelper->hasGlobalPermission($permission, $spaceId);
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
