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
            'dimensions' => ['visited_date'],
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

        self::assertStringContainsString('DATE(ds.`visited_date`) AS dimension_0', $chart['sql']);
        self::assertStringContainsString('COUNT(*) AS m0', $chart['sql']);
        self::assertStringContainsString('COUNT(DISTINCT ds.`session_id`) AS m1', $chart['sql']);
        self::assertStringContainsString("ds.`is_bot` = 0", $chart['sql']);
        self::assertStringContainsString('GROUP BY DATE(ds.`visited_date`)', $chart['sql']);
        self::assertStringContainsString('ORDER BY dimension_0 ASC', $chart['sql']);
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
        self::assertStringNotContainsString('AS dimension_0', $chart['sql']);
        self::assertStringContainsString('COUNT(*) AS m0', $chart['sql']);
    }

    #[Test]
    public function aRawTableSelectsAllColumnsWithoutGrouping(): void
    {
        $config = $this->config([
            'type' => 'table',
            'dimensions' => [],
            'metrics' => [],
            'filters' => [['column' => 'path', 'operator' => 'eq', 'value' => '/x']],
            'limit' => 10,
        ]);

        $chart = $this->builder()->build($config->toArray(), $this->compiled('detail'), $this->quote(...));

        self::assertStringContainsString('SELECT ds.`visited_date`, ds.`is_bot`, ds.`session_id`, ds.`path`', $chart['sql']);
        self::assertStringContainsString("ds.`path` = '/x'", $chart['sql']);
        self::assertStringNotContainsString('GROUP BY', $chart['sql']);
        self::assertSame('path', $chart['columns'][3]['key']);
    }

    #[Test]
    public function aRawTableOnlySelectsVisibleColumnsWithTheirDisplayOptions(): void
    {
        $config = $this->config([
            'type' => 'table',
            'dimensions' => [],
            'metrics' => [],
            'columns' => [
                ['name' => 'visited_date', 'visible' => false],
                ['name' => 'is_bot', 'visible' => false],
                ['name' => 'session_id', 'visible' => true, 'format' => 'percent', 'bar' => true],
                ['name' => 'path', 'visible' => true],
            ],
            'limit' => 10,
        ]);

        $chart = $this->builder()->build($config->toArray(), $this->compiled('detail'), $this->quote(...));

        self::assertStringContainsString('SELECT ds.`session_id`, ds.`path`', $chart['sql']);
        self::assertStringNotContainsString('ds.`visited_date`', $chart['sql']);
        self::assertSame(['session_id', 'path'], array_column($chart['columns'], 'key'));
        self::assertTrue($chart['columns'][0]['bar']);
        self::assertSame('percent', $chart['columns'][0]['format']);
    }

    #[Test]
    public function anAggregateDatasetIsProjectedWithoutGroupBy(): void
    {
        $config = $this->config([
            'type' => 'bar',
            'dimensions' => ['path'],
            'metrics' => [['column' => 'session_id', 'aggregation' => 'none', 'label' => 'Sessions']],
        ], 'aggregate');

        $chart = $this->builder()->build($config->toArray(), $this->compiled('aggregate'), $this->quote(...));

        self::assertStringContainsString('ds.`path` AS dimension_0', $chart['sql']);
        self::assertStringContainsString('ds.`session_id` AS m0', $chart['sql']);
        self::assertStringNotContainsString('GROUP BY', $chart['sql']);
    }

    #[Test]
    public function multipleDimensionsAreSelectedInOrderAndGroupedTogether(): void
    {
        $config = $this->config([
            'type' => 'pie',
            'dimensions' => ['is_bot', 'path'],
            'metrics' => [['column' => '*', 'aggregation' => 'count', 'label' => 'Total']],
            'limit' => 50,
        ]);

        $chart = $this->builder()->build($config->toArray(), $this->compiled('detail'), $this->quote(...));

        self::assertStringContainsString('ds.`is_bot` AS dimension_0', $chart['sql']);
        self::assertStringContainsString('ds.`path` AS dimension_1', $chart['sql']);
        self::assertStringContainsString('GROUP BY ds.`is_bot`, ds.`path`', $chart['sql']);
        self::assertSame(['dimension_0', 'dimension_1', 'm0'], array_column($chart['columns'], 'key'));
        self::assertSame(['dimension', 'dimension', 'metric'], array_column($chart['columns'], 'role'));
    }

    #[Test]
    public function aFilterValueIsQuotedAndNotConcatenatedAsSql(): void
    {
        $config = $this->config([
            'type' => 'bar',
            'dimensions' => ['path'],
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
