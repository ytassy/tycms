<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Jetons de soumission consommés et index de liste des réponses.
 *
 * Une réponse peut être supprimée par un administrateur ; le hash du jeton doit
 * survivre à cette suppression pour empêcher un rejeu encore valide. La table ne
 * contient aucune réponse, adresse ou donnée personnelle, uniquement l'empreinte
 * SHA-256 et les identifiants techniques du contexte.
 */
final class Mig_1_0_2 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->execute(<<<SQL
            CREATE TABLE IF NOT EXISTS `form_consumed_tokens` (
                `token_hash` char(64) NOT NULL,
                `space_id` bigint unsigned NOT NULL,
                `form_id` bigint unsigned NOT NULL,
                `version_id` bigint unsigned NOT NULL,
                `consumed_at` datetime NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`token_hash`),
                KEY `idx_form_consumed_tokens_form` (`form_id`, `consumed_at`),
                KEY `idx_form_consumed_tokens_space` (`space_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        SQL);

        // Le tri administratif récent utilise (form_id, submitted_at, id).
        $this->db->execute(
            'CREATE INDEX IF NOT EXISTS `idx_form_responses_form_submitted` '
            . 'ON `form_responses` (`form_id`, `submitted_at`, `id`)',
        );

        return [
            'tables' => ['form_consumed_tokens'],
            'indexes' => [
                'form_consumed_tokens.idx_form_consumed_tokens_form',
                'form_consumed_tokens.idx_form_consumed_tokens_space',
                'form_responses.idx_form_responses_form_submitted',
            ],
        ];
    }
}
