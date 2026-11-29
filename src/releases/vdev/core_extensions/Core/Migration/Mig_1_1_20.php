<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Challenges du captcha de preuve de travail.
 *
 * La table ne conserve que le strict nécessaire à la vérification et à
 * l'anti-rejeu : identifiant aléatoire, challenge, difficulté, liaisons
 * techniques hachées, expiration et consommation. Aucune adresse IP, aucun
 * User-Agent et aucune réponse utilisateur en clair n'y sont stockés.
 */
final class Mig_1_1_20 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->execute(<<<SQL
            CREATE TABLE IF NOT EXISTS `core_pow_captcha_challenges` (
                `id` char(36) NOT NULL,
                `challenge` varchar(64) NOT NULL,
                `difficulty` tinyint unsigned NOT NULL,
                `purpose` varchar(64) NOT NULL,
                `context_hash` char(64) NOT NULL,
                `session_fingerprint` char(64) NOT NULL,
                `ip_fingerprint` char(64) NOT NULL,
                `expires_at` datetime NOT NULL,
                `consumed_at` datetime NULL DEFAULT NULL,
                `created_at` datetime NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_core_pow_captcha_challenge` (`challenge`),
                KEY `idx_core_pow_captcha_ip_created` (`ip_fingerprint`, `created_at`),
                KEY `idx_core_pow_captcha_expires` (`expires_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        return [
            'tables' => ['core_pow_captcha_challenges'],
            'indexes' => [
                'core_pow_captcha_challenges.uq_core_pow_captcha_challenge',
                'core_pow_captcha_challenges.idx_core_pow_captcha_ip_created',
                'core_pow_captcha_challenges.idx_core_pow_captcha_expires',
            ],
        ];
    }
}
