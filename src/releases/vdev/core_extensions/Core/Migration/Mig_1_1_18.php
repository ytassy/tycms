<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Migration;

use Override;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Roles;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Permission de consultation du journal des événements.
 *
 * `SYS_EVENT_READ` est accordée au seul rôle Root par migration de données ;
 * elle n'est pas délégable depuis l'écran des rôles. L'insertion est idempotente
 * pour une base qui aurait déjà reçu le droit, et les autres rôles ne sont pas
 * modifiés.
 */
final class Mig_1_1_18 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        [$extension, $name] = explode('__', Permissions::SYS_EVENT_READ, 2);

        $this->db->execute(
            'INSERT INTO acl_permissions (role_id, extension, name)
             SELECT %, %, % FROM DUAL
             WHERE NOT EXISTS (
                 SELECT 1 FROM acl_permissions
                  WHERE role_id = % AND extension = % AND name = %
             )',
            [
                Roles::ROLE_ROOT,
                $extension,
                $name,
                Roles::ROLE_ROOT,
                $extension,
                $name,
            ],
        );

        return [
            'permissions' => [Permissions::SYS_EVENT_READ],
            'roles' => [Roles::ROLE_ROOT],
        ];
    }
}
