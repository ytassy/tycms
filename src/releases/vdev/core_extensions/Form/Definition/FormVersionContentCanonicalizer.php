<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Definition;

/**
 * Forme canonique du contenu d'une version.
 *
 * Le hash sert à comparer deux contenus et à vérifier l'immutabilité d'une
 * version publiée ; il ne remplace ni une ACL ni une validation. Les clés des
 * objets sont triées récursivement, l'ordre des listes est conservé et les
 * nombres doivent déjà être normalisés par le validateur.
 */
final class FormVersionContentCanonicalizer
{
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /**
     * Trie les clés des objets sans réordonner les listes.
     *
     * @param array<mixed> $value
     * @return array<mixed>
     */
    public static function normalize(array $value): array
    {
        if (array_is_list($value)) {
            return array_map(
                static fn (mixed $item): mixed => is_array($item) ? self::normalize($item) : $item,
                $value,
            );
        }

        ksort($value, SORT_STRING);

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::normalize($item);
            }
        }

        return $value;
    }

    /** @param array<mixed> $content */
    public static function encode(array $content): string
    {
        return json_encode(self::normalize($content), self::JSON_FLAGS);
    }

    /** @param array<mixed> $content */
    public static function hash(array $content): string
    {
        return hash('sha256', self::encode($content));
    }
}
