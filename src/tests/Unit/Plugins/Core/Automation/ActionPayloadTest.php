<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\Automation\Support\GroupPayload;
use YTassy\Tycms\CoreExts\Core\Automation\Support\PagePayload;
use YTassy\Tycms\CoreExts\Core\Automation\Support\RolePayload;
use YTassy\Tycms\CoreExts\Core\Automation\Support\UserPayload;

final class ActionPayloadTest extends TestCase
{
    #[Test]
    public function pageFieldsAreProjectedInCamelCase(): void
    {
        $page = PagePayload::map([
            'id' => '4',
            'space_id' => '2',
            'user_defined' => '1',
            'name' => 'Accueil',
            'description' => '',
            'type' => '2',
            'status' => '1',
            'access_edit_role_id' => '7',
            'updated' => '2027-01-01T10:00:00+00:00',
            'canEdit' => true,
        ]);

        self::assertSame(4, $page['id']);
        self::assertSame(2, $page['spaceId']);
        self::assertTrue($page['userDefined']);
        self::assertSame(7, $page['accessEditRoleId']);
        self::assertTrue($page['canEdit']);
        self::assertArrayNotHasKey('space_id', $page);
    }

    #[Test]
    public function roleFieldsAreProjectedInCamelCase(): void
    {
        $role = RolePayload::map([
            'id' => 9,
            'space_id' => 2,
            'space_title' => 'Site',
            'name' => 'Éditeur',
            'description' => '',
            'type' => 1,
            'user_defined' => true,
            'technical_name' => null,
            'permissions' => ['plg_core__PAGE_READ'],
            'can_edit_details' => true,
            'assignment_notice' => null,
            'can_edit' => true,
            'can_delete' => true,
        ]);

        self::assertSame(2, $role['spaceId']);
        self::assertSame('Site', $role['spaceTitle']);
        self::assertTrue($role['userDefined']);
        self::assertTrue($role['canEditDetails']);
        self::assertArrayNotHasKey('space_id', $role);
    }

    #[Test]
    public function groupFieldsAndNestedRolesAreProjectedInCamelCase(): void
    {
        $group = GroupPayload::map([
            'id' => 12,
            'space_id' => 2,
            'space_title' => 'Site',
            'parent_id' => 3,
            'name' => 'Rédacteurs',
            'description' => '',
            'technical_name' => null,
            'roles' => [[
                'id' => 8,
                'name' => 'Éditeur',
                'space_id' => 2,
                'type' => 1,
            ]],
            'role_ids' => [8],
            'can_edit' => true,
            'can_assign_roles' => false,
            'assignment_notice' => null,
            'can_delete' => true,
        ]);

        self::assertSame(2, $group['spaceId']);
        self::assertSame(3, $group['parentId']);
        self::assertSame([8], $group['roleIds']);
        self::assertSame(2, $group['roles'][0]['spaceId']);
        self::assertFalse($group['canAssignRoles']);

        $spaces = GroupPayload::spaces([[
            'id' => 2,
            'title' => 'Site',
            'can_create' => true,
            'can_assign_roles' => false,
        ]]);

        self::assertTrue($spaces[0]['canCreate']);
        self::assertFalse($spaces[0]['canAssignRoles']);
    }

    #[Test]
    public function userFieldsAndRelationsAreProjectedInCamelCase(): void
    {
        $user = UserPayload::map([
            'id' => 15,
            'space_id' => 2,
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@example.test',
            'timezone' => 'Europe/Paris',
            'blocked' => false,
            'groups' => [[
                'id' => 16,
                'name' => 'Rédacteurs',
                'space_id' => 2,
            ]],
            'roles' => [[
                'id' => 8,
                'name' => 'Éditeur',
                'space_id' => 2,
                'target_space_id' => 2,
                'type' => 1,
            ]],
        ]);

        self::assertSame(2, $user['spaceId']);
        self::assertSame(2, $user['groups'][0]['spaceId']);
        self::assertSame(2, $user['roles'][0]['spaceId']);
        self::assertSame(2, $user['roles'][0]['targetSpaceId']);
    }
}
