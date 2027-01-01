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

    /** @return array<string, string> Dictionnaire RIA du Space pour la langue donnée. */
    public function dictionaryForSpace(int $spaceId, string $locale): array;

    public function publicPath(string $path): ?string;

    /** Traduit une clé dans la langue publique du Space courant. */
    public function translate(?string $code = null): string;

    /** Projette une valeur localisée dans la langue demandée. */
    public function projectText(mixed $value, string $locale, int $spaceId): string;
}
