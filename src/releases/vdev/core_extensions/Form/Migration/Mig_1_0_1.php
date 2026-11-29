<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Table de limitation de débit des créations de challenge et des soumissions.
 *
 * Elle ne stocke qu'une empreinte HMAC et une fenêtre : jamais l'adresse IP
 * brute ni un contenu de formulaire.
 */
final class Mig_1_0_1 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->executeMultiple(<<<SQL
            CREATE TABLE IF NOT EXISTS `form_rate_limits` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `bucket_hash` char(64) NOT NULL,
                `action` varchar(20) NOT NULL,
                `window_start` datetime NOT NULL,
                `hits` int unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `idx_form_rate_limits_window` (`bucket_hash`, `action`, `window_start`),
                KEY `idx_form_rate_limits_start` (`window_start`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        SQL);

        return [];
    }
}
