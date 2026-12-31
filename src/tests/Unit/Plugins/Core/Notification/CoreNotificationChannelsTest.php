<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Notification;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\Notification\CoreNotificationChannels;

final class CoreNotificationChannelsTest extends TestCase
{
    #[Test]
    public function builtInChannelsMatchTheirServiceLimits(): void
    {
        $channels = [];

        foreach (CoreNotificationChannels::all() as $channel) {
            $channels[$channel->id] = $channel;
        }

        self::assertSame(
            ['ui', 'email', 'telegram', 'slack', 'discord', 'ntfy', 'webhook'],
            array_keys($channels),
        );

        self::assertSame(4096, $channels['telegram']->maxMessageLength);
        self::assertSame(4000, $channels['slack']->maxMessageLength);
        self::assertSame(2000, $channels['discord']->maxMessageLength);
        self::assertSame(4096, $channels['ntfy']->maxMessageLength);
        self::assertSame(65535, $channels['email']->maxMessageLength);
        self::assertSame(65535, $channels['webhook']->maxMessageLength);
    }

    #[Test]
    public function onlyTheGenericWebhookCarriesAPermission(): void
    {
        $channels = [];

        foreach (CoreNotificationChannels::all() as $channel) {
            $channels[$channel->id] = $channel;
        }

        self::assertSame(
            Permissions::NOTIFICATION_CHANNEL_WEBHOOK,
            $channels['webhook']->permission,
        );
        self::assertFalse($channels['webhook']->isOpenToEveryone());

        foreach (['ui', 'email', 'telegram', 'slack', 'discord', 'ntfy'] as $id) {
            self::assertNull($channels[$id]->permission, $id);
            self::assertTrue($channels[$id]->isOpenToEveryone(), $id);
        }
    }

    #[Test]
    public function telegramSlackDiscordNtfyAndWebhookAreUserConnections(): void
    {
        self::assertSame(
            ['telegram', 'slack', 'discord', 'ntfy', 'webhook'],
            CoreNotificationChannels::USER_PROVIDERS,
        );
    }
}
