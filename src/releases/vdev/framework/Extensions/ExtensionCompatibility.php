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
    public static function apiVersionSupported(array $metadata): bool
    {
        $apiVersion = $metadata['api_version'] ?? null;

        return is_int($apiVersion) && in_array($apiVersion, self::SUPPORTED_API_VERSIONS, true);
    }

    /** @param array<string, mixed> $metadata */
    public static function unavailabilityReason(
        array $metadata,
        string $appVersion,
        string $phpVersion,
    ): ?string {
        if (!self::apiVersionSupported($metadata)) {
            $apiVersion = $metadata['api_version'] ?? null;
            $target = is_int($apiVersion) ? 'V' . $apiVersion : 'inconnue';
            $supported = implode(', ', array_map(
                static fn (int $version): string => 'V' . $version,
                self::SUPPORTED_API_VERSIONS,
            ));

            return 'Cette extension cible l’API ' . $target . ' ; ce Core sert l’API ' . $supported . '.';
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
