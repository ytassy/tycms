<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Spaces;

/** Projection publique d’un Space. */
final readonly class Space
{
    public function __construct(
        public int $id,
        public string $title,
        public ?int $parent_id = null,
        public ?string $template = null,
        public ?string $timezone = null,
        public ?string $page_browser_title = null,
        public ?string $page_browser_description = null,
        public ?string $page_meta_robots = null,
    ) {
    }
}
