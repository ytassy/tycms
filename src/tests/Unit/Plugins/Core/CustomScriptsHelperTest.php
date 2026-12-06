<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use Configuration;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\Helper\Frontend\CustomScriptsHelper;

final class CustomScriptsHelperTest extends TestCase
{
    private string $root;
    private CustomScriptsHelper $helper;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/tycms-custom-scripts-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->root));
        self::assertTrue(mkdir($this->root . '/media'));

        // La racine des médias est injectée avec la racine publique pour que le
        // test ne dépende pas des dossiers médias de l'installation locale.
        $app = new class(new Configuration(), $this->root . '/media') extends Application {
            public function __construct(Configuration $configuration, private readonly string $mediaRoot)
            {
                parent::__construct($configuration);
            }

            public function getMediasRoot(): string
            {
                return $this->mediaRoot;
            }
        };

        $this->helper = new CustomScriptsHelper($app, $this->root);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->root)) {
            $this->removeDirectory($this->root);
        }
    }

    public function testEmptyDirectoryDisablesScripts(): void
    {
        self::assertSame('', $this->helper->tagsForDirectory(''));
        self::assertSame('', $this->helper->tags());
    }

    public function testOnlyDirectJsFilesAreRenderedInNaturalOrder(): void
    {
        $scripts = $this->root . '/scripts';
        self::assertTrue(mkdir($scripts));
        self::assertTrue(mkdir($scripts . '/sub'));
        file_put_contents($scripts . '/sub/nested.js', '');
        file_put_contents($scripts . '/note.txt', '');

        foreach (['2.js', '10.js', 'b.js', 'a.js', 'x&y.js', '.hidden.js'] as $name) {
            $path = $scripts . '/' . $name;
            file_put_contents($path, '');
            touch($path, 1_700_000_000);
        }

        // Un lien symbolique de fichier est ignoré, comme dans le dossier média.
        symlink($scripts . '/a.js', $scripts . '/linked.js');

        $html = $this->helper->tagsForDirectory('/scripts/');

        self::assertSame([
            '/scripts/2.js?v=1700000000',
            '/scripts/10.js?v=1700000000',
            '/scripts/a.js?v=1700000000',
            '/scripts/b.js?v=1700000000',
            '/scripts/x%26y.js?v=1700000000',
        ], $this->scriptSources($html));
        self::assertStringNotContainsString('note.txt', $html);
        self::assertStringNotContainsString('nested.js', $html);
        self::assertStringNotContainsString('.hidden.js', $html);
        self::assertStringNotContainsString('linked.js', $html);
    }

    public function testModuleAndDeferSuffixesAddTheExpectedAttributes(): void
    {
        $scripts = $this->root . '/scripts';
        self::assertTrue(mkdir($scripts));

        foreach (['plain.js', 'app.defer.js', 'app.module.js', 'app.module.defer.js', 'app.defer.module.js'] as $name) {
            $path = $scripts . '/' . $name;
            file_put_contents($path, '');
            touch($path, 1_700_000_000);
        }

        $html = $this->helper->tagsForDirectory('scripts');

        self::assertStringContainsString('<script src="/scripts/plain.js?v=1700000000"></script>', $html);
        self::assertStringContainsString('<script src="/scripts/app.defer.js?v=1700000000" defer></script>', $html);
        self::assertStringContainsString('<script src="/scripts/app.module.js?v=1700000000" type="module"></script>', $html);

        // Un module est déjà différé : `type="module"` suffit dans les deux ordres de suffixes.
        self::assertStringContainsString('<script src="/scripts/app.module.defer.js?v=1700000000" type="module"></script>', $html);
        self::assertStringContainsString('<script src="/scripts/app.defer.module.js?v=1700000000" type="module"></script>', $html);
    }

    public function testParentSegmentsAndAbsolutePathsAreRejected(): void
    {
        foreach (['../outside', 'scripts/../../outside', '.hidden', 'scripts//sub', 'https://example.test', '/'] as $directory) {
            try {
                $this->helper->validateDirectory($directory);
                self::fail('Ce chemin doit être refusé : ' . $directory);
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
    }

    public function testMissingDirectoryIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('introuvable');
        $this->helper->validateDirectory('absent');
    }

    public function testDirectorySymlinkIsRejected(): void
    {
        self::assertTrue(mkdir($this->root . '/outside'));
        file_put_contents($this->root . '/outside/secret.js', '');
        symlink($this->root . '/outside', $this->root . '/linked');

        $this->expectException(RuntimeException::class);
        $this->helper->tagsForDirectory('linked');
    }

    public function testDirectoryInsideMediaRootIsRejected(): void
    {
        $directory = $this->root . '/media/scripts';
        self::assertTrue(mkdir($directory));
        file_put_contents($directory . '/app.js', '');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('dossier de médias');
        $this->helper->validateDirectory('media/scripts');
    }

    /** @return list<string> */
    private function scriptSources(string $html): array
    {
        preg_match_all('~<script src="([^"]+)"~', $html, $matches);

        return $matches[1];
    }

    private function removeDirectory(string $path): void
    {
        foreach (new \FilesystemIterator($path) as $item) {
            if ($item->isLink() || $item->isFile()) {
                unlink($item->getPathname());
                continue;
            }
            if ($item->isDir()) {
                $this->removeDirectory($item->getPathname());
            }
        }

        rmdir($path);
    }
}
