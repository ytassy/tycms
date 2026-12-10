<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Boîte de réception des notifications.
 *
 * Une ligne est créée par le job de fan-out, après le commit du métier, à
 * partir de la ligne `event_log` de l’occurrence. La notification garde son
 * contenu lorsque la ligne de journal est purgée : `event_id` passe alors à
 * `NULL`.
 *
 * L’unique `(event_id, user_id)` rend le job de fan-out idempotent : un rejeu
 * technique de la file ne crée pas de seconde notification. Aucune clé ne
 * porte d’occurrence métier, car la file peut relivrer un job après un crash.
 *
 * La colonne `ui` et les index de lecture de la boîte sont ajoutés par
 * `Mig_1_1_17`, avec les tables de livraison du même lot.
 */
final class Mig_1_1_16 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->execute(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `notifications` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `event_id` bigint unsigned NULL DEFAULT NULL,
                `user_id` bigint unsigned NOT NULL,
                `space_id` bigint unsigned NOT NULL,
                `event_type` varchar(100) NOT NULL,
                `category` varchar(16) NOT NULL DEFAULT 'user',
                `severity` varchar(16) NOT NULL DEFAULT 'info',
                `title` varchar(255) NOT NULL,
                `body` text NULL,
                `url_path` varchar(500) NULL DEFAULT NULL,
                `seen_date` datetime NULL DEFAULT NULL,
                `handled_date` datetime NULL DEFAULT NULL,
                `created_at` datetime NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `idx_notifications_event_user` (`event_id`, `user_id`),
                KEY `idx_notifications_user_created` (`user_id`, `created_at`),
                KEY `idx_notifications_user_unseen` (`user_id`, `seen_date`, `created_at`),
                KEY `idx_notifications_user_unhandled` (`user_id`, `handled_date`, `created_at`),
                KEY `idx_notifications_space_created` (`space_id`, `created_at`),
                KEY `idx_notifications_created` (`created_at`),
                CONSTRAINT `fk_notifications_event` FOREIGN KEY (`event_id`)
                    REFERENCES `event_log` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
                CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`)
                    REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_notifications_space` FOREIGN KEY (`space_id`)
                    REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        return [
            'tables' => ['notifications'],
            'indexes' => [
                'notifications.idx_notifications_event_user',
                'notifications.idx_notifications_user_created',
                'notifications.idx_notifications_user_unseen',
                'notifications.idx_notifications_user_unhandled',
                'notifications.idx_notifications_space_created',
                'notifications.idx_notifications_created',
            ],
        ];
    }
}
