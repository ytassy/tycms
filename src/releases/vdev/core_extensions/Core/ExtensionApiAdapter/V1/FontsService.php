<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Fonts;
use YTassy\Tycms\CoreExts\Core\Helper\Fonts\FontHelper;

final class FontsService extends BaseApplicationItem implements Fonts
{
    public function css(array $ids): string
    {
        return $this->getSharedExtensionsClass(FontHelper::class)->css($ids);
    }

    public function stack(mixed $id, string $fallback = 'arial'): string
    {
        return $this->getSharedExtensionsClass(FontHelper::class)->stack($id, $fallback);
    }

    public function normalizeId(string $id): string
    {
        return $this->getSharedExtensionsClass(FontHelper::class)->normalizeId($id);
    }
}
