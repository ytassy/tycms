<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Runtime\FormRuntimeException;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Runtime\FormSubmissionToken;

final class FormSubmissionTokenTest extends TestCase
{
    private const SECRET = 'integration-only-secret';

    #[Test]
    public function aTokenRoundTripsAndKeepsItsClaims(): void
    {
        $token = $this->service()->issue($this->claims(), 3_600);
        $decoded = $this->service()->verify($token);

        self::assertSame(FormSubmissionToken::VERSION, $decoded['v']);
        self::assertSame(2, $decoded['form_id']);
        self::assertSame(7, $decoded['version_id']);
        self::assertSame('plg_form', $decoded['owner_extension']);
        self::assertSame('page-component', $decoded['owner_type']);
        self::assertSame('page:1;node:abc', $decoded['owner_id']);
        self::assertGreaterThan(time(), $decoded['exp']);
    }

    #[Test]
    public function aTamperedTokenIsRefused(): void
    {
        $token = $this->service()->issue($this->claims());
        $tampered = substr($token, 0, -1) . (str_ends_with($token, 'A') ? 'B' : 'A');

        try {
            $this->service()->verify($tampered);
            self::fail('Jeton falsifié accepté.');
        } catch (FormRuntimeException $exception) {
            self::assertSame('invalid_token', $exception->errorCode);
        }
    }

    #[Test]
    public function anExpiredTokenIsRefused(): void
    {
        $token = $this->service()->issue($this->claims(), 1);
        sleep(2);

        try {
            $this->service()->verify($token);
            self::fail('Jeton expiré accepté.');
        } catch (FormRuntimeException $exception) {
            self::assertSame('expired_token', $exception->errorCode);
        }
    }

    #[Test]
    public function theHashIsStableAndTheFingerprintHidesTheSessionSecret(): void
    {
        $token = $this->service()->issue($this->claims());

        self::assertSame(hash('sha256', $token), $this->service()->hash($token));

        $fingerprint = $this->service()->sessionFingerprint('session-secret');
        self::assertSame($fingerprint, $this->service()->sessionFingerprint('session-secret'));
        self::assertNotSame($fingerprint, $this->service()->sessionFingerprint('autre-session'));
        self::assertStringNotContainsString('session-secret', $fingerprint);
    }

    /** @return array{form_id: int, version_id: int, owner_extension: string, owner_type: string, owner_id: string, session_fingerprint: string} */
    private function claims(): array
    {
        return [
            'form_id' => 2,
            'version_id' => 7,
            'owner_extension' => 'plg_form',
            'owner_type' => 'page-component',
            'owner_id' => 'page:1;node:abc',
            'session_fingerprint' => $this->service()->sessionFingerprint('session-secret'),
        ];
    }

    private function service(): FormSubmissionToken
    {
        return new FormSubmissionToken(self::SECRET);
    }
}
