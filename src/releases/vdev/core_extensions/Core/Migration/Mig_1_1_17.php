<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Canaux de notification, préférences et historique des livraisons.
 *
 * `user_notification_channels` porte deux natures de lignes :
 *
 * - les canaux globaux fournis par Core (`user_id IS NULL`) : `ui` et `email`.
 *   L'email vise toujours l'adresse du compte destinataire ; il ne porte aucun
 *   secret et ne se supprime pas ;
 * - les connexions personnelles externes (`user_id` renseigné) : Telegram,
 *   Slack et Discord. Leur secret est chiffré par `CryptHelper`.
 *
 * Les identifiants globaux restent sous 1000 et les connexions personnelles
 * commencent à 1000, comme les rôles et les groupes système : une préférence ou
 * une livraison ne peut donc pas confondre un canal fourni par Core avec une
 * connexion créée par un compte.
 *
 * `notification_preferences` vise une ligne de canal précise, pas seulement un
 * type. Deux webhooks Discord d'un même compte restent ainsi réglables
 * séparément. Aucune préférence n'est enregistrée pour `ui`, qui est toujours
 * livré dans la boîte de réception.
 *
 * `notification_deliveries` est un historique : `channel_id` n'a pas de clé
 * étrangère, car la suppression d'une connexion ne doit pas effacer la trace
 * des envois déjà tentés.
 */
final class Mig_1_1_17 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->execute(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `user_notification_channels` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `user_id` bigint unsigned NULL DEFAULT NULL,
                `provider` varchar(32) NOT NULL,
                `label` varchar(100) NOT NULL,
                `config` json NOT NULL,
                `secret` text NOT NULL,
                `enabled` tinyint(1) NOT NULL DEFAULT 1,
                `verified_at` datetime NULL DEFAULT NULL,
                `last_error_code` varchar(50) NULL DEFAULT NULL,
                `last_error_at` datetime NULL DEFAULT NULL,
                `created_at` datetime NOT NULL DEFAULT current_timestamp(),
                `updated_at` datetime NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `idx_user_channels_label` (`user_id`, `provider`, `label`),
                KEY `idx_user_channels_user` (`user_id`, `enabled`),
                CONSTRAINT `fk_user_channels_user` FOREIGN KEY (`user_id`)
                    REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        // Canaux fournis par Core, disponibles pour tous les comptes.
        $this->db->execute(
            'INSERT INTO `user_notification_channels`
                (`id`, `user_id`, `provider`, `label`, `config`, `secret`, `enabled`)
             VALUES
                (1, NULL, % , % , % , % , 1),
                (2, NULL, % , % , % , % , 1)',
            [
                'ui', 'Interface', '{}', '',
                'email', 'E-mail du compte', '{}', '',
            ],
        );

        // Les connexions personnelles commencent à 1000 : un identifiant sous
        // cette borne désigne toujours un canal fourni par Core.
        $this->db->execute('ALTER TABLE `user_notification_channels` AUTO_INCREMENT = 1000');

        $this->db->execute(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `notification_preferences` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `user_id` bigint unsigned NOT NULL,
                `event_type` varchar(100) NOT NULL,
                `channel` varchar(32) NOT NULL,
                `channel_id` bigint unsigned NOT NULL,
                `enabled` tinyint(1) NOT NULL DEFAULT 1,
                `include_self` tinyint(1) NOT NULL DEFAULT 0,
                `include_others` tinyint(1) NOT NULL DEFAULT 1,
                `created_at` datetime NOT NULL DEFAULT current_timestamp(),
                `updated_at` datetime NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `idx_notification_preferences`
                    (`user_id`, `event_type`, `channel`, `channel_id`),
                KEY `idx_notification_preferences_event` (`event_type`, `channel`),
                KEY `idx_notification_preferences_channel` (`channel_id`),
                CONSTRAINT `fk_notification_preferences_user` FOREIGN KEY (`user_id`)
                    REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_notification_preferences_channel` FOREIGN KEY (`channel_id`)
                    REFERENCES `user_notification_channels` (`id`)
                    ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        // Affichage dans la boîte de réception : une préférence UI par
        // événement peut masquer une notification sans la supprimer, car elle
        // reste nécessaire aux livraisons externes.
        //
        // Les index de la boîte portent `ui` juste après `user_id` : les
        // lectures, les compteurs et les marquages filtrent toujours un compte
        // et l'affichage. `idx_notifications_user_created` garde `id` pour le
        // parcours par keyset dans le même ordre que le tri.
        $this->db->execute(<<<'SQL'
            ALTER TABLE `notifications`
                ADD COLUMN `ui` tinyint(1) NOT NULL DEFAULT 1 AFTER `url_path`,
                DROP INDEX `idx_notifications_user_created`,
                ADD KEY `idx_notifications_user_created` (`user_id`, `ui`, `created_at`, `id`),
                DROP INDEX `idx_notifications_user_unseen`,
                ADD KEY `idx_notifications_user_unseen` (`user_id`, `ui`, `seen_date`),
                DROP INDEX `idx_notifications_user_unhandled`,
                ADD KEY `idx_notifications_user_unhandled` (`user_id`, `ui`, `handled_date`, `id`)
            SQL);

        $this->db->execute(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `notification_deliveries` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `notification_id` bigint unsigned NOT NULL,
                `space_id` bigint unsigned NOT NULL,
                `channel` varchar(32) NOT NULL,
                `channel_id` bigint unsigned NOT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'pending',
                `attempts` smallint unsigned NOT NULL DEFAULT 0,
                `job_id` bigint unsigned NULL DEFAULT NULL,
                `data` json NULL,
                `created_at` datetime NOT NULL DEFAULT current_timestamp(),
                `sent_at` datetime NULL DEFAULT NULL,
                `finished_at` datetime NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `idx_deliveries_notification_channel`
                    (`notification_id`, `channel`, `channel_id`),
                KEY `idx_deliveries_status_created` (`status`, `created_at`),
                KEY `idx_deliveries_channel_status` (`channel`, `status`, `created_at`),
                KEY `idx_deliveries_space_created` (`space_id`, `created_at`),
                KEY `idx_deliveries_job` (`job_id`),
                CONSTRAINT `fk_deliveries_notification` FOREIGN KEY (`notification_id`)
                    REFERENCES `notifications` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_deliveries_space` FOREIGN KEY (`space_id`)
                    REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_deliveries_job` FOREIGN KEY (`job_id`)
                    REFERENCES `jobs` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        return [
            'tables' => [
                'user_notification_channels',
                'notification_preferences',
                'notification_deliveries',
            ],
            'indexes' => [
                'user_notification_channels.idx_user_channels_label',
                'user_notification_channels.idx_user_channels_user',
                'notification_preferences.idx_notification_preferences',
                'notification_preferences.idx_notification_preferences_event',
                'notification_preferences.idx_notification_preferences_channel',
                'notification_deliveries.idx_deliveries_notification_channel',
                'notification_deliveries.idx_deliveries_status_created',
                'notification_deliveries.idx_deliveries_channel_status',
                'notification_deliveries.idx_deliveries_space_created',
                'notification_deliveries.idx_deliveries_job',
                'notifications.idx_notifications_user_created',
                'notifications.idx_notifications_user_unseen',
                'notifications.idx_notifications_user_unhandled',
            ],
            'columns' => ['notifications.ui'],
        ];
    }
}
