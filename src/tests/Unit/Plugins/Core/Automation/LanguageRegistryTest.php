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
    public function v1SelectsTheCurrentCatalogAndCompiler(): void
    {
        $registry = new LanguageRegistry();

        self::assertInstanceOf(BuiltinFunctionCatalog::class, $registry->builtins(LanguageVersion::V1));
        self::assertTrue(
            $registry->compiler(LanguageVersion::V1)
                ->compile("function main() {\n    return null;\n}")
                ->isSuccessful(),
        );
    }

    #[Test]
    public function anUnknownLanguageVersionIsRefused(): void
    {
        $this->expectException(UnsupportedLanguageVersionException::class);

        (new LanguageRegistry())->compiler(LanguageVersion::V1 + 1);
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
