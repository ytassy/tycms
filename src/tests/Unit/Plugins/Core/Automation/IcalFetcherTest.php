<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Core\Automation\Support\Ical\IcalException;
use YTassy\Tycms\CoreExts\Core\Automation\Support\Ical\IcalFetcher;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class IcalFetcherTest extends FrameworkTestCase
{
    #[Test]
    public function webcalIsNormalizedToHttps(): void
    {
        self::assertSame(
            'https://calendar.google.com/calendar/ical/exemple/basic.ics',
            IcalFetcher::normalizeUrl('  webcal://calendar.google.com/calendar/ical/exemple/basic.ics  '),
        );
        self::assertSame(
            'https://calendar.google.com/cal.ics',
            IcalFetcher::normalizeUrl('WEBCAL://calendar.google.com/cal.ics'),
        );
    }

    #[Test]
    public function httpAndHttpsUrlsAreKeptAsIs(): void
    {
        self::assertSame('https://example.test/cal.ics', IcalFetcher::normalizeUrl('https://example.test/cal.ics'));
        self::assertSame('http://example.test/cal.ics', IcalFetcher::normalizeUrl('http://example.test/cal.ics'));
    }

    #[Test]
    public function internalDestinationIsRefusedBeforeAnyRequest(): void
    {
        $fetcher = new IcalFetcher($this->createApplication());

        $this->assertFailure('address_refused', $fetcher, 'http://127.0.0.1/cal.ics');
        // webcal:// est normalisé avant la garde : l'adresse interne reste refusée.
        $this->assertFailure('address_refused', $fetcher, 'webcal://127.0.0.1/cal.ics');
    }

    #[Test]
    public function unsupportedSchemeIsRefused(): void
    {
        $fetcher = new IcalFetcher($this->createApplication());

        $this->assertFailure('invalid_config', $fetcher, 'ftp://example.test/cal.ics');
    }

    private function assertFailure(string $expectedCode, IcalFetcher $fetcher, string $url): void
    {
        try {
            $fetcher->fetch($url);
        } catch (IcalException $exception) {
            self::assertSame($expectedCode, $exception->failureCode);

            return;
        }

        self::fail('URL acceptée alors qu’elle devait être refusée : ' . $url);
    }
}
