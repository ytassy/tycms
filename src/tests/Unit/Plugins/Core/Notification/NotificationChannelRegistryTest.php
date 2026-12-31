<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Notification;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Notification\NotificationChannelDefinition;
use YTassy\Tycms\CoreExts\Core\Notification\NotificationChannelRegistry;
use YTassy\Tycms\Exceptions\TechException;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class NotificationChannelRegistryTest extends FrameworkTestCase
{
    #[Test]
    public function channelIsIndexedWithItsOwner(): void
    {
        $registry = new NotificationChannelRegistry($this->createApplication());
        $registry->withOwner('plg_core', function () use ($registry): void {
            $registry->register($this->channel());
        });

        self::assertTrue($registry->has('custom_hook'));
        self::assertSame('plg_core', $registry->ownerOf('custom_hook'));
        self::assertSame(2000, $registry->get('custom_hook')?->maxMessageLength);
    }

    #[Test]
    public function duplicateChannelIsRefused(): void
    {
        $registry = new NotificationChannelRegistry($this->createApplication());
        $registry->withOwner('plg_core', fn () => $registry->register($this->channel()));

        $this->expectException(TechException::class);
        $this->expectExceptionMessageMatches('/plg_core.*plg_webhook/');

        $registry->withOwner('plg_webhook', fn () => $registry->register($this->channel()));
    }

    #[Test]
    public function builtInIdentifierIsReservedToCore(): void
    {
        $registry = new NotificationChannelRegistry($this->createApplication());

        $this->expectException(TechException::class);
        $this->expectExceptionMessageMatches('/réservé à Core/');

        $registry->withOwner('plg_webhook', fn () => $registry->register(
            new NotificationChannelDefinition('email', 'Email', 65535),
        ));
    }

    #[Test]
    public function coreCanDeclareItsBuiltInChannels(): void
    {
        $registry = new NotificationChannelRegistry($this->createApplication());
        $registry->withOwner('plg_core', fn () => $registry->register(
            new NotificationChannelDefinition('email', 'Email', 65535),
        ));

        self::assertTrue($registry->has('email'));
        self::assertSame('plg_core', $registry->ownerOf('email'));
    }

    private function channel(): NotificationChannelDefinition
    {
        return new NotificationChannelDefinition(
            'custom_hook',
            'Webhook',
            2000,
            'plg_webhook__USE_NOTIF_WEBHOOK_CHANNEL',
            \YTassy\Tycms\Tests\Support\TestNotificationSender::class,
        );
    }

    #[Test]
    public function ntfyAndWebhookIdentifiersAreReservedToCore(): void
    {
        foreach (['ntfy', 'webhook'] as $id) {
            $registry = new NotificationChannelRegistry($this->createApplication());

            try {
                $registry->withOwner('plg_webhook', fn () => $registry->register(
                    new NotificationChannelDefinition($id, 'Canal', 2000),
                ));
            } catch (TechException $exception) {
                self::assertStringContainsString('réservé à Core', $exception->getMessage());

                continue;
            }

            self::fail(sprintf('L’identifiant « %s » a été revendiqué par une extension.', $id));
        }
    }
}
