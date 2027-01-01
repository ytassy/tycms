<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Support;

/**
 * Projection des définitions de composants pour le langage de scénarios.
 *
 * Les métadonnées d'édition (formulaires Vue, canevas, champs d'interface) ne
 * sont pas utiles pour composer un document. Seuls le contrat de données et
 * les options de structure sont projetés.
 */
final class PageComponentDefinitionPayload
{
    /**
     * @param array<string, mixed> $component
     * @return array{id: string, label: string, category: string}
     */
    public static function summary(array $component): array
    {
        return [
            'id' => (string) ($component['id'] ?? ''),
            'label' => (string) ($component['label'] ?? ''),
            'category' => (string) ($component['category'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $component
     * @return array<string, mixed>
     */
    public static function detail(array $component): array
    {
        return [
            'id' => (string) ($component['id'] ?? ''),
            'label' => (string) ($component['label'] ?? ''),
            'category' => (string) ($component['category'] ?? ''),
            'propsSchema' => self::plainValue($component['propsSchema'] ?? null),
            'defaults' => self::plainValue($component['defaults'] ?? []),
            'zones' => self::plainValue($component['zones'] ?? []),
            'nodeReferenceFields' => self::plainValue($component['nodeReferenceFields'] ?? []),
            'exclusiveReferenceFields' => self::plainValue($component['exclusiveReferenceFields'] ?? []),
        ];
    }

    /**
     * Réduit une valeur à ce que le langage sait transporter.
     *
     * Une map vide de composant est souvent un `stdClass` : elle doit rester
     * une map vide et ne pas devenir une liste.
     */
    private static function plainValue(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $value = get_object_vars($value);
        } elseif (is_object($value)) {
            $value = get_object_vars($value);
        }

        if (!is_array($value)) {
            return $value;
        }

        $plain = [];

        foreach ($value as $key => $item) {
            $plain[$key] = self::plainValue($item);
        }

        return $plain;
    }
}
