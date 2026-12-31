<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Helper\Language\PublicLocaleHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceLanguageHelper;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Languages\SpaceLanguage;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Languages;

final class LanguagesService extends BaseApplicationItem implements Languages
{
    public function locale(): ?string
    {
        return $this->getSharedExtensionsClass(PublicLocaleHelper::class)->locale();
    }

    public function listForSpace(int $spaceId): array
    {
        return $this->toList($this->helper()->listForSpace($spaceId));
    }

    public function listActiveForSpace(int $spaceId): array
    {
        return $this->toList($this->helper()->listActiveForSpace($spaceId));
    }

    public function getDefaultForSpace(int $spaceId): SpaceLanguage
    {
        return $this->toSpaceLanguage($this->helper()->getDefaultForSpace($spaceId));
    }

    public function getDefaultLocale(int $spaceId): string
    {
        return $this->helper()->getDefaultLocale($spaceId);
    }

    private function helper(): SpaceLanguageHelper
    {
        return $this->getSharedExtensionsClass(SpaceLanguageHelper::class);
    }

    /**
     * @param array<int, object> $languages
     * @return list<SpaceLanguage>
     */
    private function toList(array $languages): array
    {
        $result = [];

        foreach ($languages as $language) {
            $result[] = $this->toSpaceLanguage($language);
        }

        return $result;
    }

    private function toSpaceLanguage(object $language): SpaceLanguage
    {
        $data = get_object_vars($language);

        return new SpaceLanguage(
            (int) ($data['id'] ?? 0),
            (int) ($data['space_id'] ?? 0),
            (string) ($data['locale'] ?? ''),
            (bool) ($data['is_default'] ?? false),
            (bool) ($data['enabled'] ?? false),
            (int) ($data['sort_order'] ?? 0),
        );
    }
}
