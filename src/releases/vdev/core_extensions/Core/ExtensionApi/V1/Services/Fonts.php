<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

/** Polices installées et piles CSS. */
interface Fonts
{
    /** @param array<mixed> $ids */
    public function css(array $ids): string;

    public function stack(mixed $id, string $fallback = 'arial'): string;

    public function normalizeId(string $id): string;
}
