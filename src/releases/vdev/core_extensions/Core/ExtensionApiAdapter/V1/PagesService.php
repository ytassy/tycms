<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Pages;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageLocalizedText;

final class PagesService extends BaseApplicationItem implements Pages
{
    public function normalizeText(mixed $value, int $maxLength, bool $html = false): string|object
    {
        return PageLocalizedText::normalize($value, $maxLength, $html);
    }
}
