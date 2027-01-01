<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Menus\Menu;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Menus\MenuItem;

/** Lecture des menus et des entrées de menu d’un Space. */
interface Menus
{
    /** @return array<int, Menu> */
    public function getMenusAnItemsOfSpace(?int $spaceId = null): array;

    /** @return array{0: ?Menu, 1: ?MenuItem} */
    public function getMenuItemAndMenu(int $menuItemId): array;

    /** @return array{0: ?Menu, 1: ?MenuItem} */
    public function getCurrentMenu(): array;

    public function getHtml(int $menuId, string $displayType, bool $applyAcl = true): string;

    public function getPublicUrlFromMenuItem(int $menuItemId, int $spaceId, string $locale): ?string;

    public function getUrlFromMenuItem(int $menuItemId, string $method = 'GET'): ?string;

    public function getRouteNameFromMenuItem(int $menuItemId, string $method = 'GET'): ?string;
}
