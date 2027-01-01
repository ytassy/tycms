<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Support\Automation;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\DateValue;

/**
 * Validateur de test pour les schémas de retour d'action.
 *
 * Le format est volontairement petit : map (fields/values), list (items), types
 * simples et unions. Le validateur sert uniquement la suite de tests ; il ne
 * fait jamais partie du serveur MCP.
 */
final class ReturnSchemaValidator
{
    private const TYPES = [
        'int', 'float', 'string', 'bool', 'null', 'date', 'mixed', 'map', 'list',
    ];

    /** @param array<string, mixed> $schema */
    public static function assertValidSchema(array $schema, string $path = '$'): void
    {
        if (!isset($schema['type']) || !is_string($schema['type'])) {
            self::fail($path, 'type manquant ou invalide');
        }

        $types = explode('|', $schema['type']);

        foreach ($types as $type) {
            if (!in_array($type, self::TYPES, true)) {
                self::fail($path, 'type inconnu « ' . $type . ' »');
            }
        }

        $hasMap = in_array('map', $types, true);
        $hasList = in_array('list', $types, true);

        $allowed = ['type'];
        if ($hasMap) {
            $allowed[] = 'fields';
            $allowed[] = 'values';
        }
        if ($hasList) {
            $allowed[] = 'items';
        }

        foreach (array_keys($schema) as $key) {
            if (!in_array($key, $allowed, true)) {
                self::fail($path, 'clé de schéma inconnue « ' . $key . ' »');
            }
        }

        if ($hasList && !array_key_exists('items', $schema)) {
            self::fail($path, 'une liste doit décrire ses éléments');
        }

        if (array_key_exists('fields', $schema)) {
            if (!is_array($schema['fields']) || $schema['fields'] === []) {
                self::fail($path, 'fields doit être une map non vide');
            }

            foreach ($schema['fields'] as $name => $field) {
                if (!is_string($name) || !is_array($field)) {
                    self::fail($path, 'champ de map invalide');
                }

                self::assertValidSchema($field, $path . '.' . $name);
            }
        }

        if (array_key_exists('values', $schema)) {
            if (!is_array($schema['values'])) {
                self::fail($path, 'values doit être un schéma');
            }

            self::assertValidSchema($schema['values'], $path . '.*');
        }

        if (array_key_exists('items', $schema)) {
            if (!is_array($schema['items'])) {
                self::fail($path, 'items doit être un schéma');
            }

            self::assertValidSchema($schema['items'], $path . '[]');
        }
    }

    /** @param array<string, mixed> $schema */
    public static function assertMatches(array $schema, mixed $value, string $path = '$'): void
    {
        $types = explode('|', (string) ($schema['type'] ?? 'mixed'));

        if (in_array('mixed', $types, true)) {
            return;
        }

        if ($value === null) {
            if (in_array('null', $types, true)) {
                return;
            }

            self::fail($path, 'null inattendu');
        }

        if (is_array($value)) {
            if (in_array('list', $types, true) && (array_is_list($value) || !in_array('map', $types, true))) {
                self::assertList($schema, $value, $path);
                return;
            }

            if (in_array('map', $types, true)) {
                self::assertMap($schema, $value, $path);
                return;
            }

            self::fail($path, 'liste ou map inattendue');
        }

        if ($value instanceof DateValue) {
            if (in_array('date', $types, true)) {
                return;
            }

            self::fail($path, 'date inattendue');
        }

        $matched = match (true) {
            is_bool($value) => in_array('bool', $types, true),
            is_int($value) => in_array('int', $types, true) || in_array('float', $types, true),
            is_float($value) => in_array('float', $types, true),
            is_string($value) => in_array('string', $types, true),
            default => false,
        };

        if (!$matched) {
            self::fail(
                $path,
                'valeur ' . get_debug_type($value) . ' incompatible avec ' . implode('|', $types),
            );
        }
    }

    /** @param array<string, mixed> $schema @param array<mixed> $value */
    private static function assertMap(array $schema, array $value, string $path): void
    {
        if ($value !== [] && array_is_list($value)) {
            self::fail($path, 'map attendue, liste reçue');
        }

        $fields = $schema['fields'] ?? null;

        if (is_array($fields)) {
            foreach ($fields as $name => $fieldSchema) {
                if (!is_array($fieldSchema)) {
                    self::fail($path, 'schéma de champ invalide');
                }
                if (!array_key_exists($name, $value)) {
                    self::fail($path, 'champ manquant « ' . $name . ' »');
                }

                self::assertMatches($fieldSchema, $value[$name], $path . '.' . $name);
            }

            $extra = array_diff(array_keys($value), array_keys($fields));
            if ($extra !== []) {
                self::fail($path, 'champs non documentés : ' . implode(', ', $extra));
            }

            return;
        }

        $valuesSchema = $schema['values'] ?? null;

        foreach ($value as $key => $item) {
            if (!is_string($key)) {
                self::fail($path, 'clé de map non textuelle');
            }
            if (is_array($valuesSchema)) {
                self::assertMatches($valuesSchema, $item, $path . '[' . $key . ']');
            }
        }
    }

    /** @param array<string, mixed> $schema @param array<mixed> $value */
    private static function assertList(array $schema, array $value, string $path): void
    {
        if (!array_is_list($value)) {
            self::fail($path, 'liste attendue');
        }

        $itemsSchema = $schema['items'] ?? null;

        if (!is_array($itemsSchema)) {
            self::fail($path, 'schéma d’éléments manquant');
        }

        foreach ($value as $index => $item) {
            self::assertMatches($itemsSchema, $item, $path . '[' . $index . ']');
        }
    }

    private static function fail(string $path, string $message): never
    {
        throw new \InvalidArgumentException($path . ' : ' . $message);
    }
}
