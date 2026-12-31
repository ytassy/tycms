<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Helper\Admin\ExtensionsHelper;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\ExtensionConfig;

final class ExtensionConfigService extends BaseApplicationItem implements ExtensionConfig
{
    public function getParams(string $extension, int $spaceId): array
    {
        $config = $this->helper()->getExtensionsConfForSpaces([$spaceId])[$extension][$spaceId] ?? null;
        if ($config === null) {
            return [];
        }

        $data = get_object_vars($config);
        $params = $data['params'] ?? [];
        if (is_object($params)) {
            $params = (array) $params;
        }

        return is_array($params) ? $params : [];
    }

    private function helper(): ExtensionsHelper
    {
        return $this->getSharedExtensionsClass(ExtensionsHelper::class);
    }
}
