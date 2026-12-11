<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\Controllers\PageController;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Models\Menu;
use YTassy\Tycms\CoreExts\Core\Models\MenuItem;
use YTassy\Tycms\CoreExts\Core\Models\Space;
use YTassy\Tycms\CoreExts\Core\Plugin;
use YTassy\Tycms\Exceptions\AccessDeniedException;
use YTassy\Tycms\Routing\Route;
use YTassy\Tycms\Tests\Support\PageFixtures;

final class MenuRouteAccessTest extends TestCase
{
    /** @param list<int> $heldRoleIds */
    private function fixture(array $heldRoleIds, ?int $itemRoleId = null,
        ?int $parentRoleId = null, bool $withRouteData = true): array
    {
        $acl = $this->createStub(AclHelper::class);
        $acl->method('hasGlobalRole')->willReturnCallback(
            static fn (int $roleId, int|Space|null $space = null): bool =>
                $space === 7 && in_array($roleId, $heldRoleIds, true),
        );

        $app = PageFixtures::application([AclHelper::class => $acl]);

        $menu = $this->menu($app);
        [$parent, $item] = $this->items($app, $parentRoleId, $itemRoleId);
        $menu->items = [$parent, $item];

        $route = new Route(
            name: 'core_menu_2_get',
            controller: new PageController($app),
            controllerMethod: 'page',
            isApi: false,
            params: [],
            attributes: [],
            inputs: [],
            noTransaction: false,
            root: false,
            testOnly: false,
            userLogged: false,
            errors: [],
            routeData: $withRouteData ? ['menu' => $menu, 'menu_item' => $item] : null,
        );

        return [new Plugin($app), $route];
    }

    private function menu(Application $app): Menu
    {
        $menu = new Menu($app);
        $menu->id = 10;
        $menu->space_id = 7;

        return $menu;
    }

    /** @return array{MenuItem, MenuItem} */
    private function items(Application $app, ?int $parentRoleId, ?int $itemRoleId): array
    {
        $parent = new MenuItem($app);
        $parent->id = 1;
        $parent->menu_id = 10;
        $parent->parent_id = null;
        $parent->status = 1;
        $parent->access_role_id = $parentRoleId;
        $parent->extension = 'plg_core';
        $parent->type = 'page';

        $item = new MenuItem($app);
        $item->id = 2;
        $item->menu_id = 10;
        $item->parent_id = 1;
        $item->status = 1;
        $item->access_role_id = $itemRoleId;
        $item->extension = 'plg_core';
        $item->type = 'page';

        return [$parent, $item];
    }

    private function assertRouteAllowed(array $fixture): void
    {
        [$plugin, $route] = $fixture;
        $plugin->onBeforeExecuteController($route, $route->controller, 'page', []);
        self::assertTrue(true);
    }

    public function testRouteWithoutMenuRoleStaysOpen(): void
    {
        $this->assertRouteAllowed($this->fixture([]));
    }

    public function testRestrictedItemIsDeniedWithoutItsRole(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->assertRouteAllowed($this->fixture([], itemRoleId: 9));
    }

    public function testRestrictedItemIsServedWithItsRole(): void
    {
        $this->assertRouteAllowed($this->fixture([9], itemRoleId: 9));
    }

    public function testRestrictedParentAlsoClosesChildRoute(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->assertRouteAllowed($this->fixture([], parentRoleId: 9));
    }

    public function testTechnicalRouteWithoutMenuDataKeepsItsOwnAcl(): void
    {
        $this->assertRouteAllowed($this->fixture([], itemRoleId: 9, withRouteData: false));
    }
}
