<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;
use SplFileInfo;
use YTassy\Tycms\Application;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;
use YTassy\Tycms\Tools\StringTools;

final class ApplicationInstalledExtensionAvailabilityTest extends FrameworkTestCase
{
    private string $root;
    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/tycms-installed-extensions-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/plugins', 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->root)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($this->root);
        }

        parent::tearDown();
    }

    #[Test]
    public function compatibleExtensionIsLoadedWithTheRuntimeContext(): void
    {
        $id = $this->writePlugin('ContextFixture', reasonBody: <<<'PHP'
if ($context->phpVersion !== PHP_VERSION
    || $context->phpVersionId !== PHP_VERSION_ID
    || $context->cmsVersion !== APP_VERSION
    || $context->isDevRelease !== (APP_VERSION === 'dev')
    || !in_array(1, $context->supportedApiVersions, true)) {
    return 'Contexte runtime incomplet.';
}
return null;
PHP);

        $this->loadInstalledExtensions();

        self::assertArrayHasKey($id, $this->application->getExtensions());
        self::assertSame(1, $this->application->getInstalledExtensionMetadata()[$id]['api_version']);
        self::assertSame([], $this->application->getUnavailableExtensions());
    }

    #[Test]
    public function extensionCanRefuseToRunAndKeepsItsReason(): void
    {
        $id = $this->writePlugin('RefusingFixture', reasonBody: "return 'Dépendance absente.';");

        $this->loadInstalledExtensions();

        self::assertSame([], $this->application->getExtensions());
        self::assertSame('Dépendance absente.', $this->application->getUnavailableExtensions()[$id]['reason']);
    }

    #[Test]
    public function dependencyRefusalPropagatesToDependentExtensions(): void
    {
        $dependencyId = $this->writePlugin('DependencyFixture', reasonBody: "return 'La dépendance est bloquée.';");
        $dependentId = $this->writePlugin('DependentFixture', reasonBody:
            "return isset(\$context->extensions['" . $dependencyId . "']) ? null : 'La dépendance est requise.';",
        );

        $this->loadInstalledExtensions();

        $unavailable = $this->application->getUnavailableExtensions();
        self::assertArrayHasKey($dependencyId, $unavailable);
        self::assertArrayHasKey($dependentId, $unavailable);
        self::assertSame('La dépendance est requise.', $unavailable[$dependentId]['reason']);
    }

    #[Test]
    public function unsupportedApiGenerationAndInvalidMetadataAreReported(): void
    {
        $unsupportedId = $this->writePlugin('ApiFixture', apiVersion: 2);
        $invalidId = $this->writePlugin('MetadataFixture');
        unlink($this->root . '/plugins/MetadataFixture/version.json');

        $this->loadInstalledExtensions();

        self::assertSame([], $this->application->getExtensions());
        self::assertArrayHasKey($unsupportedId, $this->application->getInstalledExtensionMetadata());
        self::assertArrayNotHasKey($invalidId, $this->application->getInstalledExtensionMetadata());
        self::assertStringContainsString('API V2', $this->application->getUnavailableExtensions()[$unsupportedId]['reason']);
        self::assertStringContainsString('Métadonnées invalides', $this->application->getUnavailableExtensions()[$invalidId]['reason']);
    }

    private function writePlugin(
        string $folder,
        int $apiVersion = 1,
        string $reasonBody = 'return null;',
    ): string {
        $directory = $this->root . '/plugins/' . $folder;
        mkdir($directory, 0777, true);
        $id = 'plg_' . StringTools::toSnakeCase($folder);

        file_put_contents($directory . '/version.json', json_encode([
            'schema_version' => 1,
            'id' => $id,
            'type' => 'plugin',
            'folder' => $folder,
            'version' => '0.1.0',
            'api_version' => $apiVersion,
            'source_versions' => '*',
            'cms_min' => '1.0.0',
            'cms_max_exclusive' => '2.0.0',
            'php_min' => '8.4.0',
            'php_max_exclusive' => '9.0.0',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $plugin = <<<PHP
<?php

declare(strict_types=1);

namespace YTassy\\Tycms\\Plugins\\{$folder};

use YTassy\\Tycms\\Extensions\\BasePlugin;
use YTassy\\Tycms\\Extensions\\ExtensionRuntimeContext;

final class Plugin extends BasePlugin
{
    public function getName(): string { return '#{$folder}'; }

    public function getUnavailabilityReason(ExtensionRuntimeContext \$context): ?string
    {
{$reasonBody}
    }

    protected function _getMigrations(): array { return []; }
}
PHP;
        file_put_contents($directory . '/Plugin.php', $plugin . "\n");

        return $id;
    }

    private function loadInstalledExtensions(): void
    {
        $this->application = $this->createApplication();
        $loader = new ReflectionMethod(Application::class, 'loadInstalledExtensions');
        $loader->invoke($this->application, null, $this->root);
    }
}
