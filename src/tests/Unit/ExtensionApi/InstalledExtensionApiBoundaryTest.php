<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\ExtensionApi;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class InstalledExtensionApiBoundaryTest extends TestCase
{
    #[Test]
    public function installedExtensionsOnlyImportTheVersionedPublicApi(): void
    {
        $violations = [];
        $files = [];

        foreach (['plugins', 'modules', 'templates'] as $kind) {
            $root = APP_ROOT . '/extensions/' . $kind;
            if (!is_dir($root)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $files[] = $file->getPathname();
                $owner = $this->extensionNamespace($file->getPathname());
                if ($owner === null) {
                    continue;
                }

                foreach ($this->imports((string) file_get_contents($file->getPathname())) as $import) {
                    if (str_starts_with($import, 'YTassy\\Tycms\\CoreExts\\')
                        && !str_contains($import, '\\ExtensionApi\\V1\\')) {
                        $violations[] = $this->relative($file->getPathname()) . ' importe ' . $import;
                        continue;
                    }

                    if (preg_match('/\AYTassy\\\\Tycms\\\\(Plugins|Modules|Templates)\\\\/', $import) === 1
                        && !str_starts_with($import, $owner)
                        && !str_contains($import, '\\ExtensionApi\\V1\\')) {
                        $violations[] = $this->relative($file->getPathname()) . ' importe ' . $import;
                    }
                }
            }
        }

        self::assertNotEmpty($files, 'Aucune extension installée à contrôler.');
        self::assertSame([], $violations);
    }

    /** @return list<string> */
    private function imports(string $contents): array
    {
        $imports = [];
        preg_match_all('/^use\s+(?!function\b|const\b)([^;]+);/m', $contents, $matches);

        foreach ($matches[1] ?? [] as $statement) {
            $statement = trim($statement);

            if (str_contains($statement, '{')) {
                [$base, $rest] = explode('{', $statement, 2);
                $base = rtrim(trim($base), '\\');
                foreach (explode(',', rtrim($rest, '}')) as $item) {
                    $parts = preg_split('/\s+as\s+/i', trim($item));
                    $name = is_array($parts) ? trim($parts[0] ?? '') : '';
                    if ($name !== '') {
                        $imports[] = $base . '\\' . $name;
                    }
                }
                continue;
            }

            $parts = preg_split('/\s+as\s+/i', $statement);
            $imports[] = is_array($parts) ? trim($parts[0] ?? $statement) : $statement;
        }

        return $imports;
    }

    private function extensionNamespace(string $path): ?string
    {
        if (preg_match('~/extensions/(plugins|modules|templates)/([^/]+)/~', str_replace('\\', '/', $path), $matches) !== 1) {
            return null;
        }

        return 'YTassy\\Tycms\\' . ucfirst($matches[1]) . '\\' . $matches[2] . '\\';
    }

    private function relative(string $path): string
    {
        return str_replace(APP_ROOT . '/', '', $path);
    }
}
