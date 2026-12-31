<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Migration;

use Override;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Roles;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Permission du canal de notification « webhook générique ».
 *
 * Le webhook peut joindre une URL HTTPS quelconque : le droit est accordé au
 * seul rôle Root par migration de données et n'est pas délégable depuis
 * l'éditeur de rôles. L'insertion est idempotente pour une base qui aurait déjà
 * reçu le droit, et les autres rôles ne sont pas modifiés.
 *
 * Une installation neuve reçoit la permission par les prérequis de
 * `Permissions::ROOT` ; cette migration ne sert donc qu'aux bases existantes.
 */
final class Mig_1_1_19 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        [$extension, $name] = explode('__', Permissions::NOTIFICATION_CHANNEL_WEBHOOK, 2);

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
            'permissions' => [Permissions::NOTIFICATION_CHANNEL_WEBHOOK],
            'roles' => [Roles::ROLE_ROOT],
        ];
    }
}
