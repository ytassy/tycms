<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Notification;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\Notification\CoreNotificationChannels;

final class CoreNotificationChannelsTest extends TestCase
{
    #[Test]
    public function builtInChannelsAreAllOpenAndMatchTheirServiceLimits(): void
    {
        $channels = [];

        foreach (CoreNotificationChannels::all() as $channel) {
            $channels[$channel->id] = $channel;
        }

        self::assertSame(['ui', 'email', 'telegram', 'slack', 'discord'], array_keys($channels));

        foreach ($channels as $channel) {
            self::assertNull($channel->permission, $channel->id);
            self::assertTrue($channel->isOpenToEveryone(), $channel->id);
        }

        self::assertSame(4096, $channels['telegram']->maxMessageLength);
        self::assertSame(4000, $channels['slack']->maxMessageLength);
        self::assertSame(2000, $channels['discord']->maxMessageLength);
        self::assertSame(65535, $channels['email']->maxMessageLength);
    }

    #[Test]
    public function onlyTelegramSlackAndDiscordAreUserConnections(): void
    {
        self::assertSame(['telegram', 'slack', 'discord'], CoreNotificationChannels::USER_PROVIDERS);
    }
}
