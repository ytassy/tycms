<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\IAutomationMcpDocumentationProvider;
use YTassy\Tycms\CoreExts\Automation\Plugin;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class AutomationMcpDocumentationPluginTest extends FrameworkTestCase
{
    #[Test]
    public function pluginCollectsDocumentationWhenExtensionsLoad(): void
    {
        $app = $this->createApplication();
        $plugin = new Plugin($app);
        $provider = new class implements IAutomationMcpDocumentationProvider {
            public function coreOnMcpReference(): array
            {
                return [
                    'guide' => [
                        'title' => 'Guide de test',
                        'markdown' => '## Guide de test',
                    ],
                ];
            }
        };

        $extensions = new ReflectionProperty(Application::class, 'extensions');
        $extensions->setValue($app, [
            'plg_automation' => $plugin,
            'plg_test' => $provider,
        ]);

        $plugin->onAfterLoadExtensions();

        self::assertSame([
            'plg_test' => [
                'guide' => [
                    'title' => 'Guide de test',
                    'markdown' => '## Guide de test',
                ],
            ],
        ], $plugin->getMcpDocumentation());
    }
}
