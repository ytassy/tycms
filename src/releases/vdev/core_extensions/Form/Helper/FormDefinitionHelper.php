<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Helper;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\Form\Models\FormDefinition;
use YTassy\Tycms\DB\FormatIn;

/**
 * Accès SQL aux définitions de formulaire.
 *
 * Le helper ne décide d'aucune ACL : le WF vérifie le Space réel avant de lire
 * ou d'écrire. Les lectures de publication passent par `findByIdForUpdate` pour
 * prendre le verrou dans l'ordre commun aux autres chemins.
 */
final class FormDefinitionHelper extends BaseHelper
{
    public function findById(int $id): ?FormDefinition
    {
        return $this->db->selectOrmOneOrNull(
            FormDefinition::class,
            'SELECT * FROM form_definitions WHERE id = % LIMIT 1',
            [$id],
        );
    }

    public function findByIdForUpdate(int $id): ?FormDefinition
    {
        return $this->db->selectOrmOneOrNull(
            FormDefinition::class,
            'SELECT * FROM form_definitions WHERE id = % LIMIT 1 FOR UPDATE',
            [$id],
        );
    }

    /**
     * Définitions visibles dans les Spaces autorisés.
     *
     * @param list<int> $spaceIds
     * @return list<FormDefinition>
     */
    public function listBySpaceIds(array $spaceIds, int $limit = 100): array
    {
        if ($spaceIds === []) {
            return [];
        }

        return $this->db->selectOrm(
            FormDefinition::class,
            'SELECT * FROM form_definitions
             WHERE space_id IN (%)
             ORDER BY updated DESC, id DESC
             LIMIT %',
            [FormatIn::get($spaceIds), $limit],
        );
    }

    public function insert(FormDefinition $definition): int
    {
        $this->db->execute(
            'INSERT INTO form_definitions
             (space_id, admin_title, status, published_version_id, draft_version_id, created_by, updated_by, created)
             VALUES (%, %, %, %, %, %, %, %)',
            [
                $definition->space_id,
                $definition->admin_title,
                $definition->status,
                $definition->published_version_id,
                $definition->draft_version_id,
                $definition->created_by,
                $definition->updated_by,
                $definition->created,
            ],
        );

        return $this->db->getLastInsertId();
    }

    public function update(FormDefinition $definition): int
    {
        return $this->db->execute(
            'UPDATE form_definitions
             SET admin_title = %, status = %, published_version_id = %, draft_version_id = %,
                 updated_by = %, updated = now()
             WHERE id = %',
            [
                $definition->admin_title,
                $definition->status,
                $definition->published_version_id,
                $definition->draft_version_id,
                $definition->updated_by,
                $definition->id,
            ],
        );
    }

    /** Renomme la définition sans toucher aux versions ni aux pointeurs. */
    public function updateAdminTitle(int $definitionId, string $adminTitle, ?int $actorId): void
    {
        $this->db->execute(
            'UPDATE form_definitions SET admin_title = %, updated = now(), updated_by = % WHERE id = %',
            [$adminTitle, $actorId, $definitionId],
        );
    }

    /** Met à jour les deux pointeurs de version d'un seul tenant. */
    public function setPointers(
        int $definitionId,
        ?int $publishedVersionId,
        ?int $draftVersionId,
        ?int $actorId,
    ): void {
        $this->db->execute(
            'UPDATE form_definitions
             SET published_version_id = %, draft_version_id = %, updated = now(), updated_by = %
             WHERE id = %',
            [$publishedVersionId, $draftVersionId, $actorId, $definitionId],
        );
    }

    public function archive(int $definitionId, ?int $actorId): void
    {
        $this->db->execute(
            "UPDATE form_definitions
             SET status = 'archived', archived_at = now(), updated = now(), updated_by = %
             WHERE id = % AND status = 'active'",
            [$actorId, $definitionId],
        );
    }
}
