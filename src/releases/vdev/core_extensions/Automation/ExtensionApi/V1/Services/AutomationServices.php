<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\Services;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationEventBuffer;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationNotifications;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationRunner;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationScenarios;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationTrigger;

/** Point d'entrée des services d'automatisation fournis aux extensions hôtes. */
interface AutomationServices
{
    public function trigger(): AutomationTrigger;

    public function events(): AutomationEventBuffer;

    public function notifications(): AutomationNotifications;

    public function scenarios(): AutomationScenarios;

    public function runner(): AutomationRunner;
}
