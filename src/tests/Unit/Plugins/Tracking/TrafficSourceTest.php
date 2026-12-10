<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Tracking;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Tracking\Traffic\TrafficSource;

final class TrafficSourceTest extends TestCase
{
    #[Test]
    public function noReferrerIsDirect(): void
    {
        $result = (new TrafficSource('', 'example.com', []))->analyze();

        self::assertSame('direct', $result['traffic_source']);
        self::assertSame('', $result['referrer_host']);
    }

    #[Test]
    public function googleReferrerIsOrganic(): void
    {
        $result = (new TrafficSource('https://www.google.fr/search?q=tycms', 'example.com', []))->analyze();

        self::assertSame('organic', $result['traffic_source']);
        self::assertSame('google', $result['search_engine']);
        self::assertSame('www.google.fr', $result['referrer_host']);
    }

    #[Test]
    public function gclidIsPaidGoogle(): void
    {
        $result = (new TrafficSource('', 'example.com', ['gclid' => 'abc']))->analyze();

        self::assertSame('paid', $result['traffic_source']);
        self::assertSame('google', $result['search_engine']);
    }

    #[Test]
    public function facebookReferrerIsSocial(): void
    {
        $result = (new TrafficSource('https://l.facebook.com/l.php?u=x', 'example.com', []))->analyze();

        self::assertSame('social', $result['traffic_source']);
        self::assertSame('facebook', $result['social_network']);
    }

    #[Test]
    public function emailMediumWins(): void
    {
        $result = (new TrafficSource('', 'example.com', ['utm_medium' => ' newsletter ']))->analyze();

        self::assertSame('email', $result['traffic_source']);
        self::assertSame('newsletter', $result['utm_medium']);
    }

    #[Test]
    public function sameHostIsInternal(): void
    {
        $result = (new TrafficSource('https://example.com/other', 'example.com', []))->analyze();

        self::assertSame('internal', $result['traffic_source']);
    }

    #[Test]
    public function subdomainIsInternal(): void
    {
        $result = (new TrafficSource('https://blog.example.com/post', 'example.com', []))->analyze();

        self::assertSame('internal', $result['traffic_source']);
    }

    #[Test]
    public function lookalikeHostIsNotInternal(): void
    {
        $result = (new TrafficSource('https://evil-example.com/post', 'example.com', []))->analyze();

        self::assertSame('referral', $result['traffic_source']);
    }

    #[Test]
    public function utmValuesAreTrimmed(): void
    {
        $result = (new TrafficSource('', 'example.com', [
            'utm_source' => '  newsletter  ',
            'utm_campaign' => '  printemps ',
        ]))->analyze();

        self::assertSame('newsletter', $result['utm_source']);
        self::assertSame('printemps', $result['utm_campaign']);
    }
}
