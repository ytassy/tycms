<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Captcha;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\Captcha\PowProof;

/**
 * Contrat de la preuve de travail, partagé avec le Worker du navigateur.
 */
final class PowProofTest extends TestCase
{
    #[Test]
    public function itChecksWholeAndPartialLeadingZeroBits(): void
    {
        // Ce couple est aussi couvert par le test JavaScript du Worker.
        self::assertTrue(PowProof::hasLeadingZeroBits('test-challenge', '44', 8));
        self::assertSame(
            '00723b5104573a77ed6ce6a25e4b6092ce3b5d5e1a5c0d1bf9c88385b1db159f',
            hash('sha256', 'test-challenge:44'),
        );
    }

    #[Test]
    public function itRejectsAnInsufficientProofAndNegativeDifficulty(): void
    {
        self::assertFalse(PowProof::hasLeadingZeroBits('test-challenge', '0', 8));
        self::assertFalse(PowProof::hasLeadingZeroBits('test-challenge', '44', -1));
        self::assertTrue(PowProof::hasLeadingZeroBits('test-challenge', '0', 0));
    }
}
