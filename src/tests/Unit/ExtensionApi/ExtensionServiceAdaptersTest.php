<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\ExtensionApi;

use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1\MenusService;
use YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1\SpacesService;
use YTassy\Tycms\CoreExts\Core\Helper\Menu\MenuHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceHelper;
use YTassy\Tycms\CoreExts\Core\Models\Menu as MenuModel;
use YTassy\Tycms\CoreExts\Core\Models\MenuItem as MenuItemModel;
use YTassy\Tycms\CoreExts\Core\Models\Space as SpaceModel;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class ExtensionServiceAdaptersTest extends FrameworkTestCase
{
    #[Test]
    public function spacesServiceReturnsVersionedSpaceValues(): void
    {
        $app = $this->createApplication();
        $space = new SpaceModel($app);
        $space->id = 2;
        $space->title = 'Site principal';
        $space->parent_id = 1;
        $space->template = 'main';

        $helper = $this->createMock(SpaceHelper::class);
        $helper->expects(self::once())->method('getSpace')->with(2)->willReturn($space);
        $this->injectService($app, SpaceHelper::class, $helper);

        $spaceValue = (new SpacesService($app))->getSpace(2);

        self::assertNotNull($spaceValue);
        self::assertSame(2, $spaceValue->id);
        self::assertSame('Site principal', $spaceValue->title);
        self::assertSame(1, $spaceValue->parent_id);
        self::assertSame('main', $spaceValue->template);
    }

    #[Test]
    public function menusServiceReturnsVersionedMenuValues(): void
    {
        $app = $this->createApplication();
        $menu = new MenuModel($app);
        $menu->id = 10;
        $menu->space_id = 2;
        $menu->name = 'Menu principal';
        $menu->description = 'Navigation du site';
        $menu->alias = 'main';

        $item = new MenuItemModel($app);
        $item->id = 20;
        $item->menu_id = 10;
        $item->parent_id = null;
        $item->ordering = 1;
        $item->status = 1;
        $item->extension = 'plg_core';
        $item->type = 'page';
        $item->title = 'Accueil';
        $item->alias = 'accueil';
        $menu->items = [20 => $item];

        $helper = $this->createMock(MenuHelper::class);
        $helper->expects(self::once())
            ->method('getMenuItemAndMenu')
            ->with(20)
            ->willReturn([$menu, $item]);
        $this->injectService($app, MenuHelper::class, $helper);

        [$menuValue, $itemValue] = (new MenusService($app))->getMenuItemAndMenu(20);

        self::assertNotNull($menuValue);
        self::assertNotNull($itemValue);
        self::assertSame(10, $menuValue->id);
        self::assertSame('Menu principal', $menuValue->name);
        self::assertSame(20, $itemValue->id);
        self::assertSame('Accueil', $itemValue->title);
        self::assertSame(1, $menuValue->items[20]->status);
    }

    /**
     * @param class-string $contract
     */
    private function injectService(Application $app, string $contract, object $service): void
    {
        $property = new ReflectionProperty(Application::class, 'sharedExtensionsClasses');
        $services = $property->getValue($app);
        $services[$contract] = $service;
        $property->setValue($app, $services);
    }
}
