<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\DataViz;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\DataViz\Chart\ChartConfig;

final class ChartConfigTest extends TestCase
{
    /** @var list<array{name: string, label: string, type: string}> */
    private const COLUMNS = [
        ['name' => 'visited_date', 'label' => 'Jour', 'type' => 'date'],
        ['name' => 'is_bot', 'label' => 'Robot', 'type' => 'boolean'],
        ['name' => 'session_id', 'label' => 'Session', 'type' => 'number'],
        ['name' => 'page_count', 'label' => 'Pages', 'type' => 'number'],
        ['name' => 'path', 'label' => 'Chemin', 'type' => 'string'],
    ];

    #[Test]
    public function aValidLineChartIsNormalized(): void
    {
        $config = ChartConfig::fromArray([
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
            'sort' => ['metric' => 1, 'direction' => 'desc'],
            'limit' => 50,
            'options' => ['stacked' => true],
        ], self::COLUMNS, 'detail');

        $data = $config->toArray();

        self::assertSame('line', $data['type']);
        self::assertSame('day', $data['date_granularity']);
        self::assertCount(2, $data['metrics']);
        self::assertSame(50, $data['limit']);
        self::assertTrue($data['options']['stacked']);
    }

    #[Test]
    public function aNumberChartRequiresNoDimensionAndOneMetric(): void
    {
        $config = ChartConfig::fromArray([
            'type' => 'number',
            'metrics' => [['column' => '*', 'aggregation' => 'count', 'label' => 'Visites']],
        ], self::COLUMNS, 'detail');

        self::assertNull($config->toArray()['dimension']);

        $this->expectException(InvalidArgumentException::class);
        ChartConfig::fromArray([
            'type' => 'number',
            'dimension' => 'visited_date',
            'metrics' => [['column' => '*', 'aggregation' => 'count', 'label' => 'Visites']],
        ], self::COLUMNS, 'detail');
    }

    #[Test]
    public function anUnknownDimensionIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ChartConfig::fromArray([
            'type' => 'bar',
            'dimension' => 'unknown',
            'metrics' => [['column' => '*', 'aggregation' => 'count', 'label' => 'Total']],
        ], self::COLUMNS, 'detail');
    }

    #[Test]
    public function sumAndAverageRequireANumericColumn(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ChartConfig::fromArray([
            'type' => 'bar',
            'dimension' => 'path',
            'metrics' => [['column' => 'path', 'aggregation' => 'sum', 'label' => 'Total']],
        ], self::COLUMNS, 'detail');
    }

    #[Test]
    public function anAggregateDatasetRefusesReaggregation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ChartConfig::fromArray([
            'type' => 'bar',
            'dimension' => 'path',
            'metrics' => [['column' => 'page_count', 'aggregation' => 'sum', 'label' => 'Total']],
        ], self::COLUMNS, 'aggregate');
    }

    #[Test]
    public function anInvalidFilterOperatorIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ChartConfig::fromArray([
            'type' => 'bar',
            'dimension' => 'path',
            'metrics' => [['column' => '*', 'aggregation' => 'count', 'label' => 'Total']],
            'filters' => [['column' => 'path', 'operator' => 'drop', 'value' => 'x']],
        ], self::COLUMNS, 'detail');
    }

    #[Test]
    public function aTableCanBeRawWithoutDimensionOrMetrics(): void
    {
        $config = ChartConfig::fromArray([
            'type' => 'table',
            'dimension' => null,
            'metrics' => [],
            'filters' => [['column' => 'path', 'operator' => 'eq', 'value' => '/x']],
            'limit' => 20,
        ], self::COLUMNS, 'detail');

        $data = $config->toArray();

        self::assertTrue($data['raw']);
        self::assertNull($data['dimension']);
        self::assertSame([], $data['metrics']);
        self::assertCount(5, $data['columns']);
        self::assertTrue($data['columns'][0]['visible']);
    }

    #[Test]
    public function rawTableColumnsKeepTheirDisplayOptions(): void
    {
        $config = ChartConfig::fromArray([
            'type' => 'table',
            'dimension' => null,
            'metrics' => [],
            'columns' => [
                ['name' => 'path', 'visible' => false],
                [
                    'name' => 'page_count',
                    'visible' => true,
                    'align' => 'right',
                    'format' => 'percent',
                    'decimals' => 1,
                    'suffix' => '%',
                    'bar' => true,
                    'bar_max' => 100,
                ],
            ],
        ], self::COLUMNS, 'detail');

        $columns = $config->toArray()['columns'];

        self::assertFalse($columns[0]['visible']);
        self::assertSame('right', $columns[1]['align']);
        self::assertSame('percent', $columns[1]['format']);
        self::assertSame(1, $columns[1]['decimals']);
        self::assertSame('%', $columns[1]['suffix']);
        self::assertTrue($columns[1]['bar']);
        self::assertSame(100.0, $columns[1]['bar_max']);
    }

    #[Test]
    public function aRawTableMustKeepAtLeastOneVisibleColumn(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ChartConfig::fromArray([
            'type' => 'table',
            'dimension' => null,
            'metrics' => [],
            'columns' => [
                ['name' => 'visited_date', 'visible' => false],
                ['name' => 'is_bot', 'visible' => false],
                ['name' => 'session_id', 'visible' => false],
                ['name' => 'page_count', 'visible' => false],
                ['name' => 'path', 'visible' => false],
            ],
        ], self::COLUMNS, 'detail');
    }

    #[Test]
    public function anIncompatibleColumnFormatIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ChartConfig::fromArray([
            'type' => 'table',
            'dimension' => null,
            'metrics' => [],
            'columns' => [['name' => 'path', 'format' => 'number']],
        ], self::COLUMNS, 'detail');
    }

    #[Test]
    public function aRawTableRefusesMetrics(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ChartConfig::fromArray([
            'type' => 'table',
            'dimension' => null,
            'metrics' => [['column' => '*', 'aggregation' => 'count', 'label' => 'Total']],
        ], self::COLUMNS, 'detail');
    }

    #[Test]
    public function aPieChartRequiresExactlyOneMetric(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ChartConfig::fromArray([
            'type' => 'pie',
            'dimension' => 'path',
            'metrics' => [
                ['column' => '*', 'aggregation' => 'count', 'label' => 'Total'],
                ['column' => 'session_id', 'aggregation' => 'count_distinct', 'label' => 'Sessions'],
            ],
        ], self::COLUMNS, 'detail');
    }
}
