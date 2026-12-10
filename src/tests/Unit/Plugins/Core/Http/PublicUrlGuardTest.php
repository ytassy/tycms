<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Http;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\Helper\Http\PublicUrlException;
use YTassy\Tycms\CoreExts\Core\Helper\Http\PublicUrlGuard;

final class PublicUrlGuardTest extends TestCase
{
    #[Test]
    public function httpIsAcceptedOnlyWhenTheCallerAllowsIt(): void
    {
        $target = PublicUrlGuard::resolve('http://1.1.1.1/feed.ics', ['http', 'https']);

        self::assertSame('http', $target['scheme']);
        self::assertSame(80, $target['port']);
        self::assertSame('1.1.1.1', $target['address']);
    }

    #[Test]
    public function httpsIsRefusedWhenOnlyHttpIsAllowed(): void
    {
        $this->assertFailure('invalid_config', 'https://1.1.1.1/feed.ics', ['http']);
    }

    #[Test]
    public function credentialsFragmentAndLongUrlsAreRefused(): void
    {
        $this->assertFailure('invalid_config', 'https://user:pass@1.1.1.1/feed.ics');
        $this->assertFailure('invalid_config', 'https://1.1.1.1/feed.ics#part');
        $this->assertFailure(
            'invalid_config',
            'https://1.1.1.1/' . str_repeat('a', PublicUrlGuard::MAX_URL_LENGTH),
        );
    }

    #[Test]
    public function privateAndReservedAddressesAreRefused(): void
    {
        $this->assertFailure('address_refused', 'https://127.0.0.1/feed.ics');
        $this->assertFailure('address_refused', 'http://10.0.0.1/feed.ics', ['http', 'https']);
        $this->assertFailure('address_refused', 'https://169.254.169.254/latest/meta-data/');
    }

    /** @param list<string> $schemes */
    private function assertFailure(string $expectedCode, string $url, array $schemes = ['https']): void
    {
        try {
            PublicUrlGuard::assertValid($url, $schemes);
        } catch (PublicUrlException $exception) {
            self::assertSame($expectedCode, $exception->failureCode);

            return;
        }

        self::fail('URL acceptée alors qu’elle devait être refusée : ' . $url);
    }
}
