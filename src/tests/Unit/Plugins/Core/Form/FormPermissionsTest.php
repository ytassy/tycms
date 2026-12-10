<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Form\Permissions;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class FormPermissionsTest extends FrameworkTestCase
{
    #[Test]
    public function permissionsAreDeclaredWithTheExtensionPrefix(): void
    {
        $permissions = (new Permissions($this->createApplication()))->getPermissions();
        $names = array_map(static fn ($permission): string => $permission->name, $permissions);

        self::assertCount(6, $permissions);
        self::assertContains('plg_form__VIEW', $names);
        self::assertContains('plg_form__EDIT', $names);
        self::assertContains('plg_form__PUBLISH', $names);
        self::assertContains('plg_form__RESPONSE_READ', $names);
        self::assertContains('plg_form__RESPONSE_EDIT', $names);
        self::assertContains('plg_form__RESPONSE_DELETE', $names);
    }

    #[Test]
    public function definitionAndResponseRightsKeepTheirPrerequisites(): void
    {
        $permissions = [];

        foreach ((new Permissions($this->createApplication()))->getPermissions() as $permission) {
            $permissions[$permission->name] = $permission;
        }

        // Modifier exige de voir ; publier exige de modifier ; les droits de
        // réponse se rattachent à la lecture des réponses, pas à l'édition.
        self::assertSame(['plg_form__VIEW'], $permissions['plg_form__EDIT']->requiresPermissions);
        self::assertSame(['plg_form__EDIT'], $permissions['plg_form__PUBLISH']->requiresPermissions);
        self::assertSame([], $permissions['plg_form__VIEW']->requiresPermissions);
        self::assertSame([], $permissions['plg_form__RESPONSE_READ']->requiresPermissions);
        self::assertSame(['plg_form__RESPONSE_READ'], $permissions['plg_form__RESPONSE_EDIT']->requiresPermissions);
        self::assertSame(['plg_form__RESPONSE_READ'], $permissions['plg_form__RESPONSE_DELETE']->requiresPermissions);

        foreach ($permissions as $permission) {
            self::assertTrue($permission->manageableByRoleCrud, $permission->name);
        }
    }
}
