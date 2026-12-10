<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Notification;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\NotificationException;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\WebhookUrlGuard;

final class WebhookUrlGuardTest extends TestCase
{
    #[Test]
    public function publicHttpsUrlIsAcceptedAndResolved(): void
    {
        $target = WebhookUrlGuard::resolve('https://1.1.1.1/hook?text=exemple');

        self::assertSame('1.1.1.1', $target['host']);
        self::assertSame(443, $target['port']);
        self::assertSame('1.1.1.1', $target['address']);
    }

    #[Test]
    public function explicitPortIsKept(): void
    {
        $target = WebhookUrlGuard::resolve('https://1.1.1.1:8443/hook');

        self::assertSame(8443, $target['port']);
    }

    #[Test]
    public function plainHttpIsRefused(): void
    {
        $this->assertFailure('invalid_config', 'http://1.1.1.1/hook');
    }

    #[Test]
    public function urlWithCredentialsIsRefused(): void
    {
        $this->assertFailure('invalid_config', 'https://user:pass@1.1.1.1/hook');
    }

    #[Test]
    public function urlWithFragmentIsRefused(): void
    {
        $this->assertFailure('invalid_config', 'https://1.1.1.1/hook#fragment');
    }

    #[Test]
    public function tooLongUrlIsRefused(): void
    {
        $this->assertFailure(
            'invalid_config',
            'https://1.1.1.1/' . str_repeat('a', WebhookUrlGuard::MAX_URL_LENGTH),
        );
    }

    #[Test]
    public function loopbackAndPrivateAddressesAreRefused(): void
    {
        $this->assertFailure('address_refused', 'https://127.0.0.1/hook');
        $this->assertFailure('address_refused', 'https://10.0.0.1/hook');
        $this->assertFailure('address_refused', 'https://192.168.1.10/hook');
        // Adresse des métadonnées cloud : la cible classique d'un SSRF.
        $this->assertFailure('address_refused', 'https://169.254.169.254/latest/meta-data/');
    }

    private function assertFailure(string $expectedCode, string $url): void
    {
        try {
            WebhookUrlGuard::assertValid($url);
        } catch (NotificationException $exception) {
            self::assertSame($expectedCode, $exception->failureCode);

            return;
        }

        self::fail('URL acceptée alors qu’elle devait être refusée : ' . $url);
    }
}
