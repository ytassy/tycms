<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Language;

/** Versions du langage de scénarios fournies par le moteur. */
final class LanguageVersion
{
    public const V1 = 1;
    public const V2 = 2;
    public const CURRENT = self::V2;

    /** @return list<int> */
    public static function supported(): array
    {
        return [self::V1, self::V2];
    }

    public static function isSupported(int $version): bool
    {
        return in_array($version, self::supported(), true);
    }

    /** La version courante est la seule qui ne soit pas dépréciée. */
    public static function isDeprecated(int $version): bool
    {
        return self::isSupported($version) && $version !== self::CURRENT;
    }

    /**
     * @return list<array{value: int, label: string, deprecated: bool}>
     */
    public static function options(): array
    {
        $options = [];

        foreach (array_reverse(self::supported()) as $version) {
            $options[] = [
                'value' => $version,
                'label' => 'V' . $version,
                'deprecated' => self::isDeprecated($version),
            ];
        }

        return $options;
    }

    private function __construct()
    {
    }
}
