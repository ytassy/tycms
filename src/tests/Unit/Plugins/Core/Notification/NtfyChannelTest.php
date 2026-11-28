<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Notification;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\NotificationException;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\NtfyChannel;

final class NtfyChannelTest extends TestCase
{
    #[Test]
    public function validTopicAndTokenAreAcceptedWithoutNetwork(): void
    {
        $channel = new NtfyChannel('https://ntfy.sh/mon-topic', 'tk_jeton_test');

        self::assertInstanceOf(NtfyChannel::class, $channel);
    }

    #[Test]
    public function plainHttpTopicIsRefused(): void
    {
        $this->expectException(NotificationException::class);

        new NtfyChannel('http://ntfy.sh/mon-topic');
    }

    #[Test]
    public function internalAddressIsRefused(): void
    {
        try {
            new NtfyChannel('https://127.0.0.1/mon-topic');
        } catch (NotificationException $exception) {
            self::assertSame('address_refused', $exception->failureCode);

            return;
        }

        self::fail('Adresse interne acceptée pour un topic ntfy.');
    }

    #[Test]
    public function tokenWithSpaceIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NtfyChannel('https://ntfy.sh/mon-topic', 'jeton avec espace');
    }
}
