<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\ExtensionApi;

use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationEventBuffer;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationNotifications;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationRunner;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationScenario;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationScenarios;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationTrigger;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\Services\AutomationServices;
use YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1\AutomationExtensionServices;
use YTassy\Tycms\CoreExts\Automation\Plugin;
use YTassy\Tycms\DB\Database;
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
        self::assertInstanceOf(AutomationScenarios::class, $services->scenarios());
        self::assertInstanceOf(AutomationRunner::class, $services->runner());
    }

    #[Test]
    public function theScenarioFacadeMapsAnExecutableScenario(): void
    {
        $app = $this->createApplication();
        $plugin = new Plugin($app);
        (new ReflectionProperty(Application::class, 'extensions'))
            ->setValue($app, ['plg_automation' => $plugin]);
        $plugin->onAfterLoadExtensions();

        $db = $this->createMock(Database::class);
        $db->method('selectOneOrNull')->willReturnCallback(
            static function (string $query): ?object {
                if (str_contains($query, 'FROM automation_scenarios')) {
                    return (object) [
                        'id' => 5,
                        'space_id' => 7,
                        'key' => 'parcours',
                        'name' => 'Parcours',
                        'status' => 'active',
                        'principal_mode' => 'author',
                        'execution_user_id' => 9,
                    ];
                }

                if (str_contains($query, 'FROM automation_triggers')) {
                    return (object) ['trigger_id' => 'core.page.button.clicked', 'enabled' => 1];
                }

                if (str_contains($query, 'FROM automation_versions')) {
                    return (object) ['id' => 3];
                }

                return null;
            },
        );
        $db->method('select')->willReturn([
            (object) [
                'scenario_id' => 6,
                'scenario_key' => 'parcours',
                'scenario_name' => 'Parcours',
                'space_id' => 7,
                'principal_mode' => 'author',
                'execution_user_id' => 9,
                'published_version_id' => 4,
            ],
        ]);
        (new ReflectionProperty(Application::class, 'database'))->setValue($app, $db);

        $scenarios = $app->getExtensionService(AutomationServices::class)->scenarios();
        $scenario = $scenarios
            ->findPublished(7, 'parcours', 'core.page.button.clicked', true);

        self::assertInstanceOf(AutomationScenario::class, $scenario);
        self::assertSame(5, $scenario->id);
        self::assertSame('Parcours', $scenario->name);
        self::assertSame('author', $scenario->principalMode);
        self::assertTrue($scenario->isAuthorReady());
        self::assertTrue($scenario->hasPublishedVersion);

        $active = $scenarios->findActiveForTrigger(7, 'core.page.component.render');
        self::assertCount(1, $active);
        self::assertSame('parcours', $active[0]->key);
        self::assertTrue($active[0]->isAuthorReady());
    }
}
