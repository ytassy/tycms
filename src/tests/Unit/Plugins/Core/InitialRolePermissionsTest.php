<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\PermissionRequirements;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Roles;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\InitialRolePermissions;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class InitialRolePermissionsTest extends FrameworkTestCase
{
    public function testInitialRolesAreCompleteAndSpaceAdminExcludesInstallationPrivileges(): void
    {
        $definitions = (new Permissions($this->createApplication()))->getPermissions();
        $requirements = new PermissionRequirements(['plg_core' => $definitions]);
        $roles = InitialRolePermissions::fromCoreCatalog($definitions);
        foreach ($roles as $permissions) {
            self::assertSame([], $requirements->missingFrom($permissions));
            self::assertCount(count(array_unique($permissions)), $permissions);
        }
        self::assertCount(count($definitions), $roles[Roles::ROLE_ROOT]);
        self::assertSame([Permissions::MEMBER], $roles[Roles::ROLE_MEMBER]);
        self::assertContains(Permissions::SPACE_ADMIN, $roles[Roles::ROLE_ADMIN_SPACE]);
        self::assertContains(Permissions::GROUP_ROLES_ASSIGN, $roles[Roles::ROLE_ADMIN_SPACE]);
        foreach ([Permissions::ROOT, Permissions::USERS_ADMIN,
            Permissions::FONT_MANAGE, Permissions::SSO_CRUD] as $reserved) {
            self::assertNotContains($reserved, $roles[Roles::ROLE_ADMIN_SPACE]);
        }
    }
}
