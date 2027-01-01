<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Helper\Menu\MenuHelper;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Menus\Menu;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Menus\MenuItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Menus;

final class MenusService extends BaseApplicationItem implements Menus
{
    public function getMenusAnItemsOfSpace(?int $spaceId = null): array
    {
        $menus = [];

        foreach ($this->helper()->getMenusAnItemsOfSpace($spaceId) as $menuId => $menu) {
            $menus[(int) $menuId] = $this->toMenu($menu);
        }

        return $menus;
    }

    public function getMenuItemAndMenu(int $menuItemId): array
    {
        [$menu, $item] = $this->helper()->getMenuItemAndMenu($menuItemId);

        return [
            $menu === null ? null : $this->toMenu($menu),
            $item === null ? null : $this->toMenuItem($item),
        ];
    }

    public function getCurrentMenu(): array
    {
        [$menu, $item] = $this->helper()->getCurrentMenu() ?? [null, null];

        return [
            $menu === null ? null : $this->toMenu($menu),
            $item === null ? null : $this->toMenuItem($item),
        ];
    }

    public function getHtml(int $menuId, string $displayType, bool $applyAcl = true): string
    {
        return $this->helper()->getHtml($menuId, $displayType, $applyAcl);
    }

    public function getPublicUrlFromMenuItem(int $menuItemId, int $spaceId, string $locale): ?string
    {
        return $this->helper()->getPublicUrlFromMenuItem($menuItemId, $spaceId, $locale);
    }

    public function getUrlFromMenuItem(int $menuItemId, string $method = 'GET'): ?string
    {
        return $this->helper()->getUrlFromMenuItem($menuItemId, $method);
    }

    public function getRouteNameFromMenuItem(int $menuItemId, string $method = 'GET'): ?string
    {
        return $this->helper()->getRouteNameFromMenuItem($menuItemId, $method);
    }

    private function helper(): MenuHelper
    {
        return $this->getSharedExtensionsClass(MenuHelper::class);
    }

    private function toMenu(object $menu): Menu
    {
        $data = get_object_vars($menu);
        $items = [];

        foreach ($data['items'] ?? [] as $itemId => $item) {
            if (is_object($item)) {
                $items[(int) $itemId] = $this->toMenuItem($item);
            }
        }

        return new Menu(
            (int) ($data['id'] ?? 0),
            (int) ($data['space_id'] ?? 0),
            (string) ($data['name'] ?? ''),
            (string) ($data['description'] ?? ''),
            (string) ($data['alias'] ?? ''),
            $items,
        );
    }

    private function toMenuItem(object $item): MenuItem
    {
        $data = get_object_vars($item);

        return new MenuItem(
            (int) ($data['id'] ?? 0),
            (int) ($data['menu_id'] ?? 0),
            isset($data['parent_id']) ? (int) $data['parent_id'] : null,
            (int) ($data['ordering'] ?? 0),
            (int) ($data['status'] ?? 0),
            (string) ($data['extension'] ?? ''),
            (string) ($data['type'] ?? ''),
            (string) ($data['title'] ?? ''),
            (string) ($data['alias'] ?? ''),
            (string) ($data['browser_title'] ?? ''),
            (string) ($data['meta_description'] ?? ''),
            (string) ($data['meta_robots'] ?? ''),
            (string) ($data['page_title'] ?? ''),
        );
    }
}
