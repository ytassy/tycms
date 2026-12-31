<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Language;

use YTassy\Tycms\CoreExts\Automation\Language\Registry\BuiltinFunctionCatalog;
use YTassy\Tycms\CoreExts\Automation\Language\Registry\FunctionCatalog;

/** Sélectionne l’implémentation d’une version du langage de scénarios. */
final class LanguageRegistry
{
    public function builtins(int $languageVersion): BuiltinFunctionCatalog
    {
        return match ($languageVersion) {
            LanguageVersion::V1, LanguageVersion::V2 => BuiltinFunctionCatalog::create(),
            default => throw new UnsupportedLanguageVersionException($languageVersion),
        };
    }

    public function compiler(
        int $languageVersion,
        ?FunctionCatalog $catalog = null,
        ?Limits $limits = null,
    ): ScenarioCompiler {
        return match ($languageVersion) {
            LanguageVersion::V1, LanguageVersion::V2 => new ScenarioCompiler($catalog, $limits),
            default => throw new UnsupportedLanguageVersionException($languageVersion),
        };
    }
}
