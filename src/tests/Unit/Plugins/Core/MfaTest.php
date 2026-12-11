<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\Mfa\BackupCodes;
use YTassy\Tycms\CoreExts\Core\Mfa\PhoneNumber;
use YTassy\Tycms\CoreExts\Core\Mfa\Sms\OvhSmsProvider;
use YTassy\Tycms\CoreExts\Core\Mfa\Sms\SmsFactorProvider;
use YTassy\Tycms\CoreExts\Core\Mfa\Sms\SmsHttpClient;
use YTassy\Tycms\CoreExts\Core\Mfa\Totp;

final class MfaTest extends TestCase
{
    #[Test]
    public function totpMatchesRfc6238Vectors(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $vectors = [
            59 => '94287082',
            1111111109 => '07081804',
            1111111111 => '14050471',
            1234567890 => '89005924',
            2000000000 => '69279037',
            20000000000 => '65353130',
        ];

        foreach ($vectors as $time => $expected) {
            self::assertSame($expected, Totp::code($secret, intdiv($time, 30), 8));
        }
    }

    #[Test]
    public function totpVerifiesTheAcceptedWindowAndReturnsTheConsumedStep(): void
    {
        $secret = Totp::generateSecret();
        $slice = intdiv(1_800_000_000, 30);
        $code = Totp::code($secret, $slice);

        self::assertSame($slice, Totp::verify($secret, $code, 1, $slice * 30));
        self::assertSame($slice - 1, Totp::verify($secret, Totp::code($secret, $slice - 1), 1, $slice * 30));
        self::assertNull(Totp::verify($secret, '000000', 0, $slice * 30));
        self::assertNull(Totp::verify($secret, 'abc', 1, $slice * 30));
    }

    #[Test]
    public function totpSecretRoundTripsAndBuildsAProvisioningUri(): void
    {
        $secret = Totp::generateSecret();
        self::assertSame($secret, Totp::base32Encode(Totp::base32Decode($secret)));
        self::assertNotSame($secret, Totp::generateSecret());

        $uri = Totp::provisioningUri($secret, 'alice@example.test', 'TyCMS');
        self::assertStringStartsWith('otpauth://totp/TyCMS:alice%40example.test?', $uri);
        self::assertStringContainsString('secret=' . $secret, $uri);
        self::assertStringContainsString('digits=6', $uri);
        self::assertStringContainsString('period=30', $uri);
    }

    #[Test]
    public function backupCodesAreNormalizedHashedAndSingleUseable(): void
    {
        $codes = BackupCodes::generate();
        self::assertCount(10, $codes);
        self::assertMatchesRegularExpression('/\A[A-Z2-9]{5}-[A-Z2-9]{5}\z/', $codes[0]);

        $normalized = BackupCodes::normalize(strtolower(str_replace('-', ' ', $codes[0])));
        self::assertSame(BackupCodes::display($normalized), $codes[0]);
        self::assertSame('', BackupCodes::normalize('IIIII-IIIII'));

        $hash = BackupCodes::hash($codes[0], 12, 'secret');
        self::assertTrue(BackupCodes::equals($hash, BackupCodes::hash($normalized, 12, 'secret')));
        self::assertFalse(BackupCodes::equals($hash, BackupCodes::hash($normalized, 13, 'secret')));
        self::assertFalse(BackupCodes::equals($hash, BackupCodes::hash($codes[1], 12, 'secret')));
    }

    #[Test]
    public function phoneNumbersRequireInternationalFormatAndAreMasked(): void
    {
        self::assertSame('+33612345678', PhoneNumber::normalize(' +33 6 12 34 56 78 '));
        self::assertNull(PhoneNumber::normalize('06 12 34 56 78'));
        self::assertNull(PhoneNumber::normalize('+33'));
        self::assertNull(PhoneNumber::normalize('+33 6 12 34 56 78 9 0 1 2 3'));
        self::assertSame('+33•••••••78', PhoneNumber::mask('+33612345678'));
    }

    #[Test]
    public function smsFactorSendsAJsonPayloadWithItsBearerToken(): void
    {
        $client = new class extends SmsHttpClient {
            public array $calls = [];

            public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 8): array
            {
                $this->calls[] = compact('method', 'url', 'headers', 'body');
                return ['status' => 200, 'body' => '{"status":0}'];
            }
        };

        $provider = new SmsFactorProvider($client);
        self::assertTrue($provider->send('+33612345678', 'Code 123456', [
            'token' => 'token-test', 'sender' => 'TyCMS',
        ]));
        self::assertSame('POST', $client->calls[0]['method']);
        self::assertSame('https://api.smsfactor.com/send', $client->calls[0]['url']);
        self::assertContains('Authorization: Bearer token-test', $client->calls[0]['headers']);
        $payload = json_decode($client->calls[0]['body'], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('33612345678', $payload['sms'][0]['to']);
        self::assertSame('Code 123456', $payload['sms'][0]['text']);
    }

    #[Test]
    public function ovhSmsSignsTheExactBodyWithTheServerTime(): void
    {
        $client = new class extends SmsHttpClient {
            public array $calls = [];

            public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 8): array
            {
                $this->calls[] = compact('method', 'url', 'headers', 'body');
                return $url === 'https://eu.api.ovh.com/1.0/auth/time'
                    ? ['status' => 200, 'body' => '1700000000']
                    : ['status' => 200, 'body' => '{}'];
            }
        };

        $provider = new OvhSmsProvider($client);
        self::assertTrue($provider->send('+33612345678', 'Code 123456', [
            'endpoint' => 'eu',
            'application_key' => 'app-key',
            'application_secret' => 'app-secret',
            'consumer_key' => 'consumer-key',
            'service' => 'sms-service',
            'sender' => 'TyCMS',
        ]));

        $post = $client->calls[1];
        $expected = '$1$' . sha1('app-secret+consumer-key+POST+https://eu.api.ovh.com/1.0/sms/sms-service/jobs+'
            . $post['body'] . '+1700000000');
        self::assertContains('X-Ovh-Application: app-key', $post['headers']);
        self::assertContains('X-Ovh-Consumer: consumer-key', $post['headers']);
        self::assertContains('X-Ovh-Timestamp: 1700000000', $post['headers']);
        self::assertContains('X-Ovh-Signature: ' . $expected, $post['headers']);
    }
}
