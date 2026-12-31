<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1;

interface IAutomationProvider
{
    public function coreOnRegisterAutomationTriggers(AutomationTriggers $triggers): void;
}
