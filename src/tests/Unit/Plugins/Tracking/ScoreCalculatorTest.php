<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Tracking;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Tracking\Configuration;
use YTassy\Tycms\CoreExts\Tracking\Scoring\ScoreCalculator;

final class ScoreCalculatorTest extends TestCase
{
    private ScoreCalculator $calculator;
    /** @var array<string, mixed> */
    private array $config;

    protected function setUp(): void
    {
        $this->calculator = new ScoreCalculator();
        $this->config = Configuration::defaults();
        $this->config['score_source_points'] = array_fill_keys(Configuration::SOURCES, 0);
        $this->config['score_country_points'] = [];
        $this->config['score_no_referrer_exempt'] = [];
    }

    #[Test]
    public function singlePageWithoutTimeIsPenalized(): void
    {
        $result = $this->calculator->calculate($this->config, [
            'page_count' => 1,
            'duration_sec' => 0,
            'elapsed_sec' => 0,
            'traffic_source' => 'unknown',
            'country_code' => '',
            'referrer_host' => 'example.com',
            'is_bot' => false,
        ]);

        self::assertSame(20, $result['score']);
        self::assertSame(-30, $result['details']['single_page_zero']);
    }

    #[Test]
    public function engagedVisitReceivesBonuses(): void
    {
        $this->config['score_country_points'] = ['FR' => 15];
        $this->config['score_source_points'] = ['organic' => 10] + $this->config['score_source_points'];

        $result = $this->calculator->calculate($this->config, [
            'page_count' => 2,
            'duration_sec' => 30,
            'elapsed_sec' => 60,
            'traffic_source' => 'organic',
            'country_code' => 'FR',
            'referrer_host' => 'www.google.com',
            'is_bot' => false,
        ]);

        // 50 base + 10 durée + 10 pages + 10 source + 15 pays.
        self::assertSame(95, $result['score']);
        self::assertSame(10, $result['details']['duration']);
        self::assertSame(15, $result['details']['country']);
    }

    #[Test]
    public function botUsesItsOwnScore(): void
    {
        $this->config['score_bot'] = 7;

        $result = $this->calculator->calculate($this->config, [
            'page_count' => 1,
            'duration_sec' => 0,
            'elapsed_sec' => 0,
            'traffic_source' => 'unknown',
            'country_code' => '',
            'referrer_host' => '',
            'is_bot' => true,
        ]);

        self::assertSame(7, $result['score']);
        self::assertSame(['bot' => 7], $result['details']);
    }

    #[Test]
    public function burstRulesAreClampedAtZero(): void
    {
        $result = $this->calculator->calculate($this->config, [
            'page_count' => 10,
            'duration_sec' => 0,
            'elapsed_sec' => 9,
            'traffic_source' => 'unknown',
            'country_code' => '',
            'referrer_host' => '',
            'is_bot' => false,
        ]);

        self::assertSame(0, $result['score']);
        self::assertArrayHasKey('burst', $result['details']);
    }

    #[Test]
    public function conditionalRuleAddsPointsWhenAllConditionsMatch(): void
    {
        $this->config['score_rules'] = [[
            'if' => [
                'country_code' => ['in' => ['BE']],
                'page_count' => ['lte' => 1],
                'duration_sec' => ['lt' => 15],
            ],
            'points' => -15,
            'label' => 'BE court',
        ]];

        $result = $this->calculator->calculate($this->config, [
            'page_count' => 1,
            'duration_sec' => 10,
            'elapsed_sec' => 10,
            'traffic_source' => 'direct',
            'country_code' => 'BE',
            'referrer_host' => 'example.com',
            'is_bot' => false,
        ]);

        // 50 base, pas de pénalité page courte (10 >= 5), règle -15.
        self::assertSame(35, $result['score']);
        self::assertSame(-15, $result['details']['rules']['BE court']);
    }

    #[Test]
    public function conditionalRuleDoesNotMatchWhenOneConditionFails(): void
    {
        $this->config['score_rules'] = [[
            'if' => ['country_code' => ['in' => ['BE']]],
            'points' => -15,
            'label' => 'BE',
        ]];

        $result = $this->calculator->calculate($this->config, [
            'page_count' => 1,
            'duration_sec' => 0,
            'elapsed_sec' => 0,
            'traffic_source' => 'direct',
            'country_code' => 'FR',
            'referrer_host' => 'example.com',
            'is_bot' => false,
        ]);

        self::assertSame(20, $result['score']);
        self::assertArrayNotHasKey('rules', $result['details']);
    }

    #[Test]
    public function scoreCannotExceedOneHundred(): void
    {
        $this->config['score_country_points'] = ['FR' => 100];
        $this->config['score_source_points'] = ['organic' => 100];

        $result = $this->calculator->calculate($this->config, [
            'page_count' => 4,
            'duration_sec' => 120,
            'elapsed_sec' => 180,
            'traffic_source' => 'organic',
            'country_code' => 'FR',
            'referrer_host' => 'www.google.com',
            'is_bot' => false,
        ]);

        self::assertSame(100, $result['score']);
    }
}
