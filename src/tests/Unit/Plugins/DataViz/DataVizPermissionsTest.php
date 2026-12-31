<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\DataViz;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\PermDef;
use YTassy\Tycms\CoreExts\DataViz\Permissions;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class DataVizPermissionsTest extends FrameworkTestCase
{
    #[Test]
    public function permissionsUseTheExtensionPrefix(): void
    {
        $permissions = $this->permissions();

        self::assertArrayHasKey('plg_dataviz__VIEW', $permissions);
        self::assertArrayHasKey('plg_dataviz__EDIT', $permissions);
        self::assertArrayHasKey('plg_dataviz__SQL', $permissions);
    }

    #[Test]
    public function editRequiresViewAndSqlRequiresEdit(): void
    {
        $permissions = $this->permissions();

        self::assertSame(['plg_dataviz__VIEW'], $permissions['plg_dataviz__EDIT']->requiresPermissions);
        self::assertSame(['plg_dataviz__EDIT'], $permissions['plg_dataviz__SQL']->requiresPermissions);
    }

    #[Test]
    public function onlyRootCanDelegateTheSqlPermission(): void
    {
        $permissions = $this->permissions();

        self::assertTrue($permissions['plg_dataviz__VIEW']->manageableByRoleCrud);
        self::assertTrue($permissions['plg_dataviz__EDIT']->manageableByRoleCrud);
        self::assertFalse($permissions['plg_dataviz__SQL']->manageableByRoleCrud);
    }

    #[Test]
    public function theSqlWarningNamesTheCrossSpaceRisk(): void
    {
        $permissions = $this->permissions();

        self::assertStringContainsString('autres Spaces', $permissions['plg_dataviz__SQL']->uiDescription);
    }

    /** @return array<string, PermDef> */
    private function permissions(): array
    {
        $indexed = [];
        foreach ((new Permissions($this->createApplication()))->getPermissions() as $permission) {
            $indexed[$permission->name] = $permission;
        }

        return $indexed;
    }
}
