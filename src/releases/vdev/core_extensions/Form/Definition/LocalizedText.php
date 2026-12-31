<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Definition;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Texte éditorial localisé, conforme au contrat du CMS.
 *
 * Une valeur est soit une chaîne brute — y compris une clé `LG_...` — soit un
 * objet de variantes par locale. La résolution ne choisit jamais une langue de
 * repli : une variante absente produit une chaîne vide, comme le reste du CMS.
 *
 * @internal Utilitaire interne, pas un contrat extensible.
 */
final class LocalizedText
{
    /** Locale simple ou régionale, par exemple `fr` ou `pt-BR`. */
    private const LOCALE_PATTERN = '/\A[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})?\z/';

    /** Nombre maximal de variantes acceptées pour un même texte. */
    public const MAX_VARIANTS = 32;

    public static function isLocalized(mixed $value): bool
    {
        if (is_string($value)) {
            return true;
        }

        if (!is_array($value) || $value === [] || array_is_list($value)) {
            return false;
        }

        if (count($value) > self::MAX_VARIANTS) {
            return false;
        }

        foreach ($value as $locale => $variant) {
            if (!is_string($locale) || preg_match(self::LOCALE_PATTERN, $locale) !== 1 || !is_string($variant)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Vérifie la forme d'un texte localisé sans le résoudre.
     *
     * @throws FormQuestionTypeException
     */
    public static function assertLocalized(
        mixed $value,
        string $path,
        int $maxLength = 10_000,
    ): void {
        if (!self::isLocalized($value)) {
            throw new FormQuestionTypeException('localized_invalid', $path);
        }

        foreach (self::variants($value) as $variant) {
            if (mb_strlen($variant) > $maxLength) {
                throw new FormQuestionTypeException('localized_too_long', $path);
            }
        }
    }

    /**
     * Variante pour la locale demandée, ou chaîne vide.
     *
     * Une chaîne brute est renvoyée telle quelle, y compris une clé `LG_...`
     * que le projeteur résout ensuite avec le helper de langue du Space.
     */
    public static function resolve(mixed $value, string $locale): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_array($value) && is_string($value[$locale] ?? null)) {
            return $value[$locale];
        }

        return '';
    }

    /** Le texte résolu est-il vide une fois les espaces de bord retirés ? */
    public static function isBlank(mixed $value, string $locale): bool
    {
        return trim(self::resolve($value, $locale)) === '';
    }

    /** @return list<string> */
    private static function variants(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [$value];
    }
}
