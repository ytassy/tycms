<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Schéma initial de Dataviz.
 *
 * Les datasets de code ne sont pas stockés. Seuls les datasets SQL, les charts
 * et les dashboards vivent en base, rattachés au Space. Le rôle requis d’un
 * dashboard est une clé étrangère : il ne peut pas être supprimé tant qu’un
 * dashboard le référence.
 */
final class Mig_1_0_0 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->executeMultiple(<<<SQL
            CREATE TABLE IF NOT EXISTS `dataviz_datasets` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `space_id` bigint unsigned NOT NULL,
                `title` varchar(255) NOT NULL,
                `description` text NULL DEFAULT NULL,
                `sql_text` mediumtext NOT NULL,
                `mode` varchar(20) NOT NULL DEFAULT 'detail',
                `columns_json` json NULL DEFAULT NULL,
                `parameters_json` json NULL DEFAULT NULL,
                `max_rows` int unsigned NOT NULL DEFAULT 5000,
                `created_by` bigint unsigned NULL DEFAULT NULL,
                `updated_by` bigint unsigned NULL DEFAULT NULL,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `updated` datetime NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_dataviz_datasets_space` (`space_id`),
                CONSTRAINT `fk_dataviz_datasets_space` FOREIGN KEY (`space_id`) REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_dataviz_datasets_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
                CONSTRAINT `fk_dataviz_datasets_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `dataviz_charts` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `space_id` bigint unsigned NOT NULL,
                `title` varchar(255) NOT NULL,
                `description` text NULL DEFAULT NULL,
                `dataset_ref` varchar(191) NOT NULL,
                `config_json` json NOT NULL,
                `created_by` bigint unsigned NULL DEFAULT NULL,
                `updated_by` bigint unsigned NULL DEFAULT NULL,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `updated` datetime NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_dataviz_charts_space` (`space_id`),
                KEY `idx_dataviz_charts_dataset` (`space_id`, `dataset_ref`),
                CONSTRAINT `fk_dataviz_charts_space` FOREIGN KEY (`space_id`) REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_dataviz_charts_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
                CONSTRAINT `fk_dataviz_charts_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `dataviz_dashboards` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `space_id` bigint unsigned NOT NULL,
                `title` varchar(255) NOT NULL,
                `description` text NULL DEFAULT NULL,
                `config_json` json NOT NULL,
                `required_role_id` bigint unsigned NULL DEFAULT NULL,
                `created_by` bigint unsigned NULL DEFAULT NULL,
                `updated_by` bigint unsigned NULL DEFAULT NULL,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `updated` datetime NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_dataviz_dashboards_space` (`space_id`),
                KEY `idx_dataviz_dashboards_role` (`required_role_id`),
                CONSTRAINT `fk_dataviz_dashboards_space` FOREIGN KEY (`space_id`) REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_dataviz_dashboards_role` FOREIGN KEY (`required_role_id`) REFERENCES `acl_roles` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
                CONSTRAINT `fk_dataviz_dashboards_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
                CONSTRAINT `fk_dataviz_dashboards_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        SQL);

        // Le rôle 2 est le rôle système ROOT des installations TyCMS. ROOT
        // reçoit les trois permissions ; SQL reste ensuite accordable par ROOT
        // uniquement, car elle n’est pas `RoleCrudManageable`.
        foreach (['VIEW', 'EDIT', 'SQL'] as $name) {
            $this->db->execute(<<<SQL
                INSERT INTO acl_permissions (role_id, extension, name)
                SELECT 2, %, %
                WHERE NOT EXISTS (
                    SELECT 1 FROM acl_permissions
                    WHERE role_id = 2 AND extension = % AND name = %
                )
            SQL, ['plg_dataviz', $name, 'plg_dataviz', $name]);
        }

        return [];
    }
}
