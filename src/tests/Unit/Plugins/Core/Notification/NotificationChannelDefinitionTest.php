<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Notification;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Notification\NotificationChannelField;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Notification\NotificationChannelDefinition;
use YTassy\Tycms\Tests\Support\TestNotificationSender;

final class NotificationChannelDefinitionTest extends TestCase
{
    #[Test]
    public function nullPermissionMeansEveryone(): void
    {
        $channel = new NotificationChannelDefinition('telegram', 'Telegram', 4096);

        self::assertNull($channel->permission);
        self::assertTrue($channel->isOpenToEveryone());
    }

    #[Test]
    public function permissionIsStoredAsAFullAclName(): void
    {
        $channel = new NotificationChannelDefinition(
            'custom_hook',
            'Webhook',
            2000,
            ' plg_webhook__USE_NOTIF_WEBHOOK_CHANNEL ',
            TestNotificationSender::class,
        );

        self::assertSame('plg_webhook__USE_NOTIF_WEBHOOK_CHANNEL', $channel->permission);
        self::assertFalse($channel->isOpenToEveryone());
    }

    #[Test]
    public function malformedPermissionIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NotificationChannelDefinition('custom_hook', 'Webhook', 2000, 'USE_NOTIF_WEBHOOK_CHANNEL', TestNotificationSender::class);
    }

    #[Test]
    public function emptyPermissionIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NotificationChannelDefinition('custom_hook', 'Webhook', 2000, '', TestNotificationSender::class);
    }

    #[Test]
    public function extensionChannelRequiresASenderClass(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NotificationChannelDefinition('custom_hook', 'Webhook', 2000);
    }

    #[Test]
    public function builtInChannelCannotDeclareASenderClass(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NotificationChannelDefinition('email', 'E-mail', 65535, null, TestNotificationSender::class);
    }

    #[Test]
    public function extensionChannelStoresItsSenderClass(): void
    {
        $channel = new NotificationChannelDefinition(
            'custom_hook',
            'Webhook',
            2000,
            null,
            TestNotificationSender::class,
        );

        self::assertSame(TestNotificationSender::class, $channel->senderClass);
        self::assertNull($channel->permission);
    }

    #[Test]
    public function extensionChannelStoresItsDeclarativeFieldsAndValidator(): void
    {
        $channel = new NotificationChannelDefinition(
            'custom_hook',
            'Webhook',
            2000,
            null,
            TestNotificationSender::class,
            [new NotificationChannelField('endpoint', 'Adresse', 'url', true)],
            static function (array $config, array $secrets): void {
            },
        );

        self::assertCount(1, $channel->configFields);
        self::assertSame('endpoint', $channel->configFields[0]->name);
        self::assertNotNull($channel->validator);
    }

    #[Test]
    public function duplicateFieldNameIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NotificationChannelDefinition(
            'custom_hook',
            'Webhook',
            2000,
            null,
            TestNotificationSender::class,
            [
                new NotificationChannelField('endpoint', 'Adresse', 'url'),
                new NotificationChannelField('endpoint', 'Autre adresse', 'url'),
            ],
        );
    }

    #[Test]
    public function builtInChannelCannotDeclareAConnectionForm(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NotificationChannelDefinition(
            'email',
            'E-mail',
            65535,
            null,
            null,
            [new NotificationChannelField('endpoint', 'Adresse', 'url')],
        );
    }

    #[Test]
    public function identifierMustFitTheDatabaseColumn(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NotificationChannelDefinition(str_repeat('a', 33), 'Webhook', 2000);
    }

    #[Test]
    public function messageLengthIsBounded(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NotificationChannelDefinition('custom_hook', 'Webhook', 0, null, TestNotificationSender::class);
    }

    #[Test]
    public function labelIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NotificationChannelDefinition('custom_hook', '  ', 2000, null, TestNotificationSender::class);
    }
}
