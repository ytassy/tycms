<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Tracking;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Tracking\Privacy\IpAnonymizer;

final class IpAnonymizerTest extends TestCase
{
    #[Test]
    public function ipv4KeepsThreeOctets(): void
    {
        self::assertSame('203.0.113.0', (new IpAnonymizer())->anonymize('203.0.113.42', true));
    }

    #[Test]
    public function ipv6KeepsFortyEightBits(): void
    {
        self::assertSame(
            '2001:db8:abcd::',
            (new IpAnonymizer())->anonymize('2001:db8:abcd:1234:5678:90ab:cdef:1234', true),
        );
    }

    #[Test]
    public function disabledAnonymizationKeepsFullAddress(): void
    {
        self::assertSame('203.0.113.42', (new IpAnonymizer())->anonymize('203.0.113.42', false));
    }

    #[Test]
    public function invalidAddressReturnsNull(): void
    {
        self::assertNull((new IpAnonymizer())->anonymize('not-an-ip', true));
        self::assertNull((new IpAnonymizer())->anonymize('', true));
    }
}
