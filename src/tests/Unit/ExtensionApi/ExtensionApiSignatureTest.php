<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\ExtensionApi;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Tests\Support\ExtensionApiSignatures;

final class ExtensionApiSignatureTest extends TestCase
{
    #[Test]
    public function publicSignaturesStayStableAgainstTheReference(): void
    {
        $reference = ExtensionApiSignatures::readReference();
        $actual = ExtensionApiSignatures::collect();
        $differences = ExtensionApiSignatures::differences($reference, $actual);

        self::assertSame(
            [],
            $differences,
            "La signature publique de l’API V1 a changé. Mettre à jour la référence avec :\n"
            . './docker/dev/php.sh tools/extension_api_signatures.php',
        );
    }
}
