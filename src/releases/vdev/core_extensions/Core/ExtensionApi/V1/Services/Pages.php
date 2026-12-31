<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

/** Services de contenu et de rendu des pages. */
interface Pages
{
    public function normalizeText(mixed $value, int $maxLength, bool $html = false): string|object;
}
