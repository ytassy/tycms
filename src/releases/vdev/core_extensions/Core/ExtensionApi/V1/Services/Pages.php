<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderResult;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Pages\Page;

/** Services de contenu et de rendu des pages. */
interface Pages
{
    public function normalizeText(mixed $value, int $maxLength, bool $html = false): string|object;

    public function getPage(int $pageId): ?Page;

    public function renderPage(int $pageId): PageRenderResult;
}
