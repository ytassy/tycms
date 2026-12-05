<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\DataViz;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\DataViz\Dashboard\DashboardConfig;

final class DashboardConfigTest extends TestCase
{
    /** @var array<int, array{title: string, parameters: list<array<string, mixed>>}> */
    private const CHARTS = [
        12 => [
            'title' => 'Visites par jour',
            'parameters' => [
                ['name' => 'date_begin', 'label' => 'Du', 'type' => 'date'],
                ['name' => 'is_bot', 'label' => 'Robots', 'type' => 'boolean'],
            ],
        ],
    ];

    #[Test]
    public function aValidDashboardNormalizesTabsParametersAndWidgets(): void
    {
        $config = DashboardConfig::fromArray([
            'tabs' => [['id' => 'main', 'title' => 'Vue d’ensemble']],
            'parameters' => [
                ['name' => 'date_begin', 'label' => 'Du', 'type' => 'date'],
                ['name' => 'bots', 'label' => 'Robots', 'type' => 'boolean'],
            ],
            'widgets' => [[
                'id' => 'w1',
                'chart_id' => 12,
                'tab_id' => 'main',
                'width' => 7,
                'bindings' => ['date_begin' => 'date_begin', 'is_bot' => 'bots'],
            ]],
        ], self::CHARTS);

        $data = $config->toArray();

        self::assertSame('main', $data['tabs'][0]['id']);
        self::assertCount(2, $data['parameters']);
        self::assertSame(7, $data['widgets'][0]['width']);
        self::assertSame('Visites par jour', $data['widgets'][0]['title']);
        self::assertSame('bots', $data['widgets'][0]['bindings']['is_bot']);
    }

    #[Test]
    public function aWidgetWidthMustStayBetweenOneAndTwelve(): void
    {
        foreach ([0, 13] as $width) {
            try {
                DashboardConfig::fromArray([
                    'tabs' => [['id' => 'main', 'title' => 'Vue']],
                    'widgets' => [['chart_id' => 12, 'tab_id' => 'main', 'width' => $width]],
                ], self::CHARTS);

                self::fail('Largeur acceptée : ' . $width);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    #[Test]
    public function anUnknownChartIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DashboardConfig::fromArray([
            'tabs' => [['id' => 'main', 'title' => 'Vue']],
            'widgets' => [['chart_id' => 99, 'tab_id' => 'main']],
        ], self::CHARTS);
    }

    #[Test]
    public function anUnknownWidgetTabIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DashboardConfig::fromArray([
            'tabs' => [['id' => 'main', 'title' => 'Vue']],
            'widgets' => [['chart_id' => 12, 'tab_id' => 'other']],
        ], self::CHARTS);
    }

    #[Test]
    public function anUnknownDatasetParameterCannotBeMapped(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DashboardConfig::fromArray([
            'tabs' => [['id' => 'main', 'title' => 'Vue']],
            'parameters' => [['name' => 'date_begin', 'label' => 'Du', 'type' => 'date']],
            'widgets' => [[
                'chart_id' => 12,
                'tab_id' => 'main',
                'bindings' => ['unknown' => 'date_begin'],
            ]],
        ], self::CHARTS);
    }

    #[Test]
    public function incompatibleBindingTypesAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DashboardConfig::fromArray([
            'tabs' => [['id' => 'main', 'title' => 'Vue']],
            'parameters' => [['name' => 'bots', 'label' => 'Robots', 'type' => 'boolean']],
            'widgets' => [[
                'chart_id' => 12,
                'tab_id' => 'main',
                'bindings' => ['date_begin' => 'bots'],
            ]],
        ], self::CHARTS);
    }

    #[Test]
    public function theSpaceParameterCannotBeMapped(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DashboardConfig::fromArray([
            'tabs' => [['id' => 'main', 'title' => 'Vue']],
            'parameters' => [['name' => 'space_id', 'label' => 'Space', 'type' => 'number']],
            'widgets' => [['chart_id' => 12, 'tab_id' => 'main']],
        ], self::CHARTS);
    }
}
