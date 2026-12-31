<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Languages\SpaceLanguage;

/** Langues publiques et langues configurées d’un Space. */
interface Languages
{
    public function locale(): ?string;

    /** @return list<SpaceLanguage> */
    public function listForSpace(int $spaceId): array;

    /** @return list<SpaceLanguage> */
    public function listActiveForSpace(int $spaceId): array;

    public function getDefaultForSpace(int $spaceId): SpaceLanguage;

    public function getDefaultLocale(int $spaceId): string;
}
