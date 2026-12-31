<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Automation\Language\LanguageRegistry;
use YTassy\Tycms\CoreExts\Automation\Language\LanguageVersion;
use YTassy\Tycms\CoreExts\Automation\Language\Registry\BuiltinFunctionCatalog;
use YTassy\Tycms\CoreExts\Automation\Language\UnsupportedLanguageVersionException;

final class LanguageRegistryTest extends TestCase
{
    #[Test]
    public function v1AndV2SelectTheCurrentCatalogAndCompiler(): void
    {
        $registry = new LanguageRegistry();

        foreach ([LanguageVersion::V1, LanguageVersion::V2] as $version) {
            self::assertInstanceOf(BuiltinFunctionCatalog::class, $registry->builtins($version));
            self::assertTrue(
                $registry->compiler($version)
                    ->compile("function main() {\n    return null;\n}")
                    ->isSuccessful(),
            );
        }
    }

    #[Test]
    public function anUnknownLanguageVersionIsRefused(): void
    {
        $this->expectException(UnsupportedLanguageVersionException::class);

        (new LanguageRegistry())->compiler(LanguageVersion::V2 + 1);
    }

    #[Test]
    public function supportedVersionsAreV1AndV2(): void
    {
        self::assertSame([LanguageVersion::V1, LanguageVersion::V2], LanguageVersion::supported());
        self::assertSame(LanguageVersion::V2, LanguageVersion::CURRENT);
        self::assertTrue(LanguageVersion::isDeprecated(LanguageVersion::V1));
        self::assertFalse(LanguageVersion::isDeprecated(LanguageVersion::V2));
    }

    #[Test]
    public function onlyTheCurrentLanguageVersionIsNotDeprecated(): void
    {
        $options = LanguageVersion::options();

        self::assertNotEmpty($options);

        foreach ($options as $option) {
            self::assertSame(
                $option['value'] === LanguageVersion::CURRENT,
                !$option['deprecated'],
            );
        }
    }
}
