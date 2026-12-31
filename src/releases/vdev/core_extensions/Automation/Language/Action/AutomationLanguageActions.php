<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Language\Action;

/** Enregistrement des actions d’une version du langage. */
interface AutomationLanguageActions
{
    public function register(AutomationActionDefinition $definition): void;
}
