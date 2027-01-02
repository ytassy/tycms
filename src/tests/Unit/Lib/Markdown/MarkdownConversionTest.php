<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Lib\Markdown;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Lib\Markdown\MarkdownConverter;
use YTassy\Tycms\Lib\Markdown\MarkdownLimitException;
use YTassy\Tycms\Lib\Markdown\MarkdownRenderer;

final class MarkdownConversionTest extends TestCase
{
    #[Test]
    public function itRendersCommonMarkAndGfmToSafeSiteHtml(): void
    {
        $markdown = "# Titre\n\n**gras** et [document](/medias/site/doc.pdf)\n\n"
            . "| A | B |\n| --- | --- |\n| 1 | 2 |\n\n"
            . "```php\necho 1;\n```\n";

        $html = (new MarkdownRenderer())->render($markdown);

        self::assertStringContainsString('<h1>Titre</h1>', $html);
        self::assertStringContainsString('<strong>gras</strong>', $html);
        self::assertStringContainsString('href="/medias/site/doc.pdf"', $html);
        self::assertStringContainsString('<table>', $html);
        self::assertStringContainsString('<code class="language-php">', $html);
    }

    #[Test]
    public function itStripsRawHtmlAndExternalImages(): void
    {
        $renderer = new MarkdownRenderer();

        self::assertStringNotContainsString('<script', $renderer->render('<script>alert(1)</script>'));
        self::assertStringNotContainsString('<iframe', $renderer->render('<iframe src="https://evil.test"></iframe>'));
        self::assertStringNotContainsString('evil.test', $renderer->render('![photo](https://evil.test/photo.jpg)'));
        self::assertStringContainsString('src="/medias/site/photo.jpg"', $renderer->render('![Photo](/medias/site/photo.jpg)'));
    }

    #[Test]
    public function itKeepsShortcodesAndLegacyMarkersForLaterInterpretation(): void
    {
        $markdown = "[[DIAGRAM,width=95%]]\nflowchart LR\n  A --> B\n[[/DIAGRAM]]\n\n"
            . "[[TABS]]\n[[TAB,Un]]Contenu\n[[/TAB]]\n[[/TABS]]\n\n"
            . "[SECTION_BUILDER,h4,Titre]\n[SB_1]Contenu[/SB_1]\n[/SECTION_BUILDER]\n\n"
            . "[EXT,/fichiers/livre.pdf,Télécharger]\n";

        $html = (new MarkdownRenderer())->render($markdown);

        self::assertStringContainsString('[[DIAGRAM,width&#61;95%]]', $html);
        self::assertStringContainsString('flowchart LR', $html);
        self::assertStringContainsString('[[/DIAGRAM]]', $html);
        self::assertStringContainsString('[[TABS]]', $html);
        self::assertStringContainsString('[[TAB,Un]]', $html);
        self::assertStringContainsString('[SECTION_BUILDER,h4,Titre]', $html);
        self::assertStringContainsString('[SB_1]', $html);
        self::assertStringContainsString('[EXT,/fichiers/livre.pdf,Télécharger]', $html);
    }

    #[Test]
    public function itRejectsAnOversizedMarkdownSource(): void
    {
        $this->expectException(MarkdownLimitException::class);

        (new MarkdownRenderer(10))->render(str_repeat('a', 11));
    }

    #[Test]
    public function itConvertsHtmlToMarkdownAndPreservesShortcodes(): void
    {
        $html = '<h1>Titre</h1><p><strong>gras</strong> <a href="/medias/site/doc.pdf">lien</a>'
            . ' <img src="/medias/site/photo.jpg" alt="Photo"></p>'
            . '<p>[[TABS]]</p><pre>Code</pre><p>[[/TABS]]</p>'
            . '<p>[SECTION_BUILDER,h4,Titre]</p><p>[SB_1]Contenu[/SB_1]</p><p>[/SECTION_BUILDER]</p>';

        $markdown = (new MarkdownConverter())->convert($html);

        self::assertStringContainsString('# Titre', $markdown);
        self::assertStringContainsString('**gras**', $markdown);
        self::assertStringContainsString('[lien](/medias/site/doc.pdf)', $markdown);
        self::assertStringContainsString('![Photo](/medias/site/photo.jpg)', $markdown);
        self::assertStringContainsString('[[TABS]]', $markdown);
        self::assertStringContainsString('[SECTION_BUILDER,h4,Titre]', $markdown);
        self::assertStringContainsString('[SB_1]', $markdown);
    }

    #[Test]
    public function itConvertsHtmlTablesAndStrikethroughToMarkdown(): void
    {
        $html = '<table><thead><tr><th>A</th><th>B</th></tr></thead>'
            . '<tbody><tr><td>1</td><td><s>ancien</s></td></tr></tbody></table>';

        $markdown = (new MarkdownConverter())->convert($html);

        self::assertStringContainsString('| A | B |', $markdown);
        self::assertStringContainsString('| 1 | ~~ancien~~ |', $markdown);
    }
}
