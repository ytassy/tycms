<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Lib\HtmlSanitizer;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Lib\HtmlSanitizer\HtmlSanitizer;

final class WysiwygPresentationTest extends TestCase
{
    #[Test]
    public function itKeepsSimpleColorVariablesAndTheirCaseInTheCommonSanitizer(): void
    {
        $html = '<span style="color:var(--Brand_Color);background-color:var(--bs-primary)">Texte</span>';
        self::assertSame($html, HtmlSanitizer::sanitize($html));
        self::assertSame($html, HtmlSanitizer::sanitize(HtmlSanitizer::sanitize($html)));
        self::assertSame('<span style="color:#ff0000">Texte</span>', HtmlSanitizer::sanitize('<span style="COLOR:#FF0000">Texte</span>'));
        self::assertSame('<p>Texte</p>', HtmlSanitizer::sanitize('<p style="color:var(--Brand_Color)">Texte</p>'));
    }

    public static function unsafeColorVariables(): iterable
    {
        foreach (['var(--brand, red)', 'var(--brand, url(https://evil.test))', 'var( --brand)', 'var(--brand )',
            'var(--brand)/*comment*/', 'var(--brand) url(https://evil.test)', 'var(--brand) !important',
            'var(--)', 'var(--brand);background:url(javascript:alert(1))', 'expression(alert(1))'] as $value) yield [$value];
    }

    #[Test]
    #[DataProvider('unsafeColorVariables')]
    public function itDoesNotOpenTheInlineStylePolicyToCssExpressions(string $value): void
    {
        $html = HtmlSanitizer::sanitize('<span style="color:' . $value . '">Texte</span>');
        self::assertStringNotContainsString('url(', $html);
        self::assertStringNotContainsString('expression', $html);
        self::assertStringNotContainsString('!important', $html);
        self::assertStringNotContainsString('/*', $html);
        if (!str_contains($value, ';')) self::assertSame('<span>Texte</span>', $html);
        else self::assertSame('<span style="color:var(--brand)">Texte</span>', $html);
    }

    #[Test]
    public function itKeepsEditorColorsAndLineHeightsWithoutOtherCss(): void
    {
        self::assertSame(
            '<p style="line-height:1.5"><span style="color:#ff0000;background-color:rgb(0,128,255);font-size:1.2em">Texte</span></p>',
            HtmlSanitizer::sanitize('<p style="line-height: 1.5; position:absolute"><span style="color: #ff0000; background-color: rgb(0, 128, 255); font-size: 1.2em; font-family:serif">Texte</span></p>'),
        );
        self::assertSame(
            '<span>Texte</span>',
            HtmlSanitizer::sanitize('<span style="color:expression(alert(1)); background-color:rgb(256,0,0);font-family:serif">Texte</span>'),
        );
        self::assertSame('<p>Texte</p>', HtmlSanitizer::sanitize('<p style="line-height:99; color:#ff0000">Texte</p>'));
        self::assertSame(
            '<span style="color:rgba(255,0,10,0.5);background-color:#abc">Texte</span>',
            HtmlSanitizer::sanitize('<span style="color:rgba(255, 0, 10, 0.5);background-color:#abc">Texte</span>'),
        );
        self::assertSame('<span>Texte</span>', HtmlSanitizer::sanitize('<span style="color:rgba(0,0,0,2)">Texte</span>'));
        foreach (['1', '1.1', '1.2', '1.3', '1.4', '1.5', '2'] as $height) {
            self::assertSame(
                '<p style="line-height:' . $height . '">Texte</p>',
                HtmlSanitizer::sanitize('<p style="line-height:' . $height . '">Texte</p>'),
            );
        }
        self::assertSame(
            '<p style="text-align:center;line-height:1.4">Texte</p>',
            HtmlSanitizer::sanitize('<p style="text-align:center;line-height:1.4;position:absolute">Texte</p>'),
        );
        self::assertSame('<p>Texte</p>', HtmlSanitizer::sanitize('<p style="text-align:inherit">Texte</p>'));
    }

    #[Test]
    public function itKeepsTableDimensionsAndSafeCellStyles(): void
    {
        $html = '<table style="width:100%;position:fixed"><colgroup><col style="width:25.0000%"></colgroup>'
            . '<tbody><tr style="height:40px"><td style="width:25.0000%;height:30px;background-color:#ff0000;border-color:#00ff00;'
            . 'padding:4px 8px;vertical-align:middle;text-align:center;position:absolute">A</td></tr></tbody></table>';

        self::assertSame(
            '<table style="width:100%"><colgroup><col style="width:25.0000%" /></colgroup>'
            . '<tbody><tr style="height:40px"><td style="width:25.0000%;height:30px;background-color:#ff0000;border-color:#00ff00;'
            . 'padding:4px 8px;vertical-align:middle;text-align:center">A</td></tr></tbody></table>',
            HtmlSanitizer::sanitize($html),
        );
    }

    #[Test]
    public function itRejectsUnsafeTableStyleValues(): void
    {
        $html = '<table style="width:expression(alert(1));background:url(javascript:alert(1))"><tbody><tr><td '
            . 'style="width:calc(100%);color:expression(alert(1));background-color:url(javascript:alert(1));'
            . 'padding:4px -2px;text-align:left">A</td></tr></tbody></table>';

        self::assertSame(
            '<table><tbody><tr><td style="text-align:left">A</td></tr></tbody></table>',
            HtmlSanitizer::sanitize($html),
        );
    }

    #[Test]
    public function itKeepsSafeMarginsOnImages(): void
    {
        self::assertSame(
            '<img src="/medias/site/photo.jpg" alt="Photo" style="margin:20px" />',
            HtmlSanitizer::sanitize('<img src="/medias/site/photo.jpg" alt="Photo" style="margin: 20px;">'),
        );
        self::assertSame(
            '<img src="/medias/site/photo.jpg" style="margin:0 auto" />',
            HtmlSanitizer::sanitize('<img src="/medias/site/photo.jpg" style="margin: 0 auto;">'),
        );
        self::assertSame(
            '<img src="/medias/site/photo.jpg" />',
            HtmlSanitizer::sanitize('<img src="/medias/site/photo.jpg" style="margin: -20px; position: absolute">'),
        );
    }

    #[Test]
    public function itKeepsTheImagePropertiesOfferedByTheRichTextEditor(): void
    {
        self::assertSame(
            '<img src="/medias/site/photo.jpg" id="photo-1" class="float-end" style="border-radius:10px;display:block;margin-left:auto;margin-right:auto;margin-top:20px" />',
            HtmlSanitizer::sanitize('<img src="/medias/site/photo.jpg" id="photo-1" class="float-end" style="border-radius: 10px; display: block; margin-left: auto; margin-right: auto; margin-top: 20px;">'),
        );
        self::assertSame(
            '<img src="/medias/site/photo.jpg" />',
            HtmlSanitizer::sanitize('<img src="/medias/site/photo.jpg" id="1 mauvais id" style="border-radius:expression(alert(1));display:flex;margin-top:-2px">'),
        );
    }

    #[Test]
    public function itKeepsSemanticContainersDirectionAndNamedAnchors(): void
    {
        self::assertSame(
            '<article><section><p dir="rtl">Texte <a id="partie-1" rel="noopener noreferrer">ici</a></p></section></article>',
            HtmlSanitizer::sanitize('<article><section><p dir="rtl">Texte <a id="partie-1">ici</a></p></section></article>'),
        );
        self::assertSame(
            '<p>Texte <a rel="noopener noreferrer">ici</a></p>',
            HtmlSanitizer::sanitize('<p dir="auto">Texte <a id="a mauvais id">ici</a></p>'),
        );
        self::assertSame(
            '<p><a href="#partie-1" rel="noopener noreferrer">Aller</a></p>',
            HtmlSanitizer::sanitize('<p><a href="#partie-1">Aller</a></p>'),
        );
    }
}
