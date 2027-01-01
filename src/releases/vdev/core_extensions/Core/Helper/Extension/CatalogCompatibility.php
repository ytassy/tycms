<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Extension;

use YTassy\Tycms\Extensions\ExtensionCompatibility;

/** Règles pures de compatibilité d'un paquet avec l’API, le CMS et PHP. */
final class CatalogCompatibility
{
    /** @param array<string, mixed> $metadata */
    public static function compatible(array $metadata, string $appVersion, string $phpVersion): ?bool
    {
        return ExtensionCompatibility::compatible($metadata, $appVersion, $phpVersion);
    }

    public static function sourceAllows(mixed $sourceVersions, string $localVersion): bool
    {
        if ($sourceVersions === '*') {
            return true;
        }

        return is_array($sourceVersions) && in_array($localVersion, $sourceVersions, true);
    }
}
