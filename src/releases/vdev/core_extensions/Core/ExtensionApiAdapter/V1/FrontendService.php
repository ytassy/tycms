<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Frontend;
use YTassy\Tycms\CoreExts\Core\Helper\Frontend\FrontendAssets;
use YTassy\Tycms\CoreExts\Core\JobQueue\JobTrafficTrigger;

final class FrontendService extends BaseApplicationItem implements Frontend
{
    public function cspNonce(): ?string
    {
        return $this->getSharedExtensionsClass(FrontendAssets::class)->cspNonce();
    }

    public function developmentOrigins(): array
    {
        return $this->getSharedExtensionsClass(FrontendAssets::class)->developmentOrigins();
    }

    public function renderTags(): string
    {
        return $this->getSharedExtensionsClass(FrontendAssets::class)->renderTags();
    }

    public function jobTrafficTag(): string
    {
        return $this->getSharedExtensionsClass(JobTrafficTrigger::class)->tag();
    }
}
