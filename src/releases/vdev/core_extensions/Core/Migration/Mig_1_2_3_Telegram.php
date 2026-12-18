<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Support du moyen de double authentification Telegram.
 *
 * `approved_at` distingue l'approbation posée par la relève Telegram de la
 * consommation par la session intermédiaire. `mfa_provider_state` porte l'état
 * de relève des fournisseurs externes, une ligne par fournisseur.
 */
final class Mig_1_2_3_Telegram extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->execute(
            'ALTER TABLE `user_mfa_challenges` ADD COLUMN `approved_at` datetime DEFAULT NULL AFTER `consumed_at`'
        );

        $this->db->executeMultiple(<<<SQL
            CREATE TABLE IF NOT EXISTS `mfa_provider_state` (
                `provider` varchar(32) NOT NULL,
                `state` json NOT NULL,
                `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                PRIMARY KEY (`provider`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        SQL);

        return [
            'tables' => ['mfa_provider_state'],
            'columns' => ['user_mfa_challenges.approved_at'],
        ];
    }
}
