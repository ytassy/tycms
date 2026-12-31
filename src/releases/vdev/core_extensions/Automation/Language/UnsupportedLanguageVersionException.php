<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Language;

final class UnsupportedLanguageVersionException extends \RuntimeException
{
    public function __construct(public readonly int $languageVersion)
    {
        parent::__construct('Version de langage non supportée : ' . $languageVersion);
    }
}
