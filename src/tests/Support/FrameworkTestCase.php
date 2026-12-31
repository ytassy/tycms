<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Support;

use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\Extension\Api\CoreExtensionServices;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\ExtensionServices;

/**
 * Base class for tests that need an Application instance without booting it.
 *
 * Do not call Application::initialise() from unit tests: it starts the database,
 * migrations, extensions and session. Integration tests will receive their own
 * isolated application factory later.
 */
abstract class FrameworkTestCase extends TestCase
{
    protected function createApplication(): Application
    {
        $configuration = new \Configuration();
        $configuration->debug = true;
        $configuration->dev = true;
        $configuration->session_handler = 'php';
        $configuration->fonts_root = sys_get_temp_dir() . '/tycms-unit-fonts-' . bin2hex(random_bytes(8));

        return new Application($configuration);
    }

    /**
     * Installer les helpers mockés et lier la façade, comme le fait Core au démarrage.
     *
     * Les extensions consomment les services par ExtensionServices ; les tests
     * qui remplacent encore le localisateur d’un stub doivent donc rapprocher
     * leurs mocks de l’Application.
     *
     * @param array<class-string, object> $services
     */
    protected function installExtensionServices(Application $app, array $services): void
    {
        $property = new ReflectionProperty(Application::class, 'sharedExtensionsClasses');
        $property->setValue($app, array_replace($property->getValue($app), $services));
        $app->bindExtensionService(ExtensionServices::class, CoreExtensionServices::class);
    }
}
