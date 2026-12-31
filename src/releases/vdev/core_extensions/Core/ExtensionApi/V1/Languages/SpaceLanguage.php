<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Languages;

/** Langue configurée pour un Space. */
final readonly class SpaceLanguage
{
    public function __construct(
        public int $id,
        public int $space_id,
        public string $locale,
        public bool $is_default,
        public bool $enabled,
        public int $sort_order,
    ) {
    }
}
