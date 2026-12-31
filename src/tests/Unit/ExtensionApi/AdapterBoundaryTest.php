<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\ExtensionApi;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class AdapterBoundaryTest extends TestCase
{
    #[Test]
    public function adaptersAreNeverImportedByAnotherExtension(): void
    {
        $violations = [];

        foreach ($this->extensionFiles() as $file) {
            $owner = $this->extensionOwner($file->getPathname());

            if ($owner === null) {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());

            if (preg_match_all(
                '~YTassy\\\\Tycms\\\\CoreExts\\\\([A-Za-z0-9_]+)\\\\ExtensionApiAdapter\\\\~',
                $contents,
                $matches,
            ) === false) {
                continue;
            }

            foreach ($matches[1] as $importedOwner) {
                if ($importedOwner !== $owner) {
                    $violations[] = $this->relativePath($file->getPathname())
                        . ' importe l’adapter de ' . $importedOwner;
                }
            }
        }

        self::assertSame([], array_values(array_unique($violations)));
    }

    #[Test]
    public function coreAndFormActionHandlersUseOnlyThePublicAutomationApi(): void
    {
        $directories = [
            APP_ROOT . '/releases/vdev/core_extensions/Core/Automation/Actions',
            APP_ROOT . '/releases/vdev/core_extensions/Form/Automation/Actions',
        ];
        $violations = [];

        foreach ($directories as $directory) {
            foreach ($this->phpFiles($directory) as $file) {
                $contents = (string) file_get_contents($file->getPathname());

                if (preg_match(
                    '~YTassy\\\\Tycms\\\\CoreExts\\\\Automation\\\\(?!ExtensionApi\\\\V1\\\\)~',
                    $contents,
                ) === 1) {
                    $violations[] = $this->relativePath($file->getPathname());
                }
            }
        }

        self::assertSame([], $violations);
    }

    #[Test]
    public function otherExtensionsDoNotImportAutomationInternals(): void
    {
        $violations = [];

        foreach ($this->extensionFiles() as $file) {
            $owner = $this->extensionOwner($file->getPathname());

            if ($owner === null || $owner === 'Automation') {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());

            if (preg_match_all(
                '~YTassy\\\\Tycms\\\\CoreExts\\\\Automation\\\\([A-Za-z0-9_\\\\]+)~',
                $contents,
                $matches,
            ) === false) {
                continue;
            }

            foreach (array_unique($matches[1]) as $namespace) {
                if (str_starts_with($namespace, 'ExtensionApi\\V1\\')
                    || str_starts_with($namespace, 'Language\\Action\\')
                    || $namespace === 'Language\\Registry\\FunctionEffect'
                    || $namespace === 'Language\\LanguageVersion'
                    || $namespace === 'Permissions') {
                    continue;
                }

                $violations[] = $this->relativePath($file->getPathname())
                    . ' importe Automation\\' . $namespace;
            }
        }

        self::assertSame([], array_values(array_unique($violations)));
    }

    /**
     * @return list<SplFileInfo>
     */
    private function extensionFiles(): array
    {
        $files = [];

        foreach ([
            APP_ROOT . '/releases/vdev/core_extensions',
            APP_ROOT . '/extensions',
        ] as $directory) {
            if (!is_dir($directory)) {
                continue;
            }

            $files = [...$files, ...$this->phpFiles($directory)];
        }

        return $files;
    }

    /**
     * @return list<SplFileInfo>
     */
    private function phpFiles(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file;
            }
        }

        return $files;
    }

    private function extensionOwner(string $path): ?string
    {
        $path = str_replace('\\', '/', $path);

        if (preg_match('~/core_extensions/([^/]+)/~', $path, $matches) === 1) {
            return $matches[1];
        }

        if (preg_match('~/extensions/plugins/([^/]+)/~', $path, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    private function relativePath(string $path): string
    {
        return str_replace(APP_ROOT . '/', '', $path);
    }
}
