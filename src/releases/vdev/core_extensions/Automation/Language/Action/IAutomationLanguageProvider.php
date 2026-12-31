<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Language\Action;

/** Fournisseur d'actions pour une version du langage de scénarios. */
interface IAutomationLanguageProvider
{
    public function coreOnRegisterLanguageActions(
        int $languageVersion,
        AutomationLanguageActions $actions,
    ): void;
}
