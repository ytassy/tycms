<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Double authentification et validation des adresses e-mail.
 *
 * Les facteurs TOTP et SMS peuvent être multiples : le libellé les distingue
 * dans l'interface. L'e-mail reste unique par compte, par construction.
 * `users.email_verified` vaut 1 par défaut pour ne jamais bloquer un compte
 * existant lors de l'application de la migration.
 */
final class Mig_1_2_1 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->execute(
            'ALTER TABLE `users` ADD COLUMN `email_verified` tinyint(1) NOT NULL DEFAULT 1 AFTER `email`'
        );

        $this->db->executeMultiple(<<<SQL
            CREATE TABLE IF NOT EXISTS `user_mfa_factors` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `user_id` bigint unsigned NOT NULL,
                `type` varchar(16) NOT NULL,
                `label` varchar(100) NOT NULL DEFAULT '',
                `secret_data` mediumblob DEFAULT NULL,
                `secret_key_version` smallint unsigned NOT NULL DEFAULT 1,
                `verified_at` datetime NOT NULL,
                `last_used_at` datetime DEFAULT NULL,
                `last_used_step` bigint unsigned DEFAULT NULL,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `updated` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_user_mfa_factor_user` (`user_id`, `type`),
                CONSTRAINT `fk_user_mfa_factor_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                    ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `user_mfa_backup_codes` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `user_id` bigint unsigned NOT NULL,
                `code_hash` binary(32) NOT NULL,
                `used_at` datetime DEFAULT NULL,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_user_mfa_backup_hash` (`user_id`, `code_hash`),
                KEY `idx_user_mfa_backup_user` (`user_id`, `used_at`),
                CONSTRAINT `fk_user_mfa_backup_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                    ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `user_mfa_challenges` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `user_id` bigint unsigned NOT NULL,
                `context` varchar(16) NOT NULL,
                `method` varchar(16) NOT NULL,
                `factor_id` bigint unsigned DEFAULT NULL,
                `challenge_hash` char(64) NOT NULL,
                `secret_data` mediumblob DEFAULT NULL,
                `secret_key_version` smallint unsigned NOT NULL DEFAULT 1,
                `code_hash` binary(32) DEFAULT NULL,
                `attempts` tinyint unsigned NOT NULL DEFAULT 0,
                `sends` tinyint unsigned NOT NULL DEFAULT 0,
                `failed` tinyint(1) NOT NULL DEFAULT 0,
                `last_sent` datetime DEFAULT NULL,
                `expires_at` datetime NOT NULL,
                `consumed_at` datetime DEFAULT NULL,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`),
                KEY `idx_user_mfa_challenge_user` (`user_id`, `context`, `created`),
                KEY `idx_user_mfa_challenge_failed` (`user_id`, `failed`, `created`),
                KEY `idx_user_mfa_challenge_factor` (`factor_id`),
                CONSTRAINT `fk_user_mfa_challenge_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                    ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_user_mfa_challenge_factor`
                    FOREIGN KEY (`factor_id`) REFERENCES `user_mfa_factors` (`id`)
                    ON UPDATE CASCADE ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `user_email_changes` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `user_id` bigint unsigned NOT NULL,
                `old_email` varchar(100) NOT NULL,
                `new_email` varchar(100) NOT NULL,
                `token_hash` binary(32) NOT NULL,
                `expires_at` datetime NOT NULL,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_user_email_change` (`user_id`),
                UNIQUE KEY `uq_email_change_token` (`token_hash`),
                CONSTRAINT `fk_user_email_change_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                    ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `user_email_verifications` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `user_id` bigint unsigned NOT NULL,
                `email` varchar(100) NOT NULL,
                `token_hash` binary(32) NOT NULL,
                `expires_at` datetime NOT NULL,
                `last_sent` datetime NOT NULL,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_user_email_verification` (`user_id`),
                UNIQUE KEY `uq_email_verification_token` (`token_hash`),
                CONSTRAINT `fk_user_email_verification_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                    ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        SQL);

        return [
            'tables' => [
                'user_mfa_factors',
                'user_mfa_backup_codes',
                'user_mfa_challenges',
                'user_email_changes',
                'user_email_verifications',
            ],
            'columns' => ['users.email_verified'],
        ];
    }
}
