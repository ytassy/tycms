<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Migration;

use Override;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Roles;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Redirections d’URL internes, par Space.
 *
 * La source est un chemin demandé (path + query) et la destination une URL
 * interne. Le hash de source rend l’unicité indexable malgré la longueur du
 * chemin. Le compteur de hits reste informatif ; aucune donnée de visiteur
 * n’est conservée.
 */
final class Mig_1_1_22 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->executeMultiple(<<<SQL
            CREATE TABLE IF NOT EXISTS `redirects` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `space_id` bigint unsigned NOT NULL,
                `source_path` varchar(1024) NOT NULL,
                `source_hash` char(64) NOT NULL,
                `target_path` varchar(1024) NOT NULL,
                `status_code` smallint unsigned NOT NULL DEFAULT 301,
                `active` tinyint(1) NOT NULL DEFAULT 1,
                `hits` bigint unsigned NOT NULL DEFAULT 0,
                `last_hit_at` datetime NULL DEFAULT NULL,
                `created_by` bigint unsigned NOT NULL DEFAULT 0,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `modified_by` bigint unsigned NOT NULL DEFAULT 0,
                `modified` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_redirects_space_source` (`space_id`, `source_hash`),
                KEY `idx_redirects_space_active` (`space_id`, `active`),
                CONSTRAINT `fk_redirects_space` FOREIGN KEY (`space_id`) REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        [$extension, $name] = explode('__', Permissions::REDIRECT_MANAGE, 2);

        $this->db->execute(
            'INSERT INTO acl_permissions (role_id, extension, name)
             SELECT %, %, % FROM DUAL
             WHERE NOT EXISTS (
                 SELECT 1 FROM acl_permissions
                  WHERE role_id = % AND extension = % AND name = %
             )',
            [Roles::ROLE_ROOT, $extension, $name, Roles::ROLE_ROOT, $extension, $name],
        );

        return [
            'tables' => ['redirects'],
            'permissions' => [Permissions::REDIRECT_MANAGE],
            'roles' => [Roles::ROLE_ROOT],
        ];
    }
}
