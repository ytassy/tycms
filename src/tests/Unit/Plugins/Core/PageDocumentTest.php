<?php

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageDocument;
use YTassy\Tycms\CoreExts\Core\PageComponents\Html;
use YTassy\Tycms\CoreExts\Core\PageComponents\RichText;
use YTassy\Tycms\Lib\HtmlSanitizer\HtmlSanitizer;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Tests\Support\PageFixtures;

final class PageDocumentTest extends TestCase
{
    public function testV3KeepsGenericZonesAndPurifiesEveryHtmlLanguage(): void
    {
        $input = PageFixtures::decode('{"items":[{"id":"row","type":"core.row","columns":[{"id":"col","items":[{"id":"html","type":"core.html","props":{"content":{"fr":"<p>Bonjour</p><script>alert(1)</script>","en":""}}}]}]}]}');
        $document = PageFixtures::normalize($input);
        self::assertSame(3, $document->version);
        self::assertSame('<p>Bonjour</p>', $document->items[0]->zones->columns[0]->items[0]->props->content->fr);
        self::assertSame('', $document->items[0]->zones->columns[0]->items[0]->props->content->en);
        self::assertStringContainsString('<script>', $input->items[0]->zones->columns[0]->items[0]->props->content->fr);
    }

    public function testUnavailableContainerKeepsItsChildren(): void
    {
        $input = PageFixtures::decode('{"items":[{"id":"row","type":"core.row","columns":[{"id":"col","items":[{"id":"missing","type":"lms.missing","props":{"value":4},"zones":{"lessons":[{"id":"lesson","props":{},"items":[{"id":"hr","type":"core.hr"}]}]}}]}]}]}');
        $document = PageFixtures::normalize($input);
        $container = $document->items[0]->zones->columns[0]->items[0];
        self::assertSame(4, $container->props->value);
        self::assertSame('hr', $container->zones->lessons[0]->items[0]->id);
    }

    public function testFindNodeTraversesNestedZones(): void
    {
        $document = PageFixtures::normalize(PageFixtures::decode('{"items":[{"id":"row","type":"core.row","columns":[{"id":"col","items":[{"id":"target","type":"core.html","props":{"content":"ok"}}]}]}]}'));

        self::assertSame('target', PageDocument::findNode($document, 'target')?->id);
        self::assertNull(PageDocument::findNode($document, 'missing'));
    }

    public function testOldDocumentsAreRejectedWithoutConversion(): void
    {
        $this->expectException(ExceptionResponse::class);
        PageDocument::normalize((object) ['version' => 2, 'items' => []]);
    }

    public function testDuplicateIdAcrossDifferentZonesIsRejected(): void
    {
        $input = PageFixtures::decode('{"items":[{"id":"row","type":"core.row","columns":[{"id":"same","items":[]},{"id":"same","items":[]}]}]}');
        $this->expectException(ExceptionResponse::class);
        PageDocument::normalize($input);
    }

    public function testLocalizedTextRejectsNonStringVariant(): void
    {
        $input = PageFixtures::decode('{"items":[{"id":"row","type":"core.row","columns":[{"id":"col","items":[{"id":"h","type":"core.heading","props":{"text":{"fr":"Oui","en":{"url":"/bad"}}}}]}]}]}');
        $this->expectException(ExceptionResponse::class);
        PageFixtures::normalize($input);
    }

    public function testHtmlComponentKeepsALargeConditionsGeneralesDocument(): void
    {
        // 64 Ko de HTML : au-delà de l'ancien plafond de 20 000 octets du sanitizer.
        $content = '<p>' . str_repeat('x', 64_000) . '</p>';
        $document = PageFixtures::normalize($this->htmlDocument($content));

        $stored = $document->items[0]->zones->columns[0]->items[0]->props->content;
        self::assertSame($content, $stored);
    }

    public function testHtmlComponentAboveTheStoredCeilingIsRefused(): void
    {
        $content = '<p>' . str_repeat('x', HtmlSanitizer::MAX_HTML_BYTES) . '</p>';

        $this->expectException(ExceptionResponse::class);
        PageFixtures::normalize($this->htmlDocument($content));
    }

    public function testHtmlComponentAtTheStoredCeilingIsKept(): void
    {
        // 400 000 octets exactement après purification : la frontière est admise.
        $content = '<p>' . str_repeat('x', HtmlSanitizer::MAX_HTML_BYTES - 7) . '</p>';
        $document = PageFixtures::normalize($this->htmlDocument($content));

        $stored = $document->items[0]->zones->columns[0]->items[0]->props->content;
        self::assertSame(HtmlSanitizer::MAX_HTML_BYTES, strlen($stored));
    }

    public function testForcedAttributesCountTowardsTheStoredCeiling(): void
    {
        // 378 000 octets de liens : la saisie est admise, mais la purification
        // ajoute « rel » à chaque lien et dépasse le plafond stocké.
        $content = str_repeat('<a href="/x">y</a>', 21_000);

        self::assertLessThan(HtmlSanitizer::MAX_INPUT_BYTES, strlen($content));

        $this->expectException(ExceptionResponse::class);
        PageFixtures::normalize($this->htmlDocument($content));
    }

    public function testHtmlEditorsAnnounceTheStoredCeiling(): void
    {
        // La limite affichée doit être celle réellement appliquée au serveur.
        self::assertSame(HtmlSanitizer::MAX_HTML_BYTES, Html::getEditorFields()[0]['maxLength']);
        self::assertSame(HtmlSanitizer::MAX_HTML_BYTES, RichText::getEditorFields()[0]['maxLength']);
    }

    /** Document minimal à un composant dont le contenu est la chaîne donnée. */
    private function htmlDocument(string $content): object
    {
        $json = json_encode(['items' => [[
            'id' => 'row',
            'type' => 'core.row',
            'columns' => [[
                'id' => 'col',
                'items' => [['id' => 'html', 'type' => 'core.html', 'props' => ['content' => $content]]],
            ]],
        ]]]);

        return PageFixtures::decode($json);
    }
}
