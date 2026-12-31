<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\ExtensionApi;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class ExtensionApiBoundaryTest extends TestCase
{
    /** Types du noyau que les bases publiques ont le droit d’étendre. */
    private const KERNEL_TYPES = [
        'YTassy\\Tycms\\WF\\BaseHelper',
        'YTassy\\Tycms\\WF\\BaseWF',
    ];

    #[Test]
    public function contractsOnlyDependOnVersionedTypesAndTheDeclaredKernel(): void
    {
        $violations = [];

        foreach ($this->phpFiles(APP_ROOT . '/releases/vdev/core_extensions/Core/ExtensionApi/V1') as $file) {
            $contents = (string) file_get_contents($file);
            $relative = str_replace(APP_ROOT . '/', '', $file);

            foreach ([
                'YTassy\\Tycms\\CoreExts\\Core\\Extension\\',
                'YTassy\\Tycms\\CoreExts\\Core\\Helper\\',
                'YTassy\\Tycms\\CoreExts\\Core\\Models\\',
            ] as $implementation) {
                if (str_contains($contents, $implementation)) {
                    $violations[] = $relative . ' cite une implémentation Core.';
                    break;
                }
            }

            if (str_contains($contents, 'getSharedExtensionsClass')) {
                $violations[] = $relative . ' utilise le localisateur concret.';
            }

            foreach ($this->topLevelImports($contents) as $import) {
                if (str_starts_with($import, 'YTassy\\Tycms\\CoreExts\\Core\\ExtensionApi\\V1\\')) {
                    continue;
                }

                if (in_array($import, self::KERNEL_TYPES, true)) {
                    continue;
                }

                $violations[] = $relative . ' importe ' . $import;
            }
        }

        self::assertSame([], $violations);
    }

    /**
     * @return list<string>
     */
    private function phpFiles(string $directory): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    /**
     * @return list<string>
     */
    private function topLevelImports(string $contents): array
    {
        $tokens = token_get_all($contents);
        $depth = 0;
        $imports = [];

        for ($index = 0, $count = count($tokens); $index < $count; $index++) {
            $token = $tokens[$index];

            if ($token === '{') {
                $depth++;
                continue;
            }

            if ($token === '}') {
                $depth--;
                continue;
            }

            if (!is_array($token) || $token[0] !== T_USE || $depth !== 0) {
                continue;
            }

            $name = '';

            for ($next = $index + 1; $next < $count; $next++) {
                $part = $tokens[$next];

                if ($part === ';') {
                    break;
                }

                if (is_array($part) && $part[0] === T_AS) {
                    break;
                }

                if (is_array($part) && in_array(
                    $part[0],
                    [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NS_SEPARATOR],
                    true,
                )) {
                    $name .= $part[1];
                }
            }

            if ($name !== '') {
                $imports[] = ltrim($name, '\\');
            }
        }

        return $imports;
    }
}
