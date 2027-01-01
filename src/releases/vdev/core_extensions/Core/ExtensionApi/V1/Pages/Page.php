<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Pages;

/** Projection publique d’une page. */
final readonly class Page
{
    public function __construct(
        public int $id,
        public int $space_id,
        public int $status,
        public string $name,
        public string $description,
    ) {
    }
}
