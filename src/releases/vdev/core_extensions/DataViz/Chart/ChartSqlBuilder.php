<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Chart;

use InvalidArgumentException;

/**
 * Compile une configuration de graphique en SQL d’agrégation.
 *
 * Le SQL du dataset est déjà rendu, filtré par le Space et les paramètres.
 * Seules les colonnes validées par `ChartConfig` servent d’identifiants ; les
 * valeurs passent par le quote fourni par l’appelant.
 */
final class ChartSqlBuilder
{
    /**
     * @param array<string, mixed> $config Configuration normalisée.
     * @param array{sql: string, mode: string, columns: list<array{name: string, label: string, type: string}>} $compiled
     * @param callable(string|int|float|bool): string $quote
     * @return array{sql: string, columns: list<array{key: string, label: string, type: string, role: string}>}
     */
    public function build(array $config, array $compiled, callable $quote): array
    {
        $dimensions = $this->configDimensions($config);

        // Une table sans dimension est un tableau brut : les lignes du
        // dataset sont projetées telles quelles.
        if (($config['type'] ?? '') === ChartConfig::TYPE_TABLE && $dimensions === []) {
            return $this->buildRawTable($config, $compiled, $quote);
        }

        $columns = [];
        foreach ($compiled['columns'] as $column) {
            $columns[(string) $column['name']] = $column;
        }

        $select = [];
        $outputColumns = [];
        $dimensionExpressions = [];
        $granularity = $config['date_granularity'] ?? null;
        $firstDimensionIsTemporal = false;

        foreach ($dimensions as $index => $dimension) {
            $expression = $this->dimensionExpression($dimension, $granularity, $columns);
            $type = $this->dimensionType($dimension, $granularity, $columns);

            if ($index === 0) {
                $firstDimensionIsTemporal = $type === 'date'
                    || ($columns[$dimension]['type'] ?? '') === 'datetime';
            }

            $dimensionExpressions[] = $expression;
            $select[] = $expression . ' AS dimension_' . $index;
            $outputColumns[] = [
                'key' => 'dimension_' . $index,
                'label' => $columns[$dimension]['label'] ?? $dimension,
                'type' => $type,
                'role' => 'dimension',
            ];
        }

        foreach ($config['metrics'] as $index => $metric) {
            $select[] = $this->metricExpression($metric) . ' AS m' . $index;
            $outputColumns[] = [
                'key' => 'm' . $index,
                'label' => $metric['label'],
                'type' => $this->metricType($metric, $columns),
                'role' => 'metric',
            ];
        }

        $sql = 'SELECT ' . implode(', ', $select)
            . ' FROM (' . $compiled['sql'] . ') AS ds';

        $where = $this->filterExpressions($config['filters'] ?? [], $quote);
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        if ($compiled['mode'] === 'detail' && $dimensionExpressions !== []) {
            $sql .= ' GROUP BY ' . implode(', ', $dimensionExpressions);
        }

        if ($dimensionExpressions !== []) {
            $sql .= $firstDimensionIsTemporal
                ? ' ORDER BY dimension_0 ASC'
                : ' ORDER BY m0 DESC';
        }

        $sql .= ' LIMIT ' . max(1, min(500, (int) $config['limit']));

        return ['sql' => $sql, 'columns' => $outputColumns];
    }

    /**
     * Tableau brut : toutes les colonnes du dataset, sans regroupement.
     *
     * @param array<string, mixed> $config
     * @param array{sql: string, mode: string, columns: list<array{name: string, label: string, type: string}>} $compiled
     * @param callable(string|int|float|bool): string $quote
     * @return array{sql: string, columns: list<array{key: string, label: string, type: string, role: string}>}
     */
    private function buildRawTable(array $config, array $compiled, callable $quote): array
    {
        $configured = is_array($config['columns'] ?? null) ? $config['columns'] : [];

        if ($configured === []) {
            $configured = array_map(static fn (array $column): array => [
                'name' => (string) $column['name'],
                'label' => (string) ($column['label'] ?? $column['name']),
                'type' => (string) ($column['type'] ?? 'string'),
                'visible' => true,
                'align' => ($column['type'] ?? '') === 'number' ? 'right' : 'left',
                'format' => ($column['type'] ?? '') === 'number' ? 'number' : 'text',
                'decimals' => 2,
                'prefix' => '',
                'suffix' => '',
                'bar' => false,
                'bar_max' => null,
                'date_format' => '',
            ], $compiled['columns']);
        }

        $select = [];
        $output = [];

        foreach ($configured as $column) {
            if (($column['visible'] ?? true) !== true) {
                continue;
            }

            $name = (string) $column['name'];
            $select[] = 'ds.`' . $name . '`';
            $output[] = [
                'key' => $name,
                'label' => (string) ($column['label'] ?? $name),
                'type' => (string) ($column['type'] ?? 'string'),
                'role' => 'column',
                'align' => (string) ($column['align'] ?? 'left'),
                'format' => (string) ($column['format'] ?? 'text'),
                'decimals' => (int) ($column['decimals'] ?? 2),
                'prefix' => (string) ($column['prefix'] ?? ''),
                'suffix' => (string) ($column['suffix'] ?? ''),
                'bar' => ($column['bar'] ?? false) === true,
                'bar_max' => $column['bar_max'] ?? null,
                'date_format' => (string) ($column['date_format'] ?? ''),
            ];
        }

        if ($select === []) {
            throw new InvalidArgumentException('Le tableau brut doit afficher au moins une colonne.');
        }

        $sql = 'SELECT ' . implode(', ', $select)
            . ' FROM (' . $compiled['sql'] . ') AS ds';

        $where = $this->filterExpressions($config['filters'] ?? [], $quote);
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' LIMIT ' . max(1, min(500, (int) $config['limit']));

        return ['sql' => $sql, 'columns' => $output];
    }

    /**
     * Liste ordonnée des dimensions.
     *
     * @param array<string, mixed> $config
     * @return list<string>
     */
    private function configDimensions(array $config): array
    {
        $dimensions = $config['dimensions'] ?? null;

        if (!is_array($dimensions)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn (mixed $dimension): string => (string) $dimension, $dimensions),
            static fn (string $dimension): bool => $dimension !== '',
        ));
    }

    /**
     * @param array<string, array{name: string, label: string, type: string}> $columns
     */
    private function dimensionExpression(string $dimension, ?string $granularity, array $columns): string
    {
        $type = $columns[$dimension]['type'] ?? 'string';
        $identifier = 'ds.`' . $dimension . '`';

        if (($type !== 'date' && $type !== 'datetime') || $granularity === null) {
            return $identifier;
        }

        return match ($granularity) {
            'day' => 'DATE(' . $identifier . ')',
            'week' => "DATE_FORMAT(" . $identifier . ", '%x-W%v')",
            'month' => "DATE_FORMAT(" . $identifier . ", '%Y-%m')",
            'year' => 'YEAR(' . $identifier . ')',
            default => throw new InvalidArgumentException('Granularité de date inconnue.'),
        };
    }

    /**
     * @param array{column: string, aggregation: string, label: string} $metric
     */
    private function metricExpression(array $metric): string
    {
        if ($metric['aggregation'] === ChartConfig::AGGREGATION_COUNT) {
            return 'COUNT(*)';
        }

        $identifier = 'ds.`' . $metric['column'] . '`';

        return match ($metric['aggregation']) {
            ChartConfig::AGGREGATION_COUNT_DISTINCT => 'COUNT(DISTINCT ' . $identifier . ')',
            ChartConfig::AGGREGATION_SUM => 'SUM(' . $identifier . ')',
            ChartConfig::AGGREGATION_AVG => 'AVG(' . $identifier . ')',
            ChartConfig::AGGREGATION_MIN => 'MIN(' . $identifier . ')',
            ChartConfig::AGGREGATION_MAX => 'MAX(' . $identifier . ')',
            ChartConfig::AGGREGATION_NONE => $identifier,
            default => throw new InvalidArgumentException('Agrégation inconnue.'),
        };
    }

    /**
     * @param array<string, array{name: string, label: string, type: string}> $columns
     */
    private function dimensionType(string $dimension, ?string $granularity, array $columns): string
    {
        $type = $columns[$dimension]['type'] ?? 'string';

        if ($type !== 'date' && $type !== 'datetime') {
            return $type;
        }

        return match ($granularity) {
            'week', 'month' => 'string',
            'year' => 'number',
            default => 'date',
        };
    }

    /**
     * @param array{column: string, aggregation: string, label: string} $metric
     * @param array<string, array{name: string, label: string, type: string}> $columns
     */
    private function metricType(array $metric, array $columns): string
    {
        return match ($metric['aggregation']) {
            ChartConfig::AGGREGATION_COUNT,
            ChartConfig::AGGREGATION_COUNT_DISTINCT,
            ChartConfig::AGGREGATION_SUM,
            ChartConfig::AGGREGATION_AVG => 'number',
            default => $columns[$metric['column']]['type'] ?? 'string',
        };
    }

    /**
     * @param list<array{column: string, operator: string, value: mixed}> $filters
     * @param callable(string|int|float|bool): string $quote
     * @return list<string>
     */
    private function filterExpressions(array $filters, callable $quote): array
    {
        $where = [];

        foreach ($filters as $filter) {
            $identifier = 'ds.`' . $filter['column'] . '`';
            $value = $filter['value'];

            $where[] = match ($filter['operator']) {
                'eq' => $identifier . ' = ' . $quote($value),
                'neq' => $identifier . ' <> ' . $quote($value),
                'gte' => $identifier . ' >= ' . $quote($value),
                'lte' => $identifier . ' <= ' . $quote($value),
                'contains' => $identifier . " LIKE CONCAT('%', " . $quote($value) . ", '%')",
                'in' => $identifier . ' IN (' . implode(', ', array_map(
                    static fn (mixed $entry): string => $quote($entry),
                    $value,
                )) . ')',
                'between' => $identifier . ' >= ' . $quote($value[0])
                    . ' AND ' . $identifier . ' <= ' . $quote($value[1]),
                default => throw new InvalidArgumentException('Opérateur de filtre inconnu.'),
            };
        }

        return $where;
    }
}
