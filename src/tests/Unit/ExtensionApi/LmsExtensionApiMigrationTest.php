<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\ExtensionApi;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class LmsExtensionApiMigrationTest extends TestCase
{
    /** Accès concrets et traits internes qui ne doivent plus apparaître dans LMS. */
    private const FORBIDDEN = [
        '$this->coreAclHelper',
        '$this->coreSpaceHelper',
        '$this->coreMenuHelper',
        '$this->coreUserHelper',
        '$this->coreShortCodeHelper',
        '$this->corePublicLocaleHelper',
        '$this->coreSpaceLanguageHelper',
        '$this->coreExtensionsHelper',
        'TraitAllHelpers',
        'TraitCoreSharedHelpers',
        'TraitCoreAdditionalHelpers',
        'use YTassy\\Tycms\\WF\\BaseHelper;',
        'use YTassy\\Tycms\\WF\\BaseWF;',
        'use YTassy\\Tycms\\CoreExts\\Core\\ExtensionApi\\BaseHelper;',
    ];

    #[Test]
    public function lmsUsesTheVersionedFacadeAndBases(): void
    {
        $violations = [];
        $usesFacade = false;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(APP_ROOT . '/extensions/plugins/Lms'),
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());
            $relative = str_replace(APP_ROOT . '/', '', $file->getPathname());
            $usesFacade = $usesFacade || str_contains($contents, '$this->extensionServices');

            foreach (self::FORBIDDEN as $forbidden) {
                if (str_contains($contents, $forbidden)) {
                    $violations[] = $relative . ' contient ' . $forbidden;
                }
            }
        }

        self::assertSame([], $violations);
        self::assertTrue($usesFacade, 'LMS doit consommer la façade des services.');
    }
}
