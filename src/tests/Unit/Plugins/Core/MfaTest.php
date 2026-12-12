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
use YTassy\Tycms\CoreExts\Core\Mfa\Sms\SmsProviderException;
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
    public function smsFactorPostsTheDocumentedCampaignPayload(): void
    {
        $client = $this->smsFactorClient(200, '{"status":1,"message":"OK"}');

        $provider = new SmsFactorProvider($client);
        self::assertTrue($provider->send('+33612345678', 'Code 123456', [
            'token' => 'token-test', 'sender' => 'TyCMS',
        ]));
        self::assertSame('POST', $client->calls[0]['method']);
        self::assertSame('https://api.smsfactor.com/send', $client->calls[0]['url']);
        self::assertContains('Authorization: Bearer token-test', $client->calls[0]['headers']);
        self::assertContains('Accept: application/json', $client->calls[0]['headers']);

        $payload = json_decode($client->calls[0]['body'], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('Code 123456', $payload['sms']['message']['text']);
        self::assertSame('alert', $payload['sms']['message']['pushtype']);
        self::assertSame('TyCMS', $payload['sms']['message']['sender']);
        self::assertSame('33612345678', $payload['sms']['recipients']['gsm'][0]['value']);
    }

    #[Test]
    public function smsFactorOmitsAnEmptySender(): void
    {
        $client = $this->smsFactorClient(200, '{"status":1,"message":"OK"}');

        self::assertTrue((new SmsFactorProvider($client))->send('+33612345678', 'Code 123456', [
            'token' => 'token-test', 'sender' => '',
        ]));
        $payload = json_decode($client->calls[0]['body'], true, flags: JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('sender', $payload['sms']['message']);
    }

    #[Test]
    public function smsFactorTranslatesNegativeStatusesToStableReasons(): void
    {
        $cases = [
            -1 => 'SMS_FACTOR_AUTHENTICATION_FAILED',
            -2 => 'SMS_FACTOR_INVALID_REQUEST',
            -3 => 'SMS_FACTOR_INSUFFICIENT_CREDITS',
            -6 => 'SMS_FACTOR_INVALID_REQUEST',
            -7 => 'SMS_FACTOR_INVALID_REQUEST',
            -42 => 'SMS_FACTOR_REJECTED',
            -99 => 'SMS_FACTOR_UNKNOWN',
        ];

        foreach ($cases as $status => $reason) {
            // L'API répond 200 avec un statut applicatif négatif.
            $client = $this->smsFactorClient(200, json_encode(
                ['status' => $status, 'message' => 'Invalid Request'],
                JSON_THROW_ON_ERROR,
            ));

            try {
                (new SmsFactorProvider($client))->send('+33612345678', 'Code 123456', ['token' => 'token-test']);
                self::fail('Le statut ' . $status . ' aurait dû être refusé.');
            } catch (SmsProviderException $exception) {
                self::assertSame($reason, $exception->reason);
                self::assertSame(200, $exception->httpStatus);
                self::assertSame($status, $exception->providerStatus);
            }
        }
    }

    #[Test]
    public function smsFactorReadsTheApplicationStatusOfAnHttpError(): void
    {
        $client = $this->smsFactorClient(400, '{"status":-7,"message":"Invalid Request"}');

        try {
            (new SmsFactorProvider($client))->send('+33612345678', 'Code 123456', ['token' => 'token-test']);
            self::fail('Un corps en erreur aurait dû être refusé.');
        } catch (SmsProviderException $exception) {
            self::assertSame('SMS_FACTOR_INVALID_REQUEST', $exception->reason);
            self::assertSame(400, $exception->httpStatus);
            self::assertSame(-7, $exception->providerStatus);
        }
    }

    #[Test]
    public function smsFactorKeepsTheHttpStatusWithoutApplicationStatus(): void
    {
        $client = $this->smsFactorClient(502, 'Bad Gateway');

        try {
            (new SmsFactorProvider($client))->send('+33612345678', 'Code 123456', ['token' => 'token-test']);
            self::fail('Une réponse 502 aurait dû être refusée.');
        } catch (SmsProviderException $exception) {
            self::assertSame('SMS_FACTOR_HTTP_502', $exception->reason);
            self::assertSame(502, $exception->httpStatus);
            self::assertNull($exception->providerStatus);
        }
    }

    #[Test]
    public function smsFactorAcceptsACampaignUnderModerationWithoutRetry(): void
    {
        // -8 : le SMS part quand même ; le traiter en échec provoquerait un doublon.
        $client = $this->smsFactorClient(200, '{"status":-8,"message":"Moderation"}');

        self::assertTrue((new SmsFactorProvider($client))->send(
            '+33612345678',
            'Code 123456',
            ['token' => 'token-test'],
        ));
    }

    #[Test]
    public function smsFactorRefusesAMissingToken(): void
    {
        $client = $this->smsFactorClient(200, '{"status":1}');

        $this->expectException(SmsProviderException::class);
        (new SmsFactorProvider($client))->send('+33612345678', 'Code 123456', ['token' => '']);
    }

    private function smsFactorClient(int $status, string $body): SmsHttpClient
    {
        return new class ($status, $body) extends SmsHttpClient {
            public array $calls = [];

            public function __construct(private readonly int $status, private readonly string $body)
            {
            }

            public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 8): array
            {
                $this->calls[] = compact('method', 'url', 'headers', 'body');

                return ['status' => $this->status, 'body' => $this->body];
            }
        };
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

    #[Test]
    public function ovhSmsKeepsTheHttpStatusOfARefusedJob(): void
    {
        $client = new class extends SmsHttpClient {
            public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 8): array
            {
                return $url === 'https://eu.api.ovh.com/1.0/auth/time'
                    ? ['status' => 200, 'body' => '1700000000']
                    : ['status' => 403, 'body' => '{"message":"This service is not allowed"}'];
            }
        };

        try {
            (new OvhSmsProvider($client))->send('+33612345678', 'Code 123456', [
                'endpoint' => 'eu',
                'application_key' => 'app-key',
                'application_secret' => 'app-secret',
                'consumer_key' => 'consumer-key',
                'service' => 'sms-service',
            ]);
            self::fail('Une réponse 403 aurait dû être refusée.');
        } catch (SmsProviderException $exception) {
            self::assertSame('SMS_OVH_HTTP_403', $exception->reason);
            self::assertSame(403, $exception->httpStatus);
        }
    }
}
