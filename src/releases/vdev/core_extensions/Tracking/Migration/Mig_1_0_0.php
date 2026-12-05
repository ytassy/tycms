<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Schéma initial du suivi d'audience.
 *
 * Les tables ne sont pas partitionnées : TyCMS utilise `space_id` comme
 * périmètre réel et les index `(space_id, date)` suffisent à l'échelle d'un
 * CMS mutualisé. L'absence de partition permet des clés étrangères et une
 * suppression en cascade lors de la purge ou de la suppression d'un Space.
 */
final class Mig_1_0_0 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->executeMultiple(<<<SQL
            CREATE TABLE IF NOT EXISTS `tracking_sessions` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `space_id` bigint unsigned NOT NULL,
                `visitor_id` char(32) NOT NULL,
                `session_key` char(64) NOT NULL,
                `started_at` datetime NOT NULL,
                `started_date` date GENERATED ALWAYS AS (cast(`started_at` as date)) VIRTUAL,
                `last_seen_at` datetime NOT NULL,
                `page_count` int unsigned NOT NULL DEFAULT 0,
                `duration_sec` int unsigned NOT NULL DEFAULT 0,
                `score` tinyint unsigned NOT NULL DEFAULT 50,
                `score_details` json NULL DEFAULT NULL,
                `is_bot` tinyint(1) NOT NULL DEFAULT 0,
                `bot_name` varchar(100) NULL DEFAULT NULL,
                `bot_type` varchar(32) NULL DEFAULT NULL,
                `bot_group` varchar(16) NULL DEFAULT NULL,
                `browser` varchar(50) NULL DEFAULT NULL,
                `browser_version` varchar(20) NULL DEFAULT NULL,
                `os` varchar(50) NULL DEFAULT NULL,
                `os_version` varchar(20) NULL DEFAULT NULL,
                `device_type` enum('desktop','mobile','tablet','bot','unknown') NOT NULL DEFAULT 'unknown',
                `device_brand` varchar(50) NULL DEFAULT NULL,
                `user_status` enum('guest','logged_in') NOT NULL DEFAULT 'guest',
                `has_been_logged` tinyint(1) NOT NULL DEFAULT 0,
                `user_id` bigint unsigned NULL DEFAULT NULL,
                `ip` varchar(45) NULL DEFAULT NULL,
                `country_code` char(2) NULL DEFAULT NULL,
                `country_name` varchar(100) NULL DEFAULT NULL,
                `region` varchar(100) NULL DEFAULT NULL,
                `city` varchar(100) NULL DEFAULT NULL,
                `latitude` decimal(9,6) NULL DEFAULT NULL,
                `longitude` decimal(9,6) NULL DEFAULT NULL,
                `browser_language` varchar(10) NULL DEFAULT NULL,
                `screen_width` smallint unsigned NULL DEFAULT NULL,
                `screen_height` smallint unsigned NULL DEFAULT NULL,
                `traffic_source` enum('direct','organic','social','paid','email','referral','internal','unknown') NOT NULL DEFAULT 'unknown',
                `social_network` varchar(50) NULL DEFAULT NULL,
                `search_engine` varchar(50) NULL DEFAULT NULL,
                `utm_source` varchar(100) NULL DEFAULT NULL,
                `utm_medium` varchar(100) NULL DEFAULT NULL,
                `utm_campaign` varchar(100) NULL DEFAULT NULL,
                `utm_content` varchar(100) NULL DEFAULT NULL,
                `utm_term` varchar(100) NULL DEFAULT NULL,
                `referrer_host` varchar(191) NULL DEFAULT NULL,
                `fbclid` varchar(255) NULL DEFAULT NULL,
                `gclid` varchar(255) NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_tracking_sessions_key` (`session_key`),
                KEY `idx_tracking_sessions_space_started` (`space_id`, `started_at`),
                KEY `idx_tracking_sessions_space_date` (`space_id`, `started_date`),
                KEY `idx_tracking_sessions_space_bot` (`space_id`, `is_bot`, `started_at`),
                KEY `idx_tracking_sessions_space_score` (`space_id`, `score`, `started_at`),
                KEY `idx_tracking_sessions_space_visitor` (`space_id`, `visitor_id`),
                CONSTRAINT `fk_tracking_sessions_space` FOREIGN KEY (`space_id`) REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_tracking_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `tracking_pageviews` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `space_id` bigint unsigned NOT NULL,
                `session_id` bigint unsigned NOT NULL,
                `page_index` int unsigned NOT NULL DEFAULT 1,
                `visited_at` datetime NOT NULL,
                `visited_date` date GENERATED ALWAYS AS (cast(`visited_at` as date)) VIRTUAL,
                `route_name` varchar(100) NULL DEFAULT NULL,
                `path` varchar(500) NOT NULL,
                `language` varchar(10) NULL DEFAULT NULL,
                `time_on_page_sec` int unsigned NULL DEFAULT NULL,
                `scroll_max_pct` tinyint unsigned NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_tracking_pageviews_space_visited` (`space_id`, `visited_at`),
                KEY `idx_tracking_pageviews_space_date` (`space_id`, `visited_date`),
                KEY `idx_tracking_pageviews_session` (`session_id`, `page_index`),
                KEY `idx_tracking_pageviews_path` (`space_id`, `path`(191)),
                CONSTRAINT `fk_tracking_pageviews_space` FOREIGN KEY (`space_id`) REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_tracking_pageviews_session` FOREIGN KEY (`session_id`) REFERENCES `tracking_sessions` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `tracking_events` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `space_id` bigint unsigned NOT NULL,
                `session_id` bigint unsigned NOT NULL,
                `pageview_id` bigint unsigned NULL DEFAULT NULL,
                `occurred_at` datetime NOT NULL,
                `occurred_date` date GENERATED ALWAYS AS (cast(`occurred_at` as date)) VIRTUAL,
                `event_type` varchar(50) NOT NULL,
                `event_label` varchar(255) NULL DEFAULT NULL,
                `event_value` int NULL DEFAULT NULL,
                `path` varchar(500) NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_tracking_events_space_occurred` (`space_id`, `occurred_at`),
                KEY `idx_tracking_events_space_date` (`space_id`, `occurred_date`),
                KEY `idx_tracking_events_session` (`session_id`, `occurred_at`),
                KEY `idx_tracking_events_type` (`space_id`, `event_type`, `occurred_at`),
                CONSTRAINT `fk_tracking_events_space` FOREIGN KEY (`space_id`) REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_tracking_events_session` FOREIGN KEY (`session_id`) REFERENCES `tracking_sessions` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_tracking_events_pageview` FOREIGN KEY (`pageview_id`) REFERENCES `tracking_pageviews` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        SQL);

        // Le rôle 2 est le rôle système ROOT des installations TyCMS. ROOT reçoit
        // uniquement la permission de lecture de cette extension.
        $this->db->execute(<<<SQL
            INSERT INTO acl_permissions (role_id, extension, name)
            SELECT 2, %, %
            WHERE NOT EXISTS (
                SELECT 1 FROM acl_permissions
                WHERE role_id = 2 AND extension = % AND name = %
            )
        SQL, ['plg_tracking', 'VIEW', 'plg_tracking', 'VIEW']);

        return [];
    }
}
