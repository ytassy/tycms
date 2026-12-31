<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Menus;

/** Projection publique d’un menu. */
final readonly class Menu
{
    /** @param array<int, MenuItem> $items */
    public function __construct(
        public int $id,
        public int $space_id,
        public string $name,
        public string $description,
        public string $alias,
        public array $items,
    ) {
    }
}
