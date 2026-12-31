<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\WF;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\Traits\TraitCoreSharedHelpers;
use YTassy\Tycms\CoreExts\Core\Event\EventAudience;
use YTassy\Tycms\CoreExts\Form\Definition\FormVersionContentCanonicalizer;
use YTassy\Tycms\CoreExts\Form\Definition\FormVersionContentDefaults;
use YTassy\Tycms\CoreExts\Form\Definition\FormVersionContentValidator;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeException;
use YTassy\Tycms\CoreExts\Form\Models\FormDefinition;
use YTassy\Tycms\CoreExts\Form\Models\FormVersion;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionCatalog;
use YTassy\Tycms\CoreExts\Form\Permissions;
use YTassy\Tycms\CoreExts\Form\Plugin;
use YTassy\Tycms\CoreExts\Form\Traits\TraitFormHelpers;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\WF\BaseWF;

/**
 * Cycle administratif d'un formulaire.
 *
 * Création, brouillon, preflight, publication `keep` et archivage. Le WF est la
 * seule couche qui décide d'une ACL ; il contrôle toujours le Space réel de la
 * définition, jamais un Space fourni par le navigateur.
 */
final class WFFormDefinition extends BaseWF
{
    use TraitCoreSharedHelpers;
    use TraitFormHelpers;

    public const MAX_ADMIN_TITLE_LENGTH = 255;

    /**
     * Formulaires visibles dans les Spaces autorisés.
     *
     * @return array<string, mixed>
     */
    public function getDirectory(): array
    {
        $spaceIds = array_values(array_map(
            static fn (mixed $id): int => (int) $id,
            $this->coreAclHelper->getSpacesHavingGlobalPermission(Permissions::VIEW),
        ));

        if ($spaceIds === []) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour consulter les formulaires.');
        }

        $spaces = [];

        foreach ($spaceIds as $spaceId) {
            $space = $this->coreSpaceHelper->getSpace($spaceId);

            if ($space === null) {
                continue;
            }

            $spaces[] = [
                'id' => $spaceId,
                'title' => (string) $space->title,
                'can_create' => $this->can(Permissions::EDIT, $spaceId),
                'languages' => array_map(
                    static fn ($language): string => (string) $language->locale,
                    $this->coreSpaceLanguageHelper->listActiveForSpace($spaceId),
                ),
                'default_locale' => $this->defaultLocale($spaceId),
            ];
        }

        $forms = array_map(
            fn (FormDefinition $definition): array => $this->presentDefinition($definition),
            $this->formDefinitionHelper->listBySpaceIds($spaceIds),
        );

        return ['spaces' => $spaces, 'forms' => $forms];
    }

    /**
     * Catalogue des types de question disponibles pour l'éditeur.
     *
     * @return array<string, mixed>
     */
    public function getQuestionTypes(): array
    {
        $this->assertAnySpace(Permissions::VIEW);

        $registry = $this->formPlugin()?->getQuestionTypeRegistry();
        $types = [];

        foreach ($registry?->definitions() ?? [] as $definition) {
            $handler = $registry->handler($definition->id);

            $types[] = [
                'id' => $definition->id,
                'label' => $definition->label,
                'category' => $definition->category,
                'icon' => $definition->icon,
                'category_icon' => FormQuestionCatalog::categoryIcon($definition->category),
                'ui_keys' => $definition->uiKeys,
                'localized_ui_paths' => $definition->localizedUiPaths,
                'kind' => $definition->nodeKind->value,
                'content_key' => $definition->contentKey,
                'has_answer' => $definition->hasAnswer,
                'max_options' => $definition->maxOptions,
                'default_config' => $handler?->getDefaultConfig() ?? [],
            ];
        }

        return ['types' => $types];
    }

    /**
     * Définition, brouillon et version publiée d'un formulaire.
     *
     * @return array<string, mixed>
     */
    public function getForm(int $formId): array
    {
        $definition = $this->formDefinitionHelper->findById($formId);

        if ($definition === null) {
            ExceptionResponse::throwWarning('Formulaire introuvable.');
        }

        $this->assertCanSee($definition->space_id);

        return $this->presentForm($definition);
    }

    /**
     * Crée une définition et son premier brouillon.
     *
     * @return array<string, mixed>
     */
    public function create(int $spaceId, string $adminTitle): array
    {
        $title = trim($adminTitle);

        if ($title === '' || mb_strlen($title) > self::MAX_ADMIN_TITLE_LENGTH) {
            ExceptionResponse::throwWarning('Le titre du formulaire est obligatoire et limité à 255 caractères.');
        }

        $this->assertCanEdit($spaceId);
        $userId = $this->currentUserId();

        $definition = new FormDefinition($this);
        $definition->space_id = $spaceId;
        $definition->admin_title = $title;
        $definition->status = 'active';
        $definition->created_by = $userId;
        $definition->created = new \DateTimeImmutable();

        $definitionId = $this->formDefinitionHelper->insert($definition);

        // Le premier brouillon est immédiatement éditable : il porte le contenu
        // minimal d'une page, d'une question et du bouton de soumission.
        $content = $this->contentDefaults()->createContent();
        $version = $this->newVersion(
            $definitionId,
            1,
            $content,
            $userId,
        );

        $versionId = $this->formVersionHelper->insert($version);
        $this->formDefinitionHelper->setPointers($definitionId, null, $versionId, $userId);

        $created = $this->formDefinitionHelper->findById($definitionId);
        $this->assertNotNull($created);

        $this->coreEventEmitter->emit(
            type: 'form.definition.created',
            spaceId: $spaceId,
            data: [
                'form' => ['id' => $definitionId, 'title' => $title],
                'version' => ['id' => $versionId, 'number' => 1],
            ],
            audience: EventAudience::globalPermission(Permissions::VIEW, $spaceId),
            actorId: $userId,
            subjectType: 'form',
            subjectId: $definitionId,
        );

        $this->logInfo('Formulaire créé.', [
            'space_id' => $spaceId,
            'form_id' => $definitionId,
            'version_id' => $versionId,
        ], 'FORM_DEFINITION_CREATED', 'form');

        return $this->presentForm($created);
    }

    /**
     * Enregistre le brouillon courant.
     *
     * Un contenu invalide n'est pas écrit : le résultat porte les erreurs pour
     * que l'interface les affiche sans exception technique.
     *
     * @param array<string, mixed> $content
     * @return array<string, mixed>
     */
    public function saveDraft(int $formId, array $content, ?string $adminTitle = null): array
    {
        $definition = $this->formDefinitionHelper->findByIdForUpdate($formId);

        if ($definition === null) {
            ExceptionResponse::throwWarning('Formulaire introuvable.');
        }

        $this->assertCanEdit($definition->space_id);

        if ($definition->status !== 'active') {
            ExceptionResponse::throwDanger('Un formulaire archivé ne peut plus être modifié.');
        }

        $draft = $this->draftOf($definition);

        if ($draft === null) {
            ExceptionResponse::throwWarning('Aucun brouillon à enregistrer.');
        }

        $userId = $this->currentUserId();

        // Le titre d'administration vit sur la définition, pas dans le contenu.
        if ($adminTitle !== null) {
            $title = trim($adminTitle);

            if ($title === '' || mb_strlen($title) > self::MAX_ADMIN_TITLE_LENGTH) {
                ExceptionResponse::throwWarning('Le titre du formulaire est obligatoire et limité à 255 caractères.');
            }

            $this->formDefinitionHelper->updateAdminTitle($formId, $title, $userId);
        }

        $validation = $this->validator()->validate($content, $this->defaultLocale($definition->space_id));

        if (!$validation->isValid()) {
            return [
                'saved' => false,
                'validation' => $validation->toArray(),
            ];
        }

        // La configuration de type est normalisée avant l'écriture et le hash
        // porte sur la forme canonique, seule comparable entre versions.
        $normalized = $this->validator()->normalize($content);
        $hash = FormVersionContentCanonicalizer::hash($normalized);

        $this->formVersionHelper->saveDraftContent(
            $draft->id,
            $normalized,
            $hash,
            FormVersionContentValidator::SCHEMA_VERSION,
        );
        $this->formDefinitionHelper->setPointers(
            $formId,
            $definition->published_version_id,
            $draft->id,
            $userId,
        );

        $saved = $this->formDefinitionHelper->findById($formId);
        $this->assertNotNull($saved);

        return array_merge(
            [
                'saved' => true,
                'validation' => $validation->toArray(),
            ],
            $this->presentForm($saved),
        );
    }

    /**
     * Crée le brouillon de modification à partir de la version publiée.
     *
     * Un brouillon existant est renvoyé tel quel : l'action est idempotente.
     *
     * @return array<string, mixed>
     */
    public function createDraftFromPublished(int $formId): array
    {
        $definition = $this->formDefinitionHelper->findByIdForUpdate($formId);

        if ($definition === null) {
            ExceptionResponse::throwWarning('Formulaire introuvable.');
        }

        $this->assertCanEdit($definition->space_id);

        if ($definition->status !== 'active') {
            ExceptionResponse::throwDanger('Un formulaire archivé ne peut plus être modifié.');
        }

        $existing = $this->draftOf($definition);

        if ($existing !== null) {
            return $this->presentForm($definition);
        }

        $published = $definition->published_version_id !== null
            ? $this->formVersionHelper->findById($definition->published_version_id)
            : null;

        if ($published === null) {
            ExceptionResponse::throwWarning('Aucune version publiée à modifier.');
        }

        $userId = $this->currentUserId();
        $version = new FormVersion($this);
        $version->form_id = $formId;
        $version->version_number = $this->formVersionHelper->nextVersionNumber($formId);
        $version->status = 'draft';
        $version->content = $published->content;
        $version->content_hash = $published->content_hash;
        $version->schema_version = $published->schema_version;
        $version->created_by = $userId;
        $version->created = new \DateTimeImmutable();

        $versionId = $this->formVersionHelper->insert($version);
        $this->formDefinitionHelper->setPointers($formId, $definition->published_version_id, $versionId, $userId);

        $updated = $this->formDefinitionHelper->findById($formId);
        $this->assertNotNull($updated);

        return $this->presentForm($updated);
    }

    /**
     * Valide le brouillon pour publication sans écrire de métier.
     *
     * @return array<string, mixed>
     */
    public function preflight(int $formId): array
    {
        $definition = $this->formDefinitionHelper->findById($formId);

        if ($definition === null) {
            ExceptionResponse::throwWarning('Formulaire introuvable.');
        }

        $this->assertCanPublish($definition->space_id);

        $draft = $this->draftOf($definition);

        if ($draft === null) {
            ExceptionResponse::throwWarning('Aucun brouillon à publier.');
        }

        $content = $this->formVersionHelper->decode($draft->content);
        $validation = $this->validator()->validate(
            $content,
            $this->defaultLocale($definition->space_id),
            forPublication: true,
        );

        $hash = FormVersionContentCanonicalizer::hash($content);
        $published = $definition->published_version_id !== null
            ? $this->formVersionHelper->findById($definition->published_version_id)
            : null;

        // Le rapport de migration est calculé sur le brouillon stocké. Un
        // contenu invalide n'est pas analysé : la publication est déjà refusée.
        $migration = $validation->isValid()
            ? $this->formMigrationHelper->analyze($definition, $draft, $content)
            : null;

        return [
            'valid' => $validation->isValid(),
            'validation' => $validation->toArray(),
            'content_hash' => $hash,
            'unchanged' => $published !== null && hash_equals($published->content_hash, $hash),
            'published_version_id' => $published?->id,
            'migration' => $migration,
        ];
    }

    /**
     * Publie le brouillon avec conservation des réponses existantes (`keep`).
     *
     * Le hash contrôlé en preflight est revérifié sous verrou : un brouillon
     * modifié entre les deux appels est refusé sans écriture.
     *
     * @return array<string, mixed>
     */
    public function publish(
        int $formId,
        string $contentHash,
        string $mode = 'keep',
        array $confirmations = [],
    ): array {
        $definition = $this->formDefinitionHelper->findByIdForUpdate($formId);

        if ($definition === null) {
            ExceptionResponse::throwWarning('Formulaire introuvable.');
        }

        $this->assertCanPublish($definition->space_id);

        if ($definition->status !== 'active') {
            ExceptionResponse::throwDanger('Un formulaire archivé ne peut plus être publié.');
        }

        $draft = $this->draftOf($definition);

        if ($draft === null) {
            ExceptionResponse::throwWarning('Aucun brouillon à publier.');
        }

        $content = $this->formVersionHelper->decode($draft->content);
        $validation = $this->validator()->validate(
            $content,
            $this->defaultLocale($definition->space_id),
            forPublication: true,
        );

        if (!$validation->isValid()) {
            return [
                'code' => 'FORM_CONTENT_INVALID',
                'validation' => $validation->toArray(),
            ];
        }

        $hash = FormVersionContentCanonicalizer::hash($content);

        if (!hash_equals($contentHash, $hash)) {
            return [
                'code' => 'FORM_PREFLIGHT_STALE',
                'validation' => $validation->toArray(),
            ];
        }

        // Une publication identique ne crée ni version ni migration : les
        // pointeurs restent intacts.
        if ($definition->published_version_id !== null) {
            $published = $this->formVersionHelper->findById($definition->published_version_id);

            if ($published !== null && hash_equals($published->content_hash, $hash)) {
                $this->logInfo('Publication identique ignorée.', [
                    'space_id' => $definition->space_id,
                    'form_id' => $formId,
                    'version_id' => $draft->id,
                ], 'FORM_VERSION_UNCHANGED', 'form');

                return [
                    'code' => 'FORM_VERSION_UNCHANGED',
                    'validation' => $validation->toArray(),
                ];
            }
        }

        if ($mode !== 'keep' && $mode !== 'migrate') {
            return [
                'code' => 'FORM_PUBLISH_OPTIONS_INVALID',
                'validation' => $validation->toArray(),
            ];
        }

        $migration = null;
        $userId = $this->currentUserId();

        if ($mode === 'migrate') {
            // La migration réanalyse sous le verrou de la définition et
            // n'écrit qu'après avoir validé toutes les réponses.
            $result = $this->formMigrationHelper->migrate(
                $definition,
                $draft,
                $content,
                $confirmations,
                $userId,
            );

            if (($result['code'] ?? null) !== 'FORM_MIGRATION_DONE') {
                $this->logWarning('Migration de formulaire refusée.', [
                    'space_id' => $definition->space_id,
                    'form_id' => $formId,
                    'version_id' => $draft->id,
                    'mode' => 'migrate',
                    'kind' => (string) ($result['code'] ?? 'FORM_MIGRATION_INCOMPATIBLE'),
                ], 'FORM_MIGRATION_REFUSED', 'form');

                return [
                    'code' => $result['code'] ?? 'FORM_MIGRATION_INCOMPATIBLE',
                    'validation' => $validation->toArray(),
                    'migration' => $result['report'] ?? null,
                    'missing_confirmations' => $result['missing_confirmations'] ?? [],
                ];
            }

            $migration = $result['report'] ?? null;
        }

        if ($definition->published_version_id !== null) {
            $this->formVersionHelper->archive($definition->published_version_id);
        }

        $this->formVersionHelper->publish($draft->id, $userId);
        $this->formDefinitionHelper->setPointers($formId, $draft->id, null, $userId);

        $this->coreEventEmitter->emit(
            type: 'form.definition.published',
            spaceId: $definition->space_id,
            data: [
                'form' => ['id' => $formId, 'title' => $definition->admin_title],
                'version' => ['id' => $draft->id, 'number' => $draft->version_number],
            ],
            audience: EventAudience::globalPermission(Permissions::VIEW, $definition->space_id),
            actorId: $userId,
            subjectType: 'form',
            subjectId: $formId,
        );

        $this->logInfo('Formulaire publié.', [
            'space_id' => $definition->space_id,
            'form_id' => $formId,
            'version_id' => $draft->id,
            'mode' => $mode,
            'kind' => (string) ($migration['migrated'] ?? 0) . '_migrated',
        ], 'FORM_PUBLISHED', 'form');

        $updated = $this->formDefinitionHelper->findById($formId);
        $this->assertNotNull($updated);

        return array_merge(
            [
                'code' => 'FORM_PUBLISHED',
                'validation' => $validation->toArray(),
                'migration' => $migration,
            ],
            $this->presentForm($updated),
        );
    }

    /**
     * Archive la définition sans supprimer versions ni réponses.
     *
     * @return array<string, mixed>
     */
    public function archive(int $formId): array
    {
        $definition = $this->formDefinitionHelper->findByIdForUpdate($formId);

        if ($definition === null) {
            ExceptionResponse::throwWarning('Formulaire introuvable.');
        }

        $this->assertCanPublish($definition->space_id);

        if ($definition->status === 'active') {
            $userId = $this->currentUserId();
            $this->formDefinitionHelper->archive($formId, $userId);

            $this->coreEventEmitter->emit(
                type: 'form.definition.archived',
                spaceId: $definition->space_id,
                data: [
                    'form' => ['id' => $formId, 'title' => $definition->admin_title],
                ],
                audience: EventAudience::globalPermission(Permissions::VIEW, $definition->space_id),
                actorId: $userId,
                subjectType: 'form',
                subjectId: $formId,
            );

            $this->logInfo('Formulaire archivé.', [
                'space_id' => $definition->space_id,
                'form_id' => $formId,
            ], 'FORM_ARCHIVED', 'form');
        }

        $updated = $this->formDefinitionHelper->findById($formId);
        $this->assertNotNull($updated);

        return $this->presentForm($updated);
    }

    /** Le brouillon courant est toujours celui pointé par la définition. */
    private function draftOf(FormDefinition $definition): ?FormVersion
    {
        return $definition->draft_version_id !== null
            ? $this->formVersionHelper->findById($definition->draft_version_id)
            : null;
    }

    /** @return array<string, mixed> */
    private function presentForm(FormDefinition $definition): array
    {
        $draft = $definition->draft_version_id !== null
            ? $this->formVersionHelper->findById($definition->draft_version_id)
            : null;
        $published = $definition->published_version_id !== null
            ? $this->formVersionHelper->findById($definition->published_version_id)
            : null;

        return [
            'form' => $this->presentDefinition($definition),
            'draft' => $draft !== null ? $this->presentVersion($draft) : null,
            'published' => $published !== null ? $this->presentVersion($published) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function presentDefinition(FormDefinition $definition): array
    {
        $spaceId = $definition->space_id;

        return [
            'id' => $definition->id,
            'space_id' => $spaceId,
            'admin_title' => $definition->admin_title,
            'status' => $definition->status,
            'default_locale' => $this->defaultLocale($spaceId),
            'draft_version_id' => $definition->draft_version_id,
            'published_version_id' => $definition->published_version_id,
            'created' => $definition->created->format('Y-m-d H:i:s'),
            'updated' => $definition->updated?->format('Y-m-d H:i:s'),
            'archived_at' => $definition->archived_at?->format('Y-m-d H:i:s'),
            'can_edit' => $this->can(Permissions::EDIT, $spaceId),
            'can_publish' => $this->can(Permissions::PUBLISH, $spaceId),
            'can_read_responses' => $this->can(Permissions::RESPONSE_READ, $spaceId),
            'can_edit_responses' => $this->can(Permissions::RESPONSE_EDIT, $spaceId),
            'can_delete_responses' => $this->can(Permissions::RESPONSE_DELETE, $spaceId),
        ];
    }

    /** @return array<string, mixed> */
    private function presentVersion(FormVersion $version): array
    {
        return [
            'id' => $version->id,
            'version_number' => $version->version_number,
            'status' => $version->status,
            'schema_version' => $version->schema_version,
            'content_hash' => $version->content_hash,
            'created' => $version->created->format('Y-m-d H:i:s'),
            'updated' => $version->updated?->format('Y-m-d H:i:s'),
            'published_at' => $version->published_at?->format('Y-m-d H:i:s'),
            'content' => $this->formVersionHelper->decode($version->content),
        ];
    }

    /**
     * @param array<string, mixed> $content
     */
    private function newVersion(int $formId, int $versionNumber, array $content, int $userId): FormVersion
    {
        $version = new FormVersion($this);
        $version->form_id = $formId;
        $version->version_number = $versionNumber;
        $version->status = 'draft';
        $version->content = $this->formVersionHelper->encode($content);
        $version->content_hash = FormVersionContentCanonicalizer::hash($content);
        $version->schema_version = FormVersionContentValidator::SCHEMA_VERSION;
        $version->created_by = $userId;
        $version->created = new \DateTimeImmutable();

        return $version;
    }

    private function assertCanSee(int $spaceId): void
    {
        foreach ([Permissions::VIEW, Permissions::EDIT, Permissions::PUBLISH] as $permission) {
            if ($this->can($permission, $spaceId)) {
                return;
            }
        }

        ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour consulter ce formulaire.');
    }

    private function assertAnySpace(string $permission): void
    {
        if ($this->coreAclHelper->getSpacesHavingGlobalPermission($permission) === []) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour consulter les formulaires.');
        }
    }

    private function assertCanEdit(int $spaceId): void
    {
        if (!$this->can(Permissions::EDIT, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour modifier ce formulaire.');
        }
    }

    private function assertCanPublish(int $spaceId): void
    {
        if (!$this->can(Permissions::PUBLISH, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour publier ce formulaire.');
        }
    }

    private function can(string $permission, int $spaceId): bool
    {
        return $this->coreAclHelper->hasGlobalPermission($permission, $spaceId);
    }

    private function currentUserId(): int
    {
        $userId = $this->session->getUserId();

        if ($userId === null || $userId <= 0) {
            ExceptionResponse::throwDanger('Vous devez être connecté.');
        }

        return $userId;
    }

    private function defaultLocale(int $spaceId): string
    {
        $locale = $this->coreSpaceLanguageHelper->getDefaultLocale($spaceId);

        return $locale !== '' ? $locale : 'fr';
    }

    private function validator(): FormVersionContentValidator
    {
        return $this->formPlugin()?->getContentValidator()
            ?? throw new \RuntimeException('Le validateur de contenu des formulaires est indisponible.');
    }

    private function contentDefaults(): FormVersionContentDefaults
    {
        return $this->formPlugin()?->getContentDefaults()
            ?? throw new \RuntimeException('Les valeurs par défaut des formulaires sont indisponibles.');
    }

    private function formPlugin(): ?Plugin
    {
        $plugin = $this->app->getExtensions()['plg_form'] ?? null;

        return $plugin instanceof Plugin ? $plugin : null;
    }

    private function assertNotNull(mixed $value): void
    {
        if ($value === null) {
            throw new \RuntimeException('Le formulaire a disparu dans la transaction.');
        }
    }
}
