<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\DataViz;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\DataViz\Chart\ChartConfig;
use YTassy\Tycms\CoreExts\DataViz\Chart\ChartSqlBuilder;

final class ChartSqlBuilderTest extends TestCase
{
    /** @var list<array{name: string, label: string, type: string}> */
    private const COLUMNS = [
        ['name' => 'visited_date', 'label' => 'Jour', 'type' => 'date'],
        ['name' => 'is_bot', 'label' => 'Robot', 'type' => 'boolean'],
        ['name' => 'session_id', 'label' => 'Session', 'type' => 'number'],
        ['name' => 'path', 'label' => 'Chemin', 'type' => 'string'],
    ];

    #[Test]
    public function aDetailLineChartIsGroupedByItsDateDimension(): void
    {
        $config = $this->config([
            'type' => 'line',
            'dimension' => 'visited_date',
            'date_granularity' => 'day',
            'metrics' => [
                ['column' => '*', 'aggregation' => 'count', 'label' => 'Vues'],
                ['column' => 'session_id', 'aggregation' => 'count_distinct', 'label' => 'Sessions'],
            ],
            'filters' => [
                ['column' => 'is_bot', 'operator' => 'eq', 'value' => 0],
            ],
            'limit' => 20,
        ]);

        $chart = $this->builder()->build($config->toArray(), $this->compiled('detail'), $this->quote(...));

        self::assertStringContainsString('DATE(ds.`visited_date`) AS dimension', $chart['sql']);
        self::assertStringContainsString('COUNT(*) AS m0', $chart['sql']);
        self::assertStringContainsString('COUNT(DISTINCT ds.`session_id`) AS m1', $chart['sql']);
        self::assertStringContainsString("ds.`is_bot` = 0", $chart['sql']);
        self::assertStringContainsString('GROUP BY DATE(ds.`visited_date`)', $chart['sql']);
        self::assertStringContainsString('ORDER BY dimension ASC', $chart['sql']);
        self::assertStringContainsString('LIMIT 20', $chart['sql']);
    }

    #[Test]
    public function aNumberChartHasNoDimensionAndNoGroupBy(): void
    {
        $config = $this->config([
            'type' => 'number',
            'metrics' => [['column' => '*', 'aggregation' => 'count', 'label' => 'Total']],
        ]);

        $chart = $this->builder()->build($config->toArray(), $this->compiled('detail'), $this->quote(...));

        self::assertStringNotContainsString('GROUP BY', $chart['sql']);
        self::assertStringNotContainsString('AS dimension', $chart['sql']);
        self::assertStringContainsString('COUNT(*) AS m0', $chart['sql']);
    }

    #[Test]
    public function anAggregateDatasetIsProjectedWithoutGroupBy(): void
    {
        $config = $this->config([
            'type' => 'bar',
            'dimension' => 'path',
            'metrics' => [['column' => 'session_id', 'aggregation' => 'none', 'label' => 'Sessions']],
        ], 'aggregate');

        $chart = $this->builder()->build($config->toArray(), $this->compiled('aggregate'), $this->quote(...));

        self::assertStringContainsString('ds.`path` AS dimension', $chart['sql']);
        self::assertStringContainsString('ds.`session_id` AS m0', $chart['sql']);
        self::assertStringNotContainsString('GROUP BY', $chart['sql']);
    }

    #[Test]
    public function aFilterValueIsQuotedAndNotConcatenatedAsSql(): void
    {
        $config = $this->config([
            'type' => 'bar',
            'dimension' => 'path',
            'metrics' => [['column' => '*', 'aggregation' => 'count', 'label' => 'Total']],
            'filters' => [
                ['column' => 'path', 'operator' => 'contains', 'value' => "a' OR 1=1 --"],
            ],
        ]);

        $chart = $this->builder()->build($config->toArray(), $this->compiled('detail'), $this->quote(...));

        self::assertStringContainsString("LIKE CONCAT('%', 'a\\' OR 1=1 --', '%')", $chart['sql']);
    }

    private function config(array $raw, string $mode = 'detail'): ChartConfig
    {
        return ChartConfig::fromArray($raw, self::COLUMNS, $mode);
    }

    private function builder(): ChartSqlBuilder
    {
        return new ChartSqlBuilder();
    }

    /** @return array{sql: string, mode: string, columns: list<array{name: string, label: string, type: string}>} */
    private function compiled(string $mode): array
    {
        return [
            'sql' => 'SELECT * FROM tracking_pageviews',
            'mode' => $mode,
            'columns' => self::COLUMNS,
        ];
    }

    private function quote(string|int|float|bool $value): string
    {
        if (is_string($value)) {
            return "'" . str_replace("'", "\\'", $value) . "'";
        }

        return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }
}
