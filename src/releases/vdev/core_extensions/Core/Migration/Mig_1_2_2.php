<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Fenêtres de limitation MFA par événement et verrou de réservation par compte.
 *
 * Les envois et échecs sont datés individuellement, ce qui rend les fenêtres
 * glissantes exactes même lorsqu'un challenge a été créé avant la fenêtre.
 * `user_mfa_rate_locks` fournit une ligne stable à verrouiller pendant la
 * vérification et la réservation d'un envoi.
 */
final class Mig_1_2_2 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->executeMultiple(<<<SQL
            CREATE TABLE IF NOT EXISTS `user_mfa_rate_events` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `user_id` bigint unsigned NOT NULL,
                `kind` varchar(16) NOT NULL,
                `method` varchar(16) NOT NULL,
                `created_at` datetime NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`),
                KEY `idx_user_mfa_rate_event_user` (`user_id`, `kind`, `method`, `created_at`),
                KEY `idx_user_mfa_rate_event_created` (`created_at`),
                CONSTRAINT `fk_user_mfa_rate_event_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                    ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `user_mfa_rate_locks` (
                `user_id` bigint unsigned NOT NULL,
                PRIMARY KEY (`user_id`),
                CONSTRAINT `fk_user_mfa_rate_lock_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                    ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        SQL);

        return ['tables' => ['user_mfa_rate_events', 'user_mfa_rate_locks']];
    }
}
