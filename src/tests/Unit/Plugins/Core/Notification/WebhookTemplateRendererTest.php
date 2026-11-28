<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Notification;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\NotificationException;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\WebhookTemplateRenderer;

final class WebhookTemplateRendererTest extends TestCase
{
    #[Test]
    public function valuesExposeTitleBodyAndOptionalClickUrl(): void
    {
        $values = WebhookTemplateRenderer::values('Titre', 'Corps', null);

        self::assertSame("Titre\nCorps", $values['@@TEXT@@']);
        self::assertSame('Titre', $values['@@TITLE@@']);
        self::assertSame('Corps', $values['@@BODY@@']);
        self::assertSame('', $values['@@URL@@']);

        self::assertSame(
            'https://site.test/page',
            WebhookTemplateRenderer::values('Titre', 'Corps', 'https://site.test/page')['@@URL@@'],
        );
    }

    #[Test]
    public function urlRenderingPercentEncodesTheMessage(): void
    {
        $url = WebhookTemplateRenderer::renderEncoded(
            'https://exemple.test/sms?to=33600000000&text=@@TEXT@@',
            WebhookTemplateRenderer::values('Alerte', 'a&b=c d%', null),
        );

        self::assertSame(
            'https://exemple.test/sms?to=33600000000&text=Alerte%0Aa%26b%3Dc%20d%25',
            $url,
        );
    }

    #[Test]
    public function jsonRenderingEscapesTheValueBetweenTheQuotesOfTheTemplate(): void
    {
        $body = WebhookTemplateRenderer::renderJson(
            '{"msg": "@@TEXT@@", "_tel": "+33600000000"}',
            WebhookTemplateRenderer::values('Alerte', "Ligne \"citée\"\nseconde ligne", null),
        );

        $decoded = json_decode($body, true);

        self::assertSame(
            "Alerte\nLigne \"citée\"\nseconde ligne",
            $decoded['msg'] ?? null,
        );
        self::assertSame('+33600000000', $decoded['_tel'] ?? null);
    }

    #[Test]
    public function unknownPlaceholderIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/@@TXET@@/');

        WebhookTemplateRenderer::assertKnownPlaceholders('{"msg": "@@TXET@@"}');
    }

    #[Test]
    public function sampleReplacesKnownPlaceholdersForUrlValidation(): void
    {
        $sample = WebhookTemplateRenderer::sample('https://exemple.test/x?text=@@TEXT@@');

        self::assertStringNotContainsString('@@', $sample);
        self::assertStringContainsString('text=exemple', $sample);
    }

    #[Test]
    public function jsonRenderingRefusesAnUnencodableValue(): void
    {
        $this->expectException(NotificationException::class);

        WebhookTemplateRenderer::renderJson(
            '{"msg": "@@TEXT@@"}',
            WebhookTemplateRenderer::values('Titre', "\xB1\x31", null),
        );
    }
}
