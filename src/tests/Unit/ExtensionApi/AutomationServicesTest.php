<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\ExtensionApi;

use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationEventBuffer;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationNotifications;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationTrigger;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\Services\AutomationServices;
use YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1\AutomationExtensionServices;
use YTassy\Tycms\CoreExts\Automation\Plugin;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class AutomationServicesTest extends FrameworkTestCase
{
    #[Test]
    public function theLoadedAutomationPluginBindsItsServiceFacade(): void
    {
        $app = $this->createApplication();
        $plugin = new Plugin($app);
        $property = new ReflectionProperty(Application::class, 'extensions');
        $property->setValue($app, ['plg_automation' => $plugin]);
        $plugin->onAfterLoadExtensions();

        $services = $app->getExtensionService(AutomationServices::class);

        self::assertInstanceOf(AutomationExtensionServices::class, $services);
        self::assertInstanceOf(AutomationTrigger::class, $services->trigger());
        self::assertInstanceOf(AutomationEventBuffer::class, $services->events());
        self::assertInstanceOf(AutomationNotifications::class, $services->notifications());
    }
}
