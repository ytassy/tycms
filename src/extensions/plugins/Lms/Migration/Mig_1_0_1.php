<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Migration;

use Override;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Roles;
use YTassy\Tycms\Extensions\BaseMigrationVersion;
use YTassy\Tycms\Plugins\Lms\Permissions;

/**
 * Droits de consultation des acceptations.
 *
 * La migration 1.0.0 est déjà enregistrée sur les installations existantes :
 * un nouveau numéro de version est donc nécessaire pour attribuer ce droit
 * sans réinstaller l'extension. L'insertion reste idempotente pour les
 * installations neuves, qui exécutent les deux migrations à la suite.
 */
final class Mig_1_0_1 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        [$extension, $name] = explode('__', Permissions::ACCEPTANCES, 2);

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
            'permissions' => [Permissions::ACCEPTANCES],
            'roles' => [Roles::ROLE_ROOT],
        ];
    }
}
