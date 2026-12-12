<?php

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Page\Renderer\PageRenderer;
use YTassy\Tycms\CoreExts\Core\Models\Page;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class PageRawHtmlTest extends FrameworkTestCase
{
    private const SOURCE = '<p class="intro" onclick="alert(1)">Bonjour <strong>à tous</strong></p>'
        . '<script>alert(2)</script><img src="/medias/image.png" onerror="alert(3)">'
        . '<a href="javascript:alert(4)">Lien</a>';

    private const CLEAN = '<p class="intro">Bonjour <strong>à tous</strong></p>'
        . '<img src="/medias/image.png" /><a rel="noopener noreferrer">Lien</a>';

    public static function saveModes(): iterable
    {
        yield 'création' => [true];
        yield 'modification' => [false];
    }

    #[DataProvider('saveModes')]
    public function testRawHtmlIsCleanedBeforeDatabaseWrite(bool $create): void
    {
        $app = $this->createApplication();
        $page = new Page($app);
        $page->id = 7;

        // Contrôler la valeur réellement transmise au SQL, sans ouvrir de connexion.
        $database = $this->createMock(Database::class);
        $database->expects(self::once())->method('execute')->with(
            self::stringStartsWith($create ? 'INSERT INTO pages' : 'UPDATE pages'),
            self::callback(static fn (array $values): bool => $values[$create ? 5 : 3] === self::CLEAN),
        )->willReturn(1);
        if ($create) $database->expects(self::once())->method('getLastInsertId')->willReturn(7);
        $database->expects(self::once())->method('selectOrmOneOrNull')
            ->with(Page::class, 'SELECT * FROM pages WHERE id = %', [7])->willReturn($page);
        (new ReflectionProperty(Application::class, 'database'))->setValue($app, $database);

        (new PageHelper($app))->savePage($create ? null : $page, 1, (object) [
            'name' => 'Page', 'description' => '', 'type' => 1, 'raw_html' => self::SOURCE,
            'raw_scss' => '', 'raw_css' => '', 'access_edit_role_id' => null,
        ]);
    }

    public function testLegacyRawHtmlIsCleanedDuringRenderingWithoutRewritingThePage(): void
    {
        $page = (new ReflectionClass(Page::class))->newInstanceWithoutConstructor();
        $page->id = 7;
        $page->type = 1;
        $page->raw_css = null;
        $page->raw_html = self::SOURCE;

        $renderer = (new ReflectionClass(PageRenderer::class))->newInstanceWithoutConstructor();

        self::assertSame('<div id="page-7">' . self::CLEAN . '</div>', $renderer->render($page)->getHtml(false));
        self::assertSame(self::SOURCE, $page->raw_html);
    }
}
