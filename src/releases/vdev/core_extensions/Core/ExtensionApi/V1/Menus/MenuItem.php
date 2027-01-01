<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Menus;

/** Projection publique d’une entrée de menu. */
final readonly class MenuItem
{
    public function __construct(
        public int $id,
        public int $menu_id,
        public ?int $parent_id,
        public int $ordering,
        public int $status,
        public string $extension,
        public string $type,
        public string $title,
        public string $alias,
        public string $browser_title = '',
        public string $meta_description = '',
        public string $meta_robots = '',
        public string $page_title = '',
    ) {
    }
}
