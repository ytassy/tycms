<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Form\Question\Native\CountryCodeCatalog;

/**
 * La liste du sélecteur Vue ne doit pas diverger du catalogue serveur.
 */
final class CountryCatalogSyncTest extends TestCase
{
    #[Test]
    public function theVueCountryListMatchesTheServerCatalog(): void
    {
        $path = APP_ROOT . '/ria/src/components/features/form/countryCodes.js';
        self::assertFileExists($path);

        $source = (string) file_get_contents($path);
        self::assertSame(1, preg_match('/const CODES = `(.+?)`/s', $source, $matches));

        $vueCodes = preg_split('/\s+/', trim($matches[1])) ?: [];
        $phpCodes = CountryCodeCatalog::all();

        sort($vueCodes);
        sort($phpCodes);

        self::assertSame($phpCodes, $vueCodes);
    }
}
