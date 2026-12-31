<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Helper;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;

/**
 * Empreintes de jetons de soumission consommés.
 *
 * La table survit à la suppression d'une réponse : un jeton encore valide ne
 * peut pas recréer une réponse après un effacement administratif. Aucune
 * réponse, adresse ou donnée personnelle n'est stockée ici.
 */
final class FormConsumedTokenHelper extends BaseHelper
{
    /** @return bool true si le jeton est nouveau, false s'il a déjà été consommé. */
    public function consume(string $tokenHash, int $spaceId, int $formId, int $versionId): bool
    {
        try {
            $this->db->execute(
                'INSERT INTO form_consumed_tokens (token_hash, space_id, form_id, version_id, consumed_at)
                 VALUES (%, %, %, %, UTC_TIMESTAMP())',
                [$tokenHash, $spaceId, $formId, $versionId],
            );

            return true;
        } catch (\mysqli_sql_exception $exception) {
            if ($exception->getCode() === 1062) {
                return false;
            }

            throw $exception;
        }
    }
}
