<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Chart;

use InvalidArgumentException;

/**
 * Configuration d’un graphique, validée contre les colonnes du dataset.
 *
 * Le contrat est volontairement fermé : types, agrégations, opérateurs et
 * options sont limités. Aucun nom de colonne fourni par le navigateur n’est
 * utilisé sans avoir été retrouvé dans les métadonnées du dataset.
 */
final class ChartConfig
{
    public const TYPE_LINE = 'line';
    public const TYPE_BAR = 'bar';
    public const TYPE_AREA = 'area';
    public const TYPE_PIE = 'pie';
    public const TYPE_TABLE = 'table';
    public const TYPE_NUMBER = 'number';

    public const TYPES = [
        self::TYPE_LINE,
        self::TYPE_BAR,
        self::TYPE_AREA,
        self::TYPE_PIE,
        self::TYPE_TABLE,
        self::TYPE_NUMBER,
    ];

    public const AGGREGATION_COUNT = 'count';
    public const AGGREGATION_COUNT_DISTINCT = 'count_distinct';
    public const AGGREGATION_SUM = 'sum';
    public const AGGREGATION_AVG = 'avg';
    public const AGGREGATION_MIN = 'min';
    public const AGGREGATION_MAX = 'max';
    public const AGGREGATION_NONE = 'none';

    public const DETAIL_AGGREGATIONS = [
        self::AGGREGATION_COUNT,
        self::AGGREGATION_COUNT_DISTINCT,
        self::AGGREGATION_SUM,
        self::AGGREGATION_AVG,
        self::AGGREGATION_MIN,
        self::AGGREGATION_MAX,
    ];

    public const OPERATORS = ['eq', 'neq', 'in', 'contains', 'gte', 'lte', 'between'];

    public const GRANULARITIES = ['day', 'week', 'month', 'year'];

    public const COLUMN_FORMATS = ['text', 'number', 'percent', 'scientific', 'currency', 'duration', 'date'];

    public const DATE_FORMATS = ['DD/MM/YYYY', 'DD/MM/YYYY HH:mm', 'YYYY-MM-DD', 'YYYY-MM-DD HH:mm', 'HH:mm'];

    private const MAX_METRICS = 6;
    private const MAX_FILTERS = 10;
    private const MAX_LIMIT = 500;
    private const MAX_PARAMETERS = 40;
    private const MAX_DIMENSIONS = 3;

    /** @param array<string, mixed> $data */
    private function __construct(public readonly array $data)
    {
    }

    /**
     * @param array<string, mixed> $raw
     * @param list<array{name: string, label: string, type: string}> $columns
     */
    public static function fromArray(array $raw, array $columns, string $datasetMode): self
    {
        if (!in_array($datasetMode, ['detail', 'aggregate'], true)) {
            throw new InvalidArgumentException('Mode de dataset inconnu.');
        }

        $byName = [];
        foreach ($columns as $column) {
            if (!isset($column['name'])) {
                continue;
            }

            $byName[(string) $column['name']] = [
                'name' => (string) $column['name'],
                'label' => (string) ($column['label'] ?? $column['name']),
                'type' => (string) ($column['type'] ?? 'string'),
            ];
        }

        $type = (string) ($raw['type'] ?? self::TYPE_LINE);
        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Type de graphique inconnu.');
        }

        $limit = (int) ($raw['limit'] ?? 100);
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new InvalidArgumentException('La limite du graphique doit être comprise entre 1 et 500.');
        }

        $options = is_array($raw['options'] ?? null) ? $raw['options'] : [];
        $stacked = ($type === self::TYPE_LINE || $type === self::TYPE_BAR || $type === self::TYPE_AREA)
            && ($options['stacked'] ?? false) === true;
        $showLegend = ($options['show_legend'] ?? true) !== false;

        $parameters = self::normalizeParameters($raw['parameters'] ?? []);

        [$dimensions, $granularity] = self::normalizeDimensions($raw, $type, $byName, $datasetMode);

        // Un tableau sans dimension affiche les lignes du dataset, sans
        // agrégation. Il ne peut donc pas porter de métriques.
        $isRawTable = $type === self::TYPE_TABLE && $dimensions === [];

        if ($isRawTable && ($raw['metrics'] ?? []) !== []) {
            throw new InvalidArgumentException('Un tableau brut n’utilise pas de métriques.');
        }

        $metrics = $isRawTable
            ? []
            : self::normalizeMetrics($raw['metrics'] ?? [], $type, $datasetMode, $byName);

        $columnsConfig = $isRawTable ? self::normalizeRawColumns($raw['columns'] ?? [], $byName) : [];

        $filters = self::normalizeFilters($raw['filters'] ?? [], $byName);

        return new self([
            'type' => $type,
            'dimensions' => $dimensions,
            'date_granularity' => $granularity,
            'metrics' => $metrics,
            'filters' => $filters,
            'limit' => $limit,
            'options' => ['stacked' => $stacked, 'show_legend' => $showLegend],
            'parameters' => $parameters,
            'columns' => $columnsConfig,
        ]);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Normalise les dimensions ordonnées du graphique.
     *
     * Le premier niveau est l’axe du graphique cartésien, le premier anneau
     * du camembert, ou la première colonne d’un tableau groupé.
     *
     * @param array<string, mixed> $raw
     * @param array<string, array{name: string, label: string, type: string}> $columns
     * @return array{0: list<string>, 1: ?string}
     */
    private static function normalizeDimensions(array $raw, string $type, array $columns, string $datasetMode): array
    {
        $dimensions = [];

        if (isset($raw['dimensions'])) {
            if (!is_array($raw['dimensions'])) {
                throw new InvalidArgumentException('La liste des dimensions est invalide.');
            }

            foreach ($raw['dimensions'] as $entry) {
                if (!is_string($entry) || trim($entry) === '') {
                    throw new InvalidArgumentException('Dimension invalide.');
                }

                $dimensions[] = trim($entry);
            }
        }

        if ($type === self::TYPE_NUMBER) {
            if ($dimensions !== []) {
                throw new InvalidArgumentException('Un graphique de type nombre n’a pas de dimension.');
            }

            if ($datasetMode === 'aggregate') {
                throw new InvalidArgumentException('Un graphique de type nombre doit utiliser un dataset de détail.');
            }

            return [[], null];
        }

        // Une table sans dimension est un tableau brut de lignes.
        if ($type === self::TYPE_TABLE && $dimensions === []) {
            return [[], null];
        }

        if ($dimensions === []) {
            throw new InvalidArgumentException('La dimension est obligatoire pour ce type de graphique.');
        }

        if (count($dimensions) > self::MAX_DIMENSIONS) {
            throw new InvalidArgumentException('Un graphique est limité à trois dimensions.');
        }

        if (count(array_unique($dimensions)) !== count($dimensions)) {
            throw new InvalidArgumentException('Une dimension ne peut pas être utilisée deux fois.');
        }

        foreach ($dimensions as $dimension) {
            if (!isset($columns[$dimension])) {
                throw new InvalidArgumentException('Dimension inconnue : ' . $dimension);
            }
        }

        // Une granularité unique s’applique à toutes les dimensions
        // temporelles sélectionnées.
        $granularity = null;

        foreach ($dimensions as $dimension) {
            $columnType = $columns[$dimension]['type'];

            if ($columnType !== 'date' && $columnType !== 'datetime') {
                continue;
            }

            $granularity = (string) ($raw['date_granularity'] ?? 'day');
            if (!in_array($granularity, self::GRANULARITIES, true)) {
                throw new InvalidArgumentException('Granularité de date inconnue.');
            }

            break;
        }

        return [$dimensions, $granularity];
    }

    /**
     * @param mixed $raw
     * @param array<string, array{name: string, label: string, type: string}> $columns
     * @return list<array{column: string, aggregation: string, label: string}>
     */
    private static function normalizeMetrics(mixed $raw, string $type, string $datasetMode, array $columns): array
    {
        if (!is_array($raw) || $raw === []) {
            throw new InvalidArgumentException('Au moins une métrique est obligatoire.');
        }

        if (count($raw) > self::MAX_METRICS) {
            throw new InvalidArgumentException('Un graphique est limité à six métriques.');
        }

        $metrics = [];

        foreach ($raw as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Métrique invalide.');
            }

            $aggregation = (string) ($item['aggregation'] ?? '');

            if ($datasetMode === 'aggregate') {
                if ($aggregation !== self::AGGREGATION_NONE) {
                    throw new InvalidArgumentException('Un dataset agrégé ne se réagrège pas : utilisez des colonnes.');
                }
            } elseif (!in_array($aggregation, self::DETAIL_AGGREGATIONS, true)) {
                throw new InvalidArgumentException('Agrégation inconnue : ' . $aggregation);
            }

            $column = trim((string) ($item['column'] ?? ''));

            if ($aggregation === self::AGGREGATION_COUNT) {
                $column = '*';
            } elseif ($column === '' || !isset($columns[$column])) {
                throw new InvalidArgumentException('Colonne de métrique inconnue : ' . $column);
            }

            if (($aggregation === self::AGGREGATION_SUM || $aggregation === self::AGGREGATION_AVG)
                && ($columns[$column]['type'] ?? '') !== 'number') {
                throw new InvalidArgumentException('Somme et moyenne exigent une colonne numérique.');
            }

            $label = trim((string) ($item['label'] ?? ''));

            if ($label === '') {
                $label = $aggregation === self::AGGREGATION_COUNT
                    ? 'Total'
                    : ($columns[$column]['label'] ?? $column);
            }

            if (mb_strlen($label) > 100) {
                throw new InvalidArgumentException('Libellé de métrique trop long.');
            }

            $metrics[] = [
                'column' => $column,
                'aggregation' => $aggregation,
                'label' => $label,
            ];
        }

        if (($type === self::TYPE_NUMBER || $type === self::TYPE_PIE) && count($metrics) !== 1) {
            throw new InvalidArgumentException('Ce type de graphique exige exactement une métrique.');
        }

        return $metrics;
    }

    /**
     * @param mixed $raw
     * @param array<string, array{name: string, label: string, type: string}> $columns
     * @return list<array{column: string, operator: string, value: mixed}>
     */
    private static function normalizeFilters(mixed $raw, array $columns): array
    {
        if ($raw === null || $raw === []) {
            return [];
        }

        if (!is_array($raw) || count($raw) > self::MAX_FILTERS) {
            throw new InvalidArgumentException('Un graphique est limité à dix filtres.');
        }

        $filters = [];

        foreach ($raw as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Filtre invalide.');
            }

            $column = trim((string) ($item['column'] ?? ''));
            if ($column === '' || !isset($columns[$column])) {
                throw new InvalidArgumentException('Colonne de filtre inconnue : ' . $column);
            }

            $operator = (string) ($item['operator'] ?? 'eq');
            if (!in_array($operator, self::OPERATORS, true)) {
                throw new InvalidArgumentException('Opérateur de filtre inconnu.');
            }

            $value = $item['value'] ?? null;

            if ($operator === 'in' || $operator === 'between') {
                if (!is_array($value)) {
                    throw new InvalidArgumentException('Ce filtre attend une liste de valeurs.');
                }

                $values = array_values($value);

                if ($operator === 'between' && count($values) !== 2) {
                    throw new InvalidArgumentException('Le filtre entre attend deux valeurs.');
                }

                if ($operator === 'in' && (count($values) < 1 || count($values) > 100)) {
                    throw new InvalidArgumentException('Le filtre in attend entre 1 et 100 valeurs.');
                }

                foreach ($values as $entry) {
                    if (!is_scalar($entry)) {
                        throw new InvalidArgumentException('Valeur de filtre invalide.');
                    }
                }

                $filters[] = ['column' => $column, 'operator' => $operator, 'value' => $values];
                continue;
            }

            if (!is_scalar($value)) {
                throw new InvalidArgumentException('Valeur de filtre invalide.');
            }

            if ($operator === 'contains' && $columns[$column]['type'] !== 'string') {
                throw new InvalidArgumentException('Le filtre contient exige une colonne texte.');
            }

            $filters[] = ['column' => $column, 'operator' => $operator, 'value' => $value];
        }

        return $filters;
    }

    /**
     * Colonnes d’un tableau brut : ordre, visibilité et format d’affichage.
     *
     * @param mixed $raw
     * @param array<string, array{name: string, label: string, type: string}> $columns
     * @return list<array<string, mixed>>
     */
    private static function normalizeRawColumns(mixed $raw, array $columns): array
    {
        if ($raw !== null && !is_array($raw)) {
            throw new InvalidArgumentException('La configuration des colonnes est invalide.');
        }

        $configured = [];

        foreach ($raw ?? [] as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Une colonne du tableau est invalide.');
            }

            $name = trim((string) ($item['name'] ?? ''));

            if ($name === '' || !isset($columns[$name])) {
                throw new InvalidArgumentException('Colonne de tableau inconnue : ' . $name);
            }

            if (isset($configured[$name])) {
                throw new InvalidArgumentException('Colonne de tableau en double : ' . $name);
            }

            $configured[$name] = self::normalizeRawColumn($name, $item, $columns[$name]);
        }

        // Une colonne ajoutée au dataset après l’enregistrement doit rester
        // visible par défaut, sans casser l’ancienne configuration.
        foreach ($columns as $name => $column) {
            if (!isset($configured[$name])) {
                $configured[$name] = self::normalizeRawColumn($name, [], $column);
            }
        }

        if (!array_filter($configured, static fn (array $column): bool => $column['visible'] === true)) {
            throw new InvalidArgumentException('Un tableau brut doit afficher au moins une colonne.');
        }

        return array_values($configured);
    }

    /**
     * @param array<string, mixed> $item
     * @param array{name: string, label: string, type: string} $column
     * @return array<string, mixed>
     */
    private static function normalizeRawColumn(string $name, array $item, array $column): array
    {
        $type = $column['type'];
        $visible = ($item['visible'] ?? true) !== false;
        $label = trim((string) ($item['label'] ?? ''));
        $label = $label === '' ? $column['label'] : $label;

        if (mb_strlen($label) > 100) {
            throw new InvalidArgumentException('Libellé de colonne trop long.');
        }

        $align = strtolower((string) ($item['align'] ?? ($type === 'number' ? 'right' : 'left')));
        if (!in_array($align, ['left', 'right'], true)) {
            throw new InvalidArgumentException('Alignement de colonne inconnu.');
        }

        $allowedFormats = match ($type) {
            'number' => ['text', 'number', 'percent', 'scientific', 'currency', 'duration'],
            'date', 'datetime' => ['text', 'date'],
            default => ['text'],
        };

        $format = (string) ($item['format'] ?? ($type === 'number' ? 'number' : ($type === 'date' || $type === 'datetime' ? 'date' : 'text')));
        if (!in_array($format, $allowedFormats, true)) {
            throw new InvalidArgumentException('Format de colonne incompatible avec son type.');
        }

        $decimals = (int) ($item['decimals'] ?? 2);
        if ($decimals < 0 || $decimals > 6) {
            throw new InvalidArgumentException('Le nombre de décimales doit être compris entre 0 et 6.');
        }

        $prefix = (string) ($item['prefix'] ?? '');
        $suffix = (string) ($item['suffix'] ?? '');
        if (mb_strlen($prefix) > 10 || mb_strlen($suffix) > 10) {
            throw new InvalidArgumentException('Le préfixe et le suffixe sont limités à 10 caractères.');
        }

        $bar = ($item['bar'] ?? false) === true;
        if ($bar && !($type === 'number' && in_array($format, ['number', 'percent', 'currency'], true))) {
            throw new InvalidArgumentException('La mini barre exige une colonne numérique avec un format adapté.');
        }

        $barMax = $bar && isset($item['bar_max']) && $item['bar_max'] !== ''
            ? (float) $item['bar_max']
            : null;

        if ($barMax !== null && $barMax <= 0) {
            throw new InvalidArgumentException('Le maximum de la mini barre doit être positif.');
        }

        $dateFormat = '';
        if (($type === 'date' || $type === 'datetime') && $format === 'date') {
            $dateFormat = (string) ($item['date_format'] ?? ($type === 'datetime' ? 'DD/MM/YYYY HH:mm' : 'DD/MM/YYYY'));
            if (!in_array($dateFormat, self::DATE_FORMATS, true)) {
                throw new InvalidArgumentException('Format de date inconnu.');
            }
        }

        return [
            'name' => $name,
            'label' => $label,
            'type' => $type,
            'visible' => $visible,
            'align' => $align,
            'format' => $format,
            'decimals' => $decimals,
            'prefix' => $prefix,
            'suffix' => $suffix,
            'bar' => $bar,
            'bar_max' => $barMax,
            'date_format' => $dateFormat,
        ];
    }

    /** @return array<string, mixed> */
    private static function normalizeParameters(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        if (count($raw) > self::MAX_PARAMETERS) {
            throw new InvalidArgumentException('Trop de paramètres de dataset.');
        }

        $parameters = [];

        foreach ($raw as $name => $value) {
            if (!is_string($name) || preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $name) !== 1) {
                throw new InvalidArgumentException('Nom de paramètre de dataset invalide.');
            }

            if ($value === null || is_scalar($value)) {
                $parameters[$name] = $value;
                continue;
            }

            if (is_array($value)) {
                foreach ($value as $entry) {
                    if (!is_scalar($entry)) {
                        throw new InvalidArgumentException('Valeur de paramètre de dataset invalide.');
                    }
                }

                $parameters[$name] = array_values($value);
                continue;
            }

            throw new InvalidArgumentException('Valeur de paramètre de dataset invalide.');
        }

        return $parameters;
    }
}
