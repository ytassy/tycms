<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Helper;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\Form\Models\FormResponseBinding;

/**
 * Accès SQL aux liaisons de contexte.
 *
 * Une réponse a au plus un hôte principal ; un même document peut en revanche
 * porter plusieurs réponses. La table ne donne aucun droit à elle seule.
 */
final class FormResponseBindingHelper extends BaseHelper
{
    public function insert(FormResponseBinding $binding): int
    {
        $this->db->execute(
            'INSERT INTO form_response_bindings
             (response_id, owner_extension, owner_type, owner_id, created)
             VALUES (%, %, %, %, %)',
            [
                $binding->response_id,
                $binding->owner_extension,
                $binding->owner_type,
                $binding->owner_id,
                $binding->created,
            ],
        );

        return $this->db->getLastInsertId();
    }

    public function deleteForResponse(int $responseId): void
    {
        $this->db->execute('DELETE FROM form_response_bindings WHERE response_id = %', [$responseId]);
    }

    public function findForResponse(int $responseId): ?FormResponseBinding
    {
        return $this->db->selectOrmOneOrNull(
            FormResponseBinding::class,
            'SELECT * FROM form_response_bindings WHERE response_id = % LIMIT 1',
            [$responseId],
        );
    }

    /** @return list<FormResponseBinding> */
    public function listByOwner(string $ownerExtension, string $ownerType, string $ownerId): array
    {
        return $this->db->selectOrm(
            FormResponseBinding::class,
            'SELECT * FROM form_response_bindings
             WHERE owner_extension = % AND owner_type = % AND owner_id = %
             ORDER BY id',
            [$ownerExtension, $ownerType, $ownerId],
        );
    }
}
