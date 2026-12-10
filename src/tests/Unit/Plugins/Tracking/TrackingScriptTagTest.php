<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Tracking;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Tracking\Script\TrackingScriptTag;

final class TrackingScriptTagTest extends TestCase
{
    #[Test]
    public function itRendersAnExternalDeferredScriptWithEscapedData(): void
    {
        $tag = TrackingScriptTag::render([
            'session' => str_repeat('a', 64),
            'page' => 12,
            'scroll' => '100,25,50',
            'downloads' => true,
            'outbound' => false,
            'video' => true,
        ]);

        self::assertStringContainsString('src="' . ASSETS_CORE_PATH . '/plg_tracking/client.js?v=', $tag);
        self::assertStringContainsString('data-session="' . str_repeat('a', 64) . '"', $tag);
        self::assertStringContainsString('data-page="12"', $tag);
        self::assertStringContainsString('data-scroll="25,50,100"', $tag);
        self::assertStringContainsString('data-downloads="1"', $tag);
        self::assertStringContainsString('data-outbound="0"', $tag);
        self::assertStringContainsString('data-video="1"', $tag);
        self::assertStringContainsString('data-respect-dnt="1"', $tag);
        self::assertStringContainsString('data-respect-gpc="1"', $tag);
        self::assertStringContainsString('defer', $tag);
        self::assertStringEndsWith('</script>', $tag);
        self::assertStringNotContainsString('<script>', $tag);
    }


    #[Test]
    public function itCanAdvertiseThatDntAndGpcAreNotRespected(): void
    {
        $tag = TrackingScriptTag::render([
            'session' => str_repeat('c', 64),
            'page' => 4,
            'respect_dnt' => false,
            'respect_gpc' => false,
        ]);

        self::assertStringContainsString('data-respect-dnt="0"', $tag);
        self::assertStringContainsString('data-respect-gpc="0"', $tag);
    }

    #[Test]
    public function invalidSessionOrPageProducesNoTag(): void
    {
        self::assertSame('', TrackingScriptTag::render(['session' => 'short', 'page' => 1]));
        self::assertSame('', TrackingScriptTag::render(['session' => str_repeat('a', 64), 'page' => 0]));
    }

    #[Test]
    public function invalidScrollThresholdsAreDropped(): void
    {
        $tag = TrackingScriptTag::render([
            'session' => str_repeat('b', 64),
            'page' => 3,
            'scroll' => '0,101,50,abc',
        ]);

        self::assertStringContainsString('data-scroll="50"', $tag);
    }
}
