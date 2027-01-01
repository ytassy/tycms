<?php

declare(strict_types=1);

namespace YTassy\Tycms\Extensions;

/** Règles pures de compatibilité d’une extension avec le Core installé. */
final class ExtensionCompatibility
{
    /** Générations d’API servies par cette release du Core. */
    public const SUPPORTED_API_VERSIONS = [1];

    /**
     * Compatibilité pour les catalogues : null en release DEV, faute de version
     * CMS comparable. La génération d’API reste connue et contrôlée.
     *
     * @param array<string, mixed> $metadata
     */
    public static function compatible(array $metadata, string $appVersion, string $phpVersion): ?bool
    {
        if (!self::apiVersionSupported($metadata)) {
            return false;
        }

        return self::boundsCompatible($metadata, $appVersion, $phpVersion);
    }

    /** @param array<string, mixed> $metadata */
    public static function boundsCompatible(array $metadata, string $appVersion, string $phpVersion): ?bool
    {
        if ($appVersion === 'dev') {
            return null;
        }

        foreach ([
            ['cms_min', 'cms_max_exclusive', $appVersion],
            ['php_min', 'php_max_exclusive', $phpVersion],
        ] as [$minimum, $maximum, $current]) {
            $min = $metadata[$minimum] ?? null;
            $max = $metadata[$maximum] ?? null;
            if (!is_string($min) || !is_string($max)
                || version_compare($current, $min, '<') || version_compare($current, $max, '>=')) {
                return false;
            }
        }

        return true;
    }

    /** @param array<string, mixed> $metadata */
    /** @param list<int>|null $supportedApiVersions */
    public static function apiVersionSupported(array $metadata, ?array $supportedApiVersions = null): bool
    {
        $apiVersion = $metadata['api_version'] ?? null;
        $supported = $supportedApiVersions ?? self::SUPPORTED_API_VERSIONS;

        return is_int($apiVersion) && in_array($apiVersion, $supported, true);
    }

    /**
     * @param array<string, mixed> $metadata
     * @param list<int>|null $supportedApiVersions
     */
    public static function unavailabilityReason(
        array $metadata,
        string $appVersion,
        string $phpVersion,
        ?array $supportedApiVersions = null,
    ): ?string {
        $supported = $supportedApiVersions ?? self::SUPPORTED_API_VERSIONS;
        if (!self::apiVersionSupported($metadata, $supported)) {
            $apiVersion = $metadata['api_version'] ?? null;
            $target = is_int($apiVersion) ? 'V' . $apiVersion : 'inconnue';
            $supportedLabel = implode(', ', array_map(
                static fn (int $version): string => 'V' . $version,
                $supported,
            ));

            return 'Cette extension cible l’API ' . $target
                . ' ; les générations d’API servies par le Core sont ' . $supportedLabel . '.';
        }

        return self::boundsUnavailabilityReason($metadata, $appVersion, $phpVersion);
    }

    /**
     * Motif lié uniquement aux bornes CMS/PHP. Utilisé par le préflight d’une
     * mise à jour système, dont le manifeste ne déclare pas encore l’API cible.
     *
     * @param array<string, mixed> $metadata
     */
    public static function boundsUnavailabilityReason(
        array $metadata,
        string $appVersion,
        string $phpVersion,
    ): ?string {
        if ($appVersion === 'dev') {
            return null;
        }

        foreach ([
            ['cms_min', 'cms_max_exclusive', $appVersion, 'TyCMS'],
            ['php_min', 'php_max_exclusive', $phpVersion, 'PHP'],
        ] as [$minimum, $maximum, $current, $label]) {
            $min = $metadata[$minimum] ?? null;
            $max = $metadata[$maximum] ?? null;
            if (!is_string($min) || !is_string($max)
                || version_compare($current, $min, '<')
                || version_compare($current, $max, '>=')) {
                return 'Cette extension exige ' . $label . ' >= ' . ($min ?? '?')
                    . ' et < ' . ($max ?? '?') . ' ; version courante : ' . $current . '.';
            }
        }

        return null;
    }
}
