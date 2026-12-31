<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1;

/** Enregistrement des déclencheurs fournis par une extension. */
interface AutomationTriggers
{
    public function register(AutomationTriggerDefinition $definition): void;
}
