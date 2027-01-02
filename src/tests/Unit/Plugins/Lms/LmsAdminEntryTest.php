<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Lms;

use YTassy\Tycms\Plugins\Lms\Controllers\LmsAdminApiController;
use YTassy\Tycms\Plugins\Lms\Controllers\LmsLessonApiController;
use YTassy\Tycms\Plugins\Lms\Controllers\LmsOrdersApiController;
use YTassy\Tycms\Plugins\Lms\Controllers\LmsPublicController;
use YTassy\Tycms\Plugins\Lms\Permissions;
use YTassy\Tycms\Plugins\Lms\Plugin;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class LmsAdminEntryTest extends FrameworkTestCase
{
    public function testThePluginDeclaresItsPermissionsAndMigration(): void
    {
        $plugin = new Plugin($this->createApplication());

        self::assertSame(['1.0.0', '1.0.1', '1.0.2', '1.0.3', '1.0.4', '1.0.5', '1.0.6'], $plugin->getMigrations());
        self::assertInstanceOf(Permissions::class, $plugin->coreOnRegisterAclPermissions());
        self::assertSame('plg_lms__VIEW', Permissions::VIEW);
        self::assertSame('plg_lms__EDIT', Permissions::EDIT);
        self::assertSame('plg_lms__ORDERS', Permissions::ORDERS);
        self::assertSame('plg_lms__ACCEPTANCES', Permissions::ACCEPTANCES);
        self::assertSame('plg_lms__ADMIN', Permissions::ADMIN);
    }

    public function testTheControllersAreDeclaredWithoutPublicMenuType(): void
    {
        $plugin = new Plugin($this->createApplication());

        $controllers = $plugin->getControllers();
        self::assertCount(4, $controllers);
        self::assertInstanceOf(LmsAdminApiController::class, $controllers[0]);
        self::assertInstanceOf(LmsPublicController::class, $controllers[1]);
        self::assertInstanceOf(LmsLessonApiController::class, $controllers[2]);
        self::assertInstanceOf(LmsOrdersApiController::class, $controllers[3]);

        self::assertSame([], $plugin->coreOnRegisterMenuTypes());
    }

    public function testTheConfigurationViewRemainsAvailable(): void
    {
        $plugin = new Plugin($this->createApplication());

        self::assertSame('lms/config', $plugin->getConfigViewComponentName());
        self::assertSame([], $plugin->coreLanguageCatalogFiles());
    }
}
