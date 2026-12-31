<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApiAdapter\V1;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormResponseService as FormResponseServiceContract;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormResponseView;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeException;
use YTassy\Tycms\CoreExts\Form\Mapper\V1\FormResponseMapper;
use YTassy\Tycms\CoreExts\Form\Models\FormDefinition;
use YTassy\Tycms\CoreExts\Form\Models\FormResponse;
use YTassy\Tycms\CoreExts\Form\Models\FormResponseBinding;
use YTassy\Tycms\CoreExts\Form\Models\FormVersion;
use YTassy\Tycms\CoreExts\Form\Traits\TraitFormHelpers;

/**
 * Crée et modifie les réponses après autorisation du WF appelant.
 *
 * Le service ne vérifie aucune ACL, n'ouvre aucune transaction et ne pose aucun
 * verrou : l'hôte ou le WF de `plg_form` porte ces responsabilités. Il garantit
 * seulement que la réponse reste cohérente avec la définition et la version
 * qu'on lui fournit.
 */
final class FormResponseService extends BaseHelper implements FormResponseServiceContract
{
    use TraitFormHelpers;

    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /**
     * Crée une réponse déjà soumise, avec sa liaison d'hôte éventuelle.
     *
     * @param array<string, mixed> $answers
     * @param array{owner_extension: string, owner_type: string, owner_id: string}|null $binding
     */
    public function createSubmitted(
        int $formId,
        int $versionId,
        array $answers,
        ?int $respondentUserId = null,
        ?string $submissionTokenHash = null,
        ?array $binding = null,
    ): int {
        $definition = $this->formDefinitionHelper->findById($formId);
        if ($definition === null) {
            throw new FormRuntimeException('form_unavailable');
        }

        $version = $this->formVersionHelper->findById($versionId);
        if ($version === null) {
            throw new FormRuntimeException('version_unavailable');
        }

        $this->assertUsableVersion($definition, $version);

        // La liaison est validée avant l'insertion : un hôte invalide ne doit
        // pas laisser une réponse orpheline dans la transaction.
        $normalizedBinding = $binding !== null ? $this->normalizeBinding($binding) : null;

        // Consommer l'empreinte avant l'insertion : après la suppression d'une
        // réponse, le jeton ne doit pas pouvoir en recréer une. L'insertion et
        // la réponse partagent la transaction du WF appelant.
        if ($submissionTokenHash !== null
            && !$this->formConsumedTokenHelper->consume(
                $submissionTokenHash,
                $definition->space_id,
                $definition->id,
                $version->id,
            )) {
            throw new FormRuntimeException('duplicate_submission', 'Cette réponse a déjà été enregistrée.');
        }

        $now = new \DateTimeImmutable();

        $response = new FormResponse($this);
        $response->space_id = $definition->space_id;
        $response->form_id = $definition->id;
        $response->version_id = $version->id;
        $response->respondent_user_id = $respondentUserId;
        $response->status = 'submitted';
        $response->answers = $this->encode($answers);
        $response->evaluation = null;
        $response->evaluation_algorithm_version = null;
        $response->submission_token_hash = $submissionTokenHash;
        $response->submitted_at = $now;
        $response->created = $now;
        $response->created_by = $respondentUserId;

        try {
            $responseId = $this->formResponseHelper->insert($response);
        } catch (\mysqli_sql_exception $exception) {
            // La contrainte unique du jeton traduit un rejeu ; le WF décide
            // s'il renvoie le même succès ou un refus, mais aucune seconde
            // ligne n'est créée.
            if ($response->submission_token_hash !== null && $exception->getCode() === 1062) {
                throw new FormRuntimeException('duplicate_submission', 'Cette réponse a déjà été enregistrée.');
            }

            throw $exception;
        }

        if ($normalizedBinding !== null) {
            $this->insertBinding($responseId, $normalizedBinding);
        }

        return $responseId;
    }

    /**
     * Consomme une empreinte sans créer de réponse.
     *
     * Utilisé par un formulaire qui transmet les valeurs à un scénario mais ne
     * conserve pas de ligne `form_responses`.
     */
    public function consumeToken(string $tokenHash, int $spaceId, int $formId, int $versionId): bool
    {
        return $this->formConsumedTokenHelper->consume($tokenHash, $spaceId, $formId, $versionId);
    }

    /**
     * @param array{owner_extension: string, owner_type: string, owner_id: string} $binding
     */
    public function bind(int $responseId, array $binding): int
    {
        return $this->insertBinding($responseId, $this->normalizeBinding($binding));
    }

    public function findById(int $responseId): ?FormResponseView
    {
        $response = $this->formResponseHelper->findById($responseId);

        return $response === null ? null : $this->view($response);
    }

    /** @return array<string, mixed> */
    public function readAnswers(int $responseId): array
    {
        $response = $this->formResponseHelper->findById($responseId);
        if ($response === null) {
            throw new FormRuntimeException('response_unavailable');
        }

        $decoded = json_decode($response->answers, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Remplace les réponses d'une réponse existante.
     *
     * `submitted_at` et `version_id` ne changent jamais ici : une migration ou
     * un changement de version demande un contrat séparé.
     *
     * @param array<string, mixed> $answers
     */
    public function updateAnswers(int $responseId, array $answers, ?int $actorId): void
    {
        if ($this->formResponseHelper->findById($responseId) === null) {
            throw new FormRuntimeException('response_unavailable');
        }

        $this->formResponseHelper->updateAnswers($responseId, $this->encode($answers), $actorId);
    }

    private function view(FormResponse $response): FormResponseView
    {
        return FormResponseMapper::toView($response);
    }

    /**
     * L'identifiant d'hôte reste opaque, mais son format et sa taille sont
     * bornés pour éviter une valeur arbitraire ou une colonne saturée.
     *
     * @param array<string, mixed> $binding
     * @return array{owner_extension: string, owner_type: string, owner_id: string}
     */
    private function normalizeBinding(array $binding): array
    {
        $ownerExtension = (string) ($binding['owner_extension'] ?? '');
        $ownerType = (string) ($binding['owner_type'] ?? '');
        $ownerId = (string) ($binding['owner_id'] ?? '');

        if (preg_match('/\A(?:plg|mod|tpl)_[a-z][a-z0-9_]*\z/', $ownerExtension) !== 1
            || preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/', $ownerType) !== 1
            || $ownerId === ''
            || mb_strlen($ownerId) > 191) {
            throw new \InvalidArgumentException('Liaison de contexte invalide.');
        }

        return [
            'owner_extension' => $ownerExtension,
            'owner_type' => $ownerType,
            'owner_id' => $ownerId,
        ];
    }

    /** @param array{owner_extension: string, owner_type: string, owner_id: string} $binding */
    private function insertBinding(int $responseId, array $binding): int
    {
        $row = new FormResponseBinding($this);
        $row->response_id = $responseId;
        $row->owner_extension = $binding['owner_extension'];
        $row->owner_type = $binding['owner_type'];
        $row->owner_id = $binding['owner_id'];
        $row->created = new \DateTimeImmutable();

        return $this->formResponseBindingHelper->insert($row);
    }

    private function assertUsableVersion(FormDefinition $definition, FormVersion $version): void
    {
        if ($version->form_id !== $definition->id) {
            throw new \InvalidArgumentException('La version n’appartient pas à cette définition.');
        }

        if ($version->status !== 'published') {
            throw new \InvalidArgumentException('Seule une version publiée accepte une nouvelle réponse.');
        }
    }

    /** @param array<string, mixed> $answers */
    private function encode(array $answers): string
    {
        return json_encode($answers, self::JSON_FLAGS);
    }
}
