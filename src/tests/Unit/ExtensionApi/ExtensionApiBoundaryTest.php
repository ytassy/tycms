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
        'YTassy\\Tycms\\BaseApplicationItem',
        'YTassy\\Tycms\\DB\\ORM\\Annotation\\Hidden',
        'YTassy\\Tycms\\DB\\ORM\\BaseOrmObject',
        'YTassy\\Tycms\\DB\\ORM\\FieldDef',
        'YTassy\\Tycms\\Exceptions\\TechException',
        'YTassy\\Tycms\\Extensions\\BaseTemplate',
        'YTassy\\Tycms\\Lib\\Forms\\Form',
        'YTassy\\Tycms\\Lib\\Forms\\FormJson',
        'YTassy\\Tycms\\Response\\HtmlResponse',
        'YTassy\\Tycms\\Response\\ExceptionResponse',
        'YTassy\\Tycms\\Response\\RedirectResponse',
        'YTassy\\Tycms\\Routing\\Controller\\BaseController',
        'YTassy\\Tycms\\Tools\\StringTools',
        'YTassy\\Tycms\\Tools\\HtmlTools',
        'YTassy\\Tycms\\TraitFrameworkSharedExtensions',
        'YTassy\\Tycms\\WF\\BaseHelper',
        'YTassy\\Tycms\\WF\\BaseWF',
    ];

    /** Classes PHP globales autorisées dans un contrat. */
    private const PHP_IMPORTS = [
        'Attribute',
        'DateTimeImmutable',
        'DateTimeZone',
        'DateTimeInterface',
        'InvalidArgumentException',
        'ReflectionClass',
    ];

    /** Namespaces d’implémentation qui ne doivent jamais entrer dans un contrat. */
    private const IMPLEMENTATION_TYPES = [
        'YTassy\\Tycms\\CoreExts\\Core\\Extension\\',
        'YTassy\\Tycms\\CoreExts\\Core\\Helper\\',
        'YTassy\\Tycms\\CoreExts\\Core\\Models\\',
        'YTassy\\Tycms\\CoreExts\\Core\\Event\\',
        'YTassy\\Tycms\\CoreExts\\Core\\JobQueue\\',
        'YTassy\\Tycms\\CoreExts\\Core\\Notification\\',
        'YTassy\\Tycms\\CoreExts\\Form\\Question\\',
        'YTassy\\Tycms\\CoreExts\\Form\\Models\\',
        'YTassy\\Tycms\\CoreExts\\Form\\Plugin',
        'YTassy\\Tycms\\CoreExts\\Form\\Runtime\\',
        'YTassy\\Tycms\\CoreExts\\Form\\Traits\\',
        'YTassy\\Tycms\\CoreExts\\Form\\Helper\\',
        'YTassy\\Tycms\\CoreExts\\Form\\Conditions\\',
        'YTassy\\Tycms\\CoreExts\\Form\\Definition\\',
        'YTassy\\Tycms\\CoreExts\\Security\\Helper\\',
        'YTassy\\Tycms\\CoreExts\\Security\\Waf\\',
    ];

    #[Test]
    public function contractsOnlyDependOnVersionedTypesAndTheDeclaredKernel(): void
    {
        $violations = [];
        $directories = glob(APP_ROOT . '/releases/vdev/core_extensions/*/ExtensionApi/V1', GLOB_ONLYDIR) ?: [];
        self::assertNotEmpty($directories, 'Aucun paquet d’API V1 à contrôler.');

        foreach ($directories as $directory) {
            foreach ($this->phpFiles($directory) as $file) {
                $contents = (string) file_get_contents($file);
                $relative = str_replace(APP_ROOT . '/', '', $file);

                foreach (self::IMPLEMENTATION_TYPES as $implementation) {
                    if (str_contains($contents, $implementation)) {
                        $violations[] = $relative . ' cite une implémentation interne.';
                        break;
                    }
                }

                if (str_contains($contents, 'getSharedExtensionsClass')) {
                    $violations[] = $relative . ' utilise le localisateur concret.';
                }

                foreach ($this->topLevelImports($contents) as $import) {
                    if (str_starts_with($import, 'YTassy\\Tycms\\CoreExts\\')
                        && str_contains($import, '\\ExtensionApi\\V1\\')) {
                        continue;
                    }

                    if (in_array($import, self::KERNEL_TYPES, true)
                        || in_array($import, self::PHP_IMPORTS, true)) {
                        continue;
                    }

                    $violations[] = $relative . ' importe ' . $import;
                }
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
