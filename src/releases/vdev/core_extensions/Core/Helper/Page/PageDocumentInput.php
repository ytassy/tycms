<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Page;

/**
 * Conversion d'une map du langage en document de page v3.
 *
 * Le langage ne distingue pas un objet vide d'une liste vide. Cette classe
 * reconstruit les objets aux endroits connus du document et suit les schémas
 * des composants pour leurs propriétés. Le WorkFlow valide ensuite le document
 * avec le même contrat que l'éditeur.
 */
final class PageDocumentInput
{
    private const COMMON_SCHEMA = [
        'type' => 'object',
        'additionalProperties' => true,
        'properties' => [
            'visible' => ['type' => 'boolean'],
            'languages' => ['type' => 'array'],
            'role_ids' => ['type' => 'array'],
            'hidden_at' => ['type' => 'array'],
            'class' => ['type' => 'string'],
            'style' => ['type' => 'object', 'additionalProperties' => true],
        ],
    ];

    public static function fromAgentValue(mixed $value, PageComponentRegistry $registry): object
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException('Document de page invalide : une map est attendue.');
        }

        return self::document($value, $registry);
    }

    /** @param array<mixed> $value */
    private static function document(array $value, PageComponentRegistry $registry): object
    {
        $document = new \stdClass();
        $document->version = $value['version'] ?? null;
        $document->container = self::container($value['container'] ?? null);
        $document->items = self::items($value['items'] ?? null, $registry);

        return $document;
    }

    private static function container(mixed $value): object
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException('Document de page invalide : container doit être un objet.');
        }

        return (object) ['fluid' => (bool) ($value['fluid'] ?? false)];
    }

    /** @return list<object> */
    private static function items(mixed $value, PageComponentRegistry $registry): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new \InvalidArgumentException('Document de page invalide : items doit être une liste.');
        }

        $items = [];

        foreach ($value as $item) {
            $items[] = self::item($item, $registry);
        }

        return $items;
    }

    private static function item(mixed $value, PageComponentRegistry $registry): object
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException('Document de page invalide : élément de liste attendu.');
        }

        $type = $value['type'] ?? null;
        if (!is_string($type)) {
            throw new \InvalidArgumentException('Document de page invalide : type de composant manquant.');
        }

        $class = $registry->get($type);
        if ($class === null) {
            throw new \InvalidArgumentException('Composant de page inconnu : ' . $type . '.');
        }

        $props = $value['props'] ?? [];
        if (!is_array($props)) {
            throw new \InvalidArgumentException('Document de page invalide : props doit être un objet.');
        }

        $item = new \stdClass();
        $item->id = $value['id'] ?? null;
        $item->type = $type;
        $item->props = self::object(
            $props,
            self::withCommon($class::getPropsSchema()),
            $type . '.props',
        );
        $item->zones = self::zones($value['zones'] ?? [], $registry);

        return $item;
    }

    private static function zones(mixed $value, PageComponentRegistry $registry): object
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException('Document de page invalide : zones doit être un objet.');
        }

        $zones = new \stdClass();

        foreach ($value as $name => $bodies) {
            if (!is_string($name) || !is_array($bodies) || !array_is_list($bodies)) {
                throw new \InvalidArgumentException('Document de page invalide : zone de contenu invalide.');
            }

            $zones->{$name} = [];

            foreach ($bodies as $body) {
                $zones->{$name}[] = self::body($body, $registry);
            }
        }

        return $zones;
    }

    private static function body(mixed $value, PageComponentRegistry $registry): object
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException('Document de page invalide : corps de zone attendu.');
        }

        $props = $value['props'] ?? [];
        $sizes = $value['sizes'] ?? [];

        if (!is_array($props) || !is_array($sizes)) {
            throw new \InvalidArgumentException('Document de page invalide : props ou sizes du corps invalide.');
        }

        $body = new \stdClass();
        $body->id = $value['id'] ?? null;
        $body->label = self::label($value['label'] ?? '');
        $body->icon = $value['icon'] ?? '';
        $body->sizes = self::mapObject($sizes);
        $body->props = self::object($props, self::bodyPropsSchema(), 'corps.props');
        $body->items = self::items($value['items'] ?? [], $registry);

        return $body;
    }

    private static function label(mixed $value): string|object
    {
        if (is_string($value)) {
            return $value;
        }

        if ($value === []) {
            return '';
        }

        if (!is_array($value)) {
            throw new \InvalidArgumentException('Document de page invalide : label du corps invalide.');
        }

        $label = new \stdClass();

        foreach ($value as $locale => $text) {
            if (!is_string($locale) || !is_string($text)) {
                throw new \InvalidArgumentException('Document de page invalide : traduction de label invalide.');
            }

            $label->{$locale} = $text;
        }

        return $label;
    }

    /** @param array<string, mixed> $value */
    private static function mapObject(array $value): object
    {
        $object = new \stdClass();

        foreach ($value as $key => $item) {
            $object->{$key} = $item;
        }

        return $object;
    }

    /** @return array<string, mixed> */
    private static function withCommon(?array $schema): array
    {
        $schema ??= ['type' => 'object'];

        if (($schema['type'] ?? 'object') !== 'object') {
            throw new \InvalidArgumentException('Schéma de composant de page invalide.');
        }

        $schema['properties'] = ($schema['properties'] ?? []) + ['common' => self::COMMON_SCHEMA];

        return $schema;
    }

    /** @return array<string, mixed> */
    private static function bodyPropsSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => true,
            'properties' => [
                'common' => self::COMMON_SCHEMA,
            ],
        ];
    }

    /**
     * @param array<mixed> $value
     * @param array<string, mixed> $schema
     */
    private static function object(array $value, array $schema, string $path): object
    {
        $object = new \stdClass();
        $properties = $schema['properties'] ?? [];
        $additional = $schema['additionalProperties'] ?? true;

        foreach ($value as $key => $item) {
            if (!is_string($key)) {
                throw new \InvalidArgumentException('Document de page invalide : clé non textuelle dans ' . $path . '.');
            }

            $propertySchema = $properties[$key] ?? (is_array($additional) ? $additional : null);
            $object->{$key} = $propertySchema === null
                ? self::generic($item)
                : self::value($item, $propertySchema, $path . '.' . $key);
        }

        return $object;
    }

    /** @param array<string, mixed> $schema */
    private static function value(mixed $value, array $schema, string $path): mixed
    {
        $type = $schema['type'] ?? null;

        if (is_array($type)) {
            if (is_array($value)) {
                if (in_array('object', $type, true) && ($value === [] || !array_is_list($value))) {
                    return self::object($value, $schema, $path);
                }

                if (in_array('array', $type, true)) {
                    return self::list($value, $schema, $path);
                }
            }

            return $value;
        }

        return match ($type) {
            'object' => self::object(
                is_array($value)
                    ? $value
                    : throw new \InvalidArgumentException('Document de page invalide : objet attendu pour ' . $path . '.'),
                $schema,
                $path,
            ),
            'array' => self::list($value, $schema, $path),
            default => $value,
        };
    }

    /**
     * @param array<string, mixed> $schema
     * @return array<mixed>
     */
    private static function list(mixed $value, array $schema, string $path): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new \InvalidArgumentException('Document de page invalide : liste attendue pour ' . $path . '.');
        }

        $items = [];
        $itemsSchema = is_array($schema['items'] ?? null) ? $schema['items'] : null;

        foreach ($value as $item) {
            $items[] = $itemsSchema === null ? self::generic($item) : self::value($item, $itemsSchema, $path);
        }

        return $items;
    }

    private static function generic(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if ($value === []) {
            return new \stdClass();
        }

        if (!array_is_list($value)) {
            $object = new \stdClass();

            foreach ($value as $key => $item) {
                $object->{$key} = self::generic($item);
            }

            return $object;
        }

        return array_map(self::generic(...), $value);
    }
}
