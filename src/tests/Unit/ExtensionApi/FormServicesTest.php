<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\ExtensionApi;

use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Form\ExtensionApiAdapter\V1\FormExtensionServices;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormPublicRuntime;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormResponseService;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeEngine;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormVersions;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Services\FormServices;
use YTassy\Tycms\CoreExts\Form\Plugin;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class FormServicesTest extends FrameworkTestCase
{
    #[Test]
    public function theLoadedFormPluginBindsItsServiceFacade(): void
    {
        $app = $this->createApplication();
        $plugin = new Plugin($app);
        $property = new ReflectionProperty(Application::class, 'extensions');
        $property->setValue($app, ['plg_form' => $plugin]);
        $plugin->onAfterLoadExtensions();

        $services = $app->getExtensionService(FormServices::class);

        self::assertInstanceOf(FormExtensionServices::class, $services);
        self::assertInstanceOf(FormPublicRuntime::class, $services->publicRuntime());
        self::assertInstanceOf(FormRuntimeEngine::class, $services->runtimeEngine());
        self::assertInstanceOf(FormResponseService::class, $services->responses());
        self::assertInstanceOf(FormVersions::class, $services->versions());
    }
}
