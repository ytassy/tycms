<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormRendererMode;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\IFormQuestionType;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionCatalog;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionTypeRegistry;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

/**
 * Contrats d'entrée, de sortie et de refus des types natifs du lot 2.
 *
 * Chaque type doit normaliser la valeur reçue, produire la forme persistée et
 * refuser les entrées invalides par un code stable.
 */
final class NativeQuestionTypesLot2Test extends FrameworkTestCase
{
    #[Test]
    public function telephoneKeepsInternationalFormatAndRejectsInvalidInput(): void
    {
        $handler = $this->handler('form.question.telephone');

        self::assertSame('+33 1 23 45 67 89', $handler->normalizeAnswer('  +33 1 23 45 67 89  ', $this->context('form.question.telephone')));
        self::assertSame([], $handler->validateAnswer('+33 1 23 45 67 89', $this->context('form.question.telephone')));
        self::assertSame(['too_short', 'invalid_telephone'], $handler->validateAnswer('12', $this->context('form.question.telephone')));
        self::assertSame(['invalid_telephone'], $handler->validateAnswer('+33 ABC', $this->context('form.question.telephone')));
        self::assertSame(['required'], $handler->validateAnswer(null, $this->context('form.question.telephone', required: true)));

        $this->expectRejection(fn () => $handler->normalizeAnswer(42, $this->context('form.question.telephone')));
    }

    #[Test]
    public function urlAcceptsOnlyHttpAndHttps(): void
    {
        $handler = $this->handler('form.question.url');

        self::assertSame([], $handler->validateAnswer('https://example.com/a?b=1', $this->context('form.question.url')));
        self::assertSame(['invalid_url'], $handler->validateAnswer('javascript:alert(1)', $this->context('form.question.url')));
        self::assertSame(['invalid_url'], $handler->validateAnswer('ftp://example.com', $this->context('form.question.url')));
        self::assertSame(['too_long'], $handler->validateAnswer('https://example.com/' . str_repeat('a', 2048), $this->context('form.question.url')));
    }

    #[Test]
    public function colorNormalizesHexAndHonoursAlpha(): void
    {
        $handler = $this->handler('form.question.color');

        self::assertSame('#aabbcc', $handler->normalizeAnswer('  #AABBCC  ', $this->context('form.question.color')));
        self::assertSame([], $handler->validateAnswer('#aabbcc', $this->context('form.question.color')));
        self::assertSame(['invalid_color'], $handler->validateAnswer('#abc', $this->context('form.question.color')));
        self::assertSame(['invalid_color'], $handler->validateAnswer('#aabbccdd', $this->context('form.question.color')));

        $alpha = $this->context('form.question.color', config: ['allowAlpha' => true]);
        self::assertSame([], $handler->validateAnswer('#aabbccdd', $alpha));
    }

    #[Test]
    public function countryUsesTheIsoCatalog(): void
    {
        $handler = $this->handler('form.question.country');

        self::assertSame('FR', $handler->normalizeAnswer('fr', $this->context('form.question.country')));
        self::assertSame([], $handler->validateAnswer('FR', $this->context('form.question.country')));
        self::assertSame(['invalid_country'], $handler->validateAnswer('ZZ', $this->context('form.question.country')));
        self::assertSame(['required'], $handler->validateAnswer(null, $this->context('form.question.country', required: true)));
    }

    #[Test]
    public function datetimeNormalizesEachModeAndRejectsBadValues(): void
    {
        $handler = $this->handler('form.question.datetime');

        $date = $this->context('form.question.datetime', config: ['mode' => 'date']);
        self::assertSame('2026-11-29', $handler->normalizeAnswer('2026-11-29', $date));
        self::assertSame([], $handler->validateAnswer('2026-11-29', $date));
        $this->expectRejection(fn () => $handler->normalizeAnswer('2026-02-30', $date));

        $time = $this->context('form.question.datetime', config: ['mode' => 'time']);
        self::assertSame('10:30:00', $handler->normalizeAnswer('10:30', $time));
        self::assertSame([], $handler->validateAnswer('10:30:00', $time));
        $this->expectRejection(fn () => $handler->normalizeAnswer('25:00', $time));

        $datetime = $this->context('form.question.datetime', config: ['mode' => 'datetime']);
        self::assertSame('2026-11-29T10:30:00Z', $handler->normalizeAnswer('2026-11-29T10:30:00.123Z', $datetime));
        self::assertSame([], $handler->validateAnswer('2026-11-29T10:30:00Z', $datetime));
        $this->expectRejection(fn () => $handler->normalizeAnswer('2026-11-29T10:30:00', $datetime));
    }

    #[Test]
    public function datetimeAppliesBoundsInTheSameMode(): void
    {
        $handler = $this->handler('form.question.datetime');
        $context = $this->context('form.question.datetime', config: [
            'mode' => 'date',
            'min' => '2026-01-01',
            'max' => '2026-12-31',
        ]);

        self::assertSame([], $handler->validateAnswer('2026-06-15', $context));
        self::assertSame(['out_of_range'], $handler->validateAnswer('2025-12-31', $context));
        self::assertSame(['out_of_range'], $handler->validateAnswer('2027-01-01', $context));
    }

    #[Test]
    public function legalStoresABooleanAndRequiresAcceptance(): void
    {
        $handler = $this->handler('form.question.legal');

        self::assertFalse($handler->getDefaultAnswer([]));
        self::assertTrue($handler->normalizeAnswer(true, $this->context('form.question.legal')));
        self::assertSame([], $handler->validateAnswer(true, $this->context('form.question.legal', required: true)));
        self::assertSame(['required'], $handler->validateAnswer(false, $this->context('form.question.legal', required: true)));

        $this->expectRejection(fn () => $handler->normalizeAnswer('yes', $this->context('form.question.legal')));
    }

    #[Test]
    public function richTextIsSanitizedAndBounded(): void
    {
        $handler = $this->handler('form.question.rich_text');

        $sanitized = $handler->normalizeAnswer('<p onclick="x()">Bonjour</p>', $this->context('form.question.rich_text'));
        self::assertIsString($sanitized);
        self::assertStringNotContainsString('onclick', $sanitized);
        self::assertSame([], $handler->validateAnswer('<p>Bonjour</p>', $this->context('form.question.rich_text')));
        self::assertSame(['required'], $handler->validateAnswer('<p></p>', $this->context('form.question.rich_text', required: true)));
        self::assertSame(['too_long'], $handler->validateAnswer(str_repeat('a', 100_001), $this->context('form.question.rich_text')));
    }

    #[Test]
    public function richTextPipelineKeepsLargeAnswersAndStillRejectsAboveItsLimit(): void
    {
        $handler = $this->handler('form.question.rich_text');
        $context = $this->context('form.question.rich_text');

        // La normalisation précède la validation : elle ne doit plus couper à
        // 20 000 octets une réponse que le type accepte jusqu'à 100 000.
        $html = '<p>' . str_repeat('a', 30_000) . '</p>';
        $normalized = $handler->normalizeAnswer($html, $context);
        self::assertSame(strlen($html), strlen($normalized));
        self::assertSame([], $handler->validateAnswer($normalized, $context));

        // Au-delà du maximum du type, la validation refuse au lieu de couper.
        $tooLong = '<p>' . str_repeat('a', 100_001) . '</p>';
        $normalizedTooLong = $handler->normalizeAnswer($tooLong, $context);
        self::assertSame(strlen($tooLong), strlen($normalizedTooLong));
        self::assertSame(['too_long'], $handler->validateAnswer($normalizedTooLong, $context));
    }

    #[Test]
    public function ratingAcceptsOnlyIntegersInsideItsRange(): void
    {
        $handler = $this->handler('form.question.rating');
        $context = $this->context('form.question.rating', config: ['max' => 5]);

        self::assertSame(4, $handler->normalizeAnswer(4, $context));
        self::assertSame([], $handler->validateAnswer(4, $context));
        self::assertSame(['out_of_range'], $handler->validateAnswer(6, $context));
        self::assertSame(['required'], $handler->validateAnswer(null, $this->context('form.question.rating', required: true)));

        $this->expectRejection(fn () => $handler->normalizeAnswer(3.5, $context));
    }

    #[Test]
    public function sliderChecksBoundsAndStep(): void
    {
        $handler = $this->handler('form.question.slider');
        $context = $this->context('form.question.slider', config: ['min' => 0, 'max' => 10, 'step' => 2]);

        self::assertSame([], $handler->validateAnswer(6, $context));
        self::assertSame(['out_of_range'], $handler->validateAnswer(12, $context));
        self::assertSame(['invalid_step'], $handler->validateAnswer(5, $context));
        self::assertSame(['required'], $handler->validateAnswer(null, $this->context('form.question.slider', required: true)));

        $this->expectRejection(fn () => $handler->normalizeAnswer('6', $context));
    }

    #[Test]
    public function hiddenUsesItsConfiguredSourceAndNeverTrustsTheClient(): void
    {
        $handler = $this->handler('form.question.hidden');

        $fixed = $this->context('form.question.hidden', config: ['source' => 'fixed', 'value' => 'constant']);
        self::assertSame('constant', $handler->normalizeAnswer('client', $fixed));

        $contextSource = $this->context(
            'form.question.hidden',
            config: ['source' => 'context', 'value' => '', 'key' => 'campaign'],
            serverData: ['campaign' => 'printemps'],
        );
        self::assertSame('printemps', $handler->normalizeAnswer('client', $contextSource));

        $public = $handler->getPublicConfig(['config' => ['source' => 'fixed', 'value' => 'secret']], $fixed);
        self::assertArrayNotHasKey('value', $public);

        $this->expectRejection(fn () => $handler->normalizeConfig(['source' => 'client']));
        $this->expectRejection(fn () => $handler->normalizeConfig(['source' => 'context', 'key' => '']));
    }

    #[Test]
    public function staticVideoCanonicalizesKnownProviders(): void
    {
        $handler = $this->handler('form.static.video');

        self::assertSame(
            ['url' => 'https://www.youtube.com/embed/abcdefghijk'],
            $handler->normalizeConfig(['url' => 'https://www.youtube.com/watch?v=abcdefghijk']),
        );
        self::assertSame(['url' => ''], $handler->normalizeConfig([]));

        $this->expectRejection(fn () => $handler->normalizeConfig(['url' => 'https://example.com/video']));
    }

    #[Test]
    public function staticSpacerBoundsItsHeight(): void
    {
        $handler = $this->handler('form.static.spacer');

        self::assertSame(['height' => 32], $handler->normalizeConfig(['height' => 32]));
        self::assertSame(['height' => 16], $handler->normalizeConfig([]));

        $this->expectRejection(fn () => $handler->normalizeConfig(['height' => 2]));
        $this->expectRejection(fn () => $handler->normalizeConfig(['height' => 240]));
    }

    #[Test]
    public function captchaOnlyAcceptsThePowProvider(): void
    {
        $handler = $this->handler('form.technical.captcha');

        self::assertSame(['provider' => 'pow'], $handler->normalizeConfig([]));
        self::assertSame(['provider' => 'pow'], $handler->normalizeConfig(['provider' => 'pow']));

        $this->expectRejection(fn () => $handler->normalizeConfig(['provider' => 'recaptcha']));
    }

    private function handler(string $id): IFormQuestionType
    {
        $registry = new FormQuestionTypeRegistry($this->createApplication());
        $registry->registerProvider('plg_form', new FormQuestionCatalog());

        $handler = $registry->handler($id);
        self::assertNotNull($handler, $id);

        return $handler;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $serverData
     */
    private function context(
        string $type,
        bool $required = false,
        array $config = [],
        array $serverData = [],
    ): FormQuestionContext {
        return new FormQuestionContext(
            question: [
                'id' => '6cf58f2f-77be-4dbb-8780-9b172046b96d',
                'kind' => 'question',
                'type' => $type,
                'required' => $required,
                'config' => $config,
            ],
            content: ['schema_version' => 1, 'pages' => []],
            mode: FormRendererMode::CREATE,
            locale: 'fr',
            serverData: $serverData,
        );
    }

    private function expectRejection(callable $callback): void
    {
        try {
            $callback();
            self::fail('Une entrée invalide a été acceptée.');
        } catch (FormQuestionTypeException $exception) {
            self::assertNotSame('', $exception->errorCode);
        }
    }
}
