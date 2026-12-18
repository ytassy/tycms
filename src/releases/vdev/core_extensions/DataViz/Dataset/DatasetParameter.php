<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Dataset;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Paramètre déclaré par un dataset.
 *
 * Il porte le nom utilisé dans le SQL (`{{nom}}`), son type, sa valeur par
 * défaut et, pour une liste fermée, ses choix. La normalisation est la seule
 * source de vérité pour valider une valeur venue de l’interface.
 */
final class DatasetParameter
{
    public const TYPE_STRING = 'string';
    public const TYPE_NUMBER = 'number';
    public const TYPE_BOOLEAN = 'boolean';
    public const TYPE_DATE = 'date';
    public const TYPE_DATETIME = 'datetime';
    public const TYPE_SELECT = 'select';
    public const TYPE_LIST = 'list';

    /** Nom réservé, toujours injecté par le moteur avec le Space courant. */
    public const SPACE_PARAMETER = 'space_id';

    private const TYPES = [
        self::TYPE_STRING,
        self::TYPE_NUMBER,
        self::TYPE_BOOLEAN,
        self::TYPE_DATE,
        self::TYPE_DATETIME,
        self::TYPE_SELECT,
        self::TYPE_LIST,
    ];

    private const NAME_PATTERN = '/\A[a-z][a-z0-9_]{0,63}\z/';
    private const MAX_STRING_LENGTH = 1000;
    private const MAX_LIST_ITEMS = 100;

    /** @var list<array{value: string|int|float|bool, label: string}> */
    public readonly array $choices;

    /**
     * @param array<mixed> $choices
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $type = self::TYPE_STRING,
        public readonly mixed $default = null,
        array $choices = [],
    ) {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new InvalidArgumentException('Nom de paramètre invalide : ' . $name);
        }

        if ($name === self::SPACE_PARAMETER) {
            throw new InvalidArgumentException('Le paramètre space_id est réservé au moteur.');
        }

        if (trim($label) === '') {
            throw new InvalidArgumentException('Le libellé du paramètre « ' . $name . ' » est obligatoire.');
        }

        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Type de paramètre inconnu : ' . $type);
        }

        $this->choices = $this->validateChoices($choices);

        // Une valeur par défaut invalide ou vide doit être refusée au
        // chargement du dataset, pas au moment où un dashboard l’utilise.
        // Un défaut vide n’en est pas un : le paramètre resterait manquant.
        if ($default !== null && $this->normalize($default) === null) {
            throw new InvalidArgumentException('La valeur par défaut de « ' . $name . ' » est vide.');
        }
    }

    /**
     * Normalise une valeur ou retourne null lorsqu’elle est absente.
     *
     * Une chaîne vide et une liste vide valent une absence. En revanche, `0`
     * et `false` restent des valeurs présentes.
     */
    public function normalize(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value) && trim($value) === '') {
            return null;
        }

        if (is_array($value) && $value === []) {
            return null;
        }

        $normalized = match ($this->type) {
            self::TYPE_STRING => $this->normalizeString($value),
            self::TYPE_NUMBER => $this->normalizeNumber($value),
            self::TYPE_BOOLEAN => $this->normalizeBoolean($value),
            self::TYPE_DATE => $this->normalizeDate($value, 'Y-m-d', '!Y-m-d'),
            self::TYPE_DATETIME => $this->normalizeDate($value, 'Y-m-d H:i:s', '!Y-m-d H:i:s'),
            self::TYPE_SELECT => $this->normalizeSelect($value),
            self::TYPE_LIST => $this->normalizeList($value),
            default => throw new InvalidArgumentException('Type de paramètre inconnu.'),
        };

        // Une liste qui ne contenait que des éléments vides vaut une absence.
        return is_array($normalized) && $normalized === [] ? null : $normalized;
    }

    /**
     * Rend la valeur comme littéral SQL.
     *
     * `$quote` est fourni par l’appelant : le moteur transmet
     * `Database::quote()`, les tests une fonction simple. Aucun nom de colonne
     * ni fragment SQL ne vient d’une valeur.
     *
     * @param callable(string|int|float|bool): string $quote
     */
    public function sqlLiteral(mixed $value, callable $quote): string
    {
        if ($value === null) {
            return 'NULL';
        }

        return match ($this->type) {
            self::TYPE_NUMBER => $this->numberLiteral($value),
            self::TYPE_BOOLEAN => $value ? '1' : '0',
            self::TYPE_LIST => implode(', ', array_map(
                static fn (string $item): string => $quote($item),
                $value,
            )),
            self::TYPE_SELECT => $this->selectLiteral($value, $quote),
            default => $quote((string) $value),
        };
    }

    /** @return array{name: string, label: string, type: string, default: mixed, choices: array} */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->label,
            'type' => $this->type,
            'default' => $this->default,
            'choices' => $this->choices,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $choices = $data['choices'] ?? [];

        return new self(
            name: (string) ($data['name'] ?? ''),
            label: (string) ($data['label'] ?? ''),
            type: (string) ($data['type'] ?? self::TYPE_STRING),
            default: $data['default'] ?? null,
            choices: is_array($choices) ? $choices : [],
        );
    }

    private function normalizeString(mixed $value): string
    {
        if (!is_scalar($value)) {
            throw new InvalidArgumentException('Valeur texte attendue pour « ' . $this->name . ' ».');
        }

        $value = trim((string) $value);

        if ($value === '') {
            return '';
        }

        if (strlen($value) > self::MAX_STRING_LENGTH) {
            throw new InvalidArgumentException('Valeur trop longue pour « ' . $this->name . ' ».');
        }

        return $value;
    }

    private function normalizeNumber(mixed $value): int|float
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException('Nombre invalide pour « ' . $this->name . ' ».');
            }

            return $value;
        }

        if (!is_string($value) || !is_numeric(trim($value))) {
            throw new InvalidArgumentException('Nombre attendu pour « ' . $this->name . ' ».');
        }

        $number = trim($value) + 0;

        if (is_float($number) && !is_finite($number)) {
            throw new InvalidArgumentException('Nombre invalide pour « ' . $this->name . ' ».');
        }

        return $number;
    }

    private function normalizeBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === 1 || $value === 0) {
            return $value === 1;
        }

        if (is_string($value)) {
            $normalized = strtolower(trim($value));

            if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }

            if (in_array($normalized, ['0', 'false', 'no', 'off'], true)) {
                return false;
            }
        }

        throw new InvalidArgumentException('Booléen attendu pour « ' . $this->name . ' ».');
    }

    private function normalizeDate(mixed $value, string $outputFormat, string $inputFormat): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('Date attendue pour « ' . $this->name . ' ».');
        }

        $value = trim($value);
        $date = DateTimeImmutable::createFromFormat($inputFormat, $value);
        $errors = DateTimeImmutable::getLastErrors();

        if ($date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            throw new InvalidArgumentException('Date invalide pour « ' . $this->name . ' ».');
        }

        return $date->format($outputFormat);
    }

    private function normalizeSelect(mixed $value): string
    {
        foreach ($this->choices as $choice) {
            if ((string) $choice['value'] === (string) $value) {
                return (string) $choice['value'];
            }
        }

        throw new InvalidArgumentException('Valeur hors liste pour « ' . $this->name . ' ».');
    }

    /** @return list<string> */
    private function normalizeList(mixed $value): array
    {
        if (!is_array($value)) {
            throw new InvalidArgumentException('Liste attendue pour « ' . $this->name . ' ».');
        }

        $items = [];

        foreach ($value as $item) {
            if (!is_scalar($item)) {
                throw new InvalidArgumentException('Élément de liste invalide pour « ' . $this->name . ' ».');
            }

            $item = trim((string) $item);

            if ($item === '') {
                continue;
            }

            if (strlen($item) > self::MAX_STRING_LENGTH) {
                throw new InvalidArgumentException('Élément de liste trop long pour « ' . $this->name . ' ».');
            }

            $items[$item] = true;
        }

        $items = array_keys($items);

        if ($items === []) {
            return [];
        }

        if (count($items) > self::MAX_LIST_ITEMS) {
            throw new InvalidArgumentException('Trop d’éléments pour « ' . $this->name . ' ».');
        }

        return $items;
    }

    /**
     * @param callable(string|int|float|bool): string $quote
     */
    private function selectLiteral(mixed $value, callable $quote): string
    {
        foreach ($this->choices as $choice) {
            if ((string) $choice['value'] !== (string) $value) {
                continue;
            }

            $choiceValue = $choice['value'];

            if (is_bool($choiceValue)) {
                return $choiceValue ? '1' : '0';
            }

            if (is_int($choiceValue) || is_float($choiceValue)) {
                return $this->numberLiteral($choiceValue);
            }

            return $quote((string) $choiceValue);
        }

        throw new InvalidArgumentException('Valeur hors liste pour « ' . $this->name . ' ».');
    }

    private function numberLiteral(int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (!is_finite($value)) {
            throw new InvalidArgumentException('Nombre invalide pour « ' . $this->name . ' ».');
        }

        return sprintf('%.17g', $value);
    }

    /**
     * @param array<mixed> $choices
     * @return list<array{value: string|int|float|bool, label: string}>
     */
    private function validateChoices(array $choices): array
    {
        if ($this->type !== self::TYPE_SELECT) {
            if ($choices !== []) {
                throw new InvalidArgumentException('Seul un paramètre de type select accepte des choix.');
            }

            return [];
        }

        if ($choices === []) {
            throw new InvalidArgumentException('Un paramètre select doit déclarer des choix.');
        }

        if (count($choices) > 100) {
            throw new InvalidArgumentException('Trop de choix pour « ' . $this->name . ' ».');
        }

        $seen = [];
        $validated = [];

        foreach ($choices as $choice) {
            if (!is_array($choice)
                || !array_key_exists('value', $choice)
                || !is_scalar($choice['value'])
                || !isset($choice['label'])
                || !is_string($choice['label'])
                || trim($choice['label']) === '') {
                throw new InvalidArgumentException('Choix invalide pour « ' . $this->name . ' ».');
            }

            $key = (string) $choice['value'];

            if (isset($seen[$key])) {
                throw new InvalidArgumentException('Choix en double pour « ' . $this->name . ' ».');
            }

            $seen[$key] = true;
            $validated[] = ['value' => $choice['value'], 'label' => $choice['label']];
        }

        return $validated;
    }
}
