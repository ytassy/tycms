<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderResult;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Pages\Page as PageDto;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Pages;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageLocalizedText;

final class PagesService extends BaseApplicationItem implements Pages
{
    public function normalizeText(mixed $value, int $maxLength, bool $html = false): string|object
    {
        return PageLocalizedText::normalize($value, $maxLength, $html);
    }

    public function getPage(int $pageId): ?PageDto
    {
        $page = $this->getSharedExtensionsClass(PageHelper::class)->getPage($pageId);
        if ($page === null) {
            return null;
        }

        $data = get_object_vars($page);

        return new PageDto(
            (int) ($data['id'] ?? 0),
            (int) ($data['space_id'] ?? 0),
            (int) ($data['status'] ?? 0),
            (string) ($data['name'] ?? ''),
            (string) ($data['description'] ?? ''),
        );
    }

    public function renderPage(int $pageId): PageRenderResult
    {
        return $this->getSharedExtensionsClass(PageHelper::class)->renderPage($pageId);
    }
}
