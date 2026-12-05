<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Tracking;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Tracking\UserAgent\UserAgentParser;

final class UserAgentParserTest extends TestCase
{
    #[Test]
    public function googlebotIsSearchBot(): void
    {
        $parsed = (new UserAgentParser('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'))->parse();

        self::assertTrue($parsed['is_bot']);
        self::assertSame('search', $parsed['bot_group']);
        self::assertSame('bot', $parsed['device_type']);
    }

    #[Test]
    public function gptBotIsAiTrainingBot(): void
    {
        $parsed = (new UserAgentParser('Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.2; +https://openai.com/gptbot'))->parse();

        self::assertTrue($parsed['is_bot']);
        self::assertSame('ai', $parsed['bot_group']);
        self::assertSame('ai_training', $parsed['bot_type']);
    }

    #[Test]
    public function chromeOnWindowsIsDesktop(): void
    {
        $parsed = (new UserAgentParser(
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) '
            . 'Chrome/131.0.0.0 Safari/537.36',
        ))->parse();

        self::assertFalse($parsed['is_bot']);
        self::assertSame('Chrome', $parsed['browser']);
        self::assertSame('131.0.0.0', $parsed['browser_version']);
        self::assertSame('Windows', $parsed['os']);
        self::assertSame('desktop', $parsed['device_type']);
    }

    #[Test]
    public function iphoneIsMobileWithSafari(): void
    {
        $parsed = (new UserAgentParser(
            'Mozilla/5.0 (iPhone; CPU iPhone OS 17_2 like Mac OS X) AppleWebKit/605.1.15 '
            . '(KHTML, like Gecko) Version/17.2 Mobile/15E148 Safari/604.1',
        ))->parse();

        self::assertSame('Safari', $parsed['browser']);
        self::assertSame('iOS', $parsed['os']);
        self::assertSame('17.2', $parsed['os_version']);
        self::assertSame('mobile', $parsed['device_type']);
        self::assertSame('Apple', $parsed['device_brand']);
    }

    #[Test]
    public function ipadIsTablet(): void
    {
        $parsed = (new UserAgentParser(
            'Mozilla/5.0 (iPad; CPU OS 17_2 like Mac OS X) AppleWebKit/605.1.15 '
            . '(KHTML, like Gecko) Version/17.2 Mobile/15E148 Safari/604.1',
        ))->parse();

        self::assertSame('tablet', $parsed['device_type']);
    }

    #[Test]
    public function androidWithoutMobileIsTablet(): void
    {
        $parsed = (new UserAgentParser(
            'Mozilla/5.0 (Linux; Android 13; SM-X700) AppleWebKit/537.36 '
            . '(KHTML, like Gecko) Chrome/119.0.0.0 Safari/537.36',
        ))->parse();

        self::assertSame('tablet', $parsed['device_type']);
        self::assertSame('Samsung', $parsed['device_brand']);
    }

    #[Test]
    public function curlIsFallbackBot(): void
    {
        $parsed = (new UserAgentParser('curl/8.5.0'))->parse();

        self::assertTrue($parsed['is_bot']);
        self::assertSame('other', $parsed['bot_group']);
    }
}
