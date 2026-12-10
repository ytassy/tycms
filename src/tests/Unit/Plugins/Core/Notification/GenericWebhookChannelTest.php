<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Notification;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\GenericWebhookChannel;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\NotificationException;

final class GenericWebhookChannelTest extends TestCase
{
    #[Test]
    public function postWithoutBodyIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GenericWebhookChannel('https://exemple.test/hook', 'post', 'json', '');
    }

    #[Test]
    public function unknownMethodIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GenericWebhookChannel('https://exemple.test/hook', 'put', 'json', '{"msg": "@@TEXT@@"}');
    }

    #[Test]
    public function unknownPlaceholderIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GenericWebhookChannel('https://exemple.test/hook', 'post', 'json', '{"msg": "@@TXET@@"}');
    }

    #[Test]
    public function internalEndpointIsRefused(): void
    {
        try {
            new GenericWebhookChannel(
                'https://127.0.0.1/hook?text=@@TEXT@@',
                'get',
                'json',
                '',
            );
        } catch (NotificationException $exception) {
            self::assertSame('address_refused', $exception->failureCode);

            return;
        }

        self::fail('Adresse interne acceptée pour un webhook générique.');
    }

    #[Test]
    public function getWithoutBodyIsAccepted(): void
    {
        $channel = new GenericWebhookChannel(
            'https://exemple.test/hook?text=@@TEXT@@',
            'get',
            'json',
            '',
        );

        self::assertInstanceOf(GenericWebhookChannel::class, $channel);
    }

    #[Test]
    public function malformedRenderedJsonFailsBeforeAnyRequest(): void
    {
        $channel = new GenericWebhookChannel(
            'https://exemple.test/hook',
            'post',
            'json',
            '{"msg": "@@TEXT@@"',
        );

        try {
            $channel->send('Titre', 'Corps');
        } catch (NotificationException $exception) {
            self::assertSame('invalid_template', $exception->failureCode);

            return;
        }

        self::fail('Un corps JSON invalide a été envoyé.');
    }
}
