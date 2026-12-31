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

final class NativeQuestionTypesTest extends FrameworkTestCase
{
    #[Test]
    public function textTrimsAndEnforcesItsBoundedLength(): void
    {
        $handler = $this->handler('form.question.text');

        self::assertSame(['max_length' => 255], $handler->getDefaultConfig());
        self::assertSame(['max_length' => 10], $handler->normalizeConfig(['max_length' => 10]));
        self::assertSame('a', $handler->normalizeAnswer('  a  ', $this->context('form.question.text')));
        self::assertNull($handler->normalizeAnswer(null, $this->context('form.question.text')));

        self::assertSame(['required'], $handler->validateAnswer('', $this->context('form.question.text', required: true)));
        self::assertSame([], $handler->validateAnswer('a', $this->context('form.question.text', required: true)));
        self::assertSame(['too_long'], $handler->validateAnswer(str_repeat('a', 256), $this->context('form.question.text')));

        $this->expectRejection(fn () => $handler->normalizeAnswer(12, $this->context('form.question.text')));
    }

    #[Test]
    public function textareaAcceptsTenThousandCharacters(): void
    {
        $handler = $this->handler('form.question.textarea');

        self::assertSame(10_000, $handler->normalizeConfig([])['max_length']);
        self::assertSame([], $handler->validateAnswer(
            str_repeat('a', 10_000),
            $this->context('form.question.textarea', config: ['max_length' => 10_000]),
        ));
        self::assertSame(['too_long'], $handler->validateAnswer(
            str_repeat('a', 10_001),
            $this->context('form.question.textarea', config: ['max_length' => 10_000]),
        ));
    }

    #[Test]
    public function emailKeepsCaseAndRefusesInvalidAddresses(): void
    {
        $handler = $this->handler('form.question.email');

        self::assertSame('Jean@Example.COM', $handler->normalizeAnswer(' Jean@Example.COM ', $this->context('form.question.email')));
        self::assertSame([], $handler->validateAnswer('Jean@Example.COM', $this->context('form.question.email')));
        self::assertSame(['invalid_email'], $handler->validateAnswer('jean@', $this->context('form.question.email')));
        self::assertSame([], $handler->validateAnswer('', $this->context('form.question.email')));
        self::assertSame(['required'], $handler->validateAnswer('', $this->context('form.question.email', required: true)));
    }

    #[Test]
    public function numberKeepsZeroAsAPresentValueAndRejectsStrings(): void
    {
        $handler = $this->handler('form.question.number');

        self::assertSame([], $handler->validateAnswer(0, $this->context('form.question.number', required: true)));

        $integer = $this->context('form.question.number', config: ['integer' => true, 'min' => 0, 'max' => 10, 'step' => 1]);
        self::assertSame(5, $handler->normalizeAnswer(5, $integer));
        self::assertSame([], $handler->validateAnswer(5, $integer));
        self::assertSame(['out_of_range'], $handler->validateAnswer(11, $integer));
        self::assertSame(['invalid_step'], $handler->validateAnswer(5.5, $integer));

        $this->expectRejection(fn () => $handler->normalizeAnswer('5', $integer));
        $this->expectRejection(fn () => $handler->normalizeAnswer(5.5, $integer));
        $this->expectRejection(fn () => $handler->normalizeAnswer(INF, $this->context('form.question.number')));
    }

    #[Test]
    public function numberConfigurationBoundsAreChecked(): void
    {
        $handler = $this->handler('form.question.number');

        $this->expectRejection(fn () => $handler->normalizeConfig(['min' => 10, 'max' => 5]));
        $this->expectRejection(fn () => $handler->normalizeConfig(['step' => 0]));
        $this->expectRejection(fn () => $handler->normalizeConfig(['unknown' => true]));
    }

    #[Test]
    public function selectUsesStaticOptionsAndRefusesDisabledOnes(): void
    {
        $handler = $this->handler('form.question.select');
        $context = $this->context('form.question.select', config: $this->optionSource());

        self::assertSame([], $handler->validateAnswer('morning', $context));
        self::assertSame(['invalid_option'], $handler->validateAnswer('evening', $context));
        self::assertSame(['invalid_option'], $handler->validateAnswer('absent', $context));
        self::assertSame(['required'], $handler->validateAnswer(null, $this->context('form.question.select', required: true)));
        self::assertSame([], $handler->validateAnswer(null, $context));
        self::assertSame('morning', $handler->normalizeAnswer('morning', $context));
    }

    #[Test]
    public function dynamicOptionsComeFromThePreparedContext(): void
    {
        $handler = $this->handler('form.question.select');
        $context = $this->context(
            'form.question.select',
            config: ['options_source' => ['mode' => 'automation', 'scenario_key' => 'workshop-events']],
            options: [['value' => 'event_1', 'label' => '12 janvier', 'disabled' => false]],
        );

        self::assertSame([], $handler->validateAnswer('event_1', $context));
        self::assertSame(['invalid_option'], $handler->validateAnswer('event_2', $context));
        self::assertSame(['invalid_option'], $handler->validateAnswer('event_1', $this->context(
            'form.question.select',
            config: ['options_source' => ['mode' => 'automation', 'scenario_key' => 'workshop-events']],
        )));
    }

    #[Test]
    public function checkboxKeepsSelectionOrderAndDeduplicates(): void
    {
        $handler = $this->handler('form.question.checkbox');
        $context = $this->context('form.question.checkbox', config: $this->optionSource());

        self::assertSame([], $handler->getDefaultAnswer([]));
        self::assertSame(['evening', 'morning'], $handler->normalizeAnswer(['evening', 'morning', 'evening'], $context));
        self::assertSame([], $handler->normalizeAnswer(null, $context));
        self::assertSame(['invalid_option'], $handler->validateAnswer(['morning', 'evening'], $context));
        self::assertSame([], $handler->validateAnswer(['morning'], $context));
        self::assertSame(['required'], $handler->validateAnswer([], $this->context('form.question.checkbox', required: true)));
    }

    #[Test]
    public function optionSourcesAreStrictAndExclusive(): void
    {
        $handler = $this->handler('form.question.select');

        $careful = $handler->normalizeConfig($this->optionSource());
        self::assertSame('morning', $careful['options_source']['options'][0]['value']);

        foreach ([
            ['mode' => 'static', 'options' => [], 'scenario_key' => 'x'],
            ['mode' => 'static', 'options' => [['value' => 'a', 'label' => 'A'], ['value' => 'a', 'label' => 'B']]],
            ['mode' => 'automation', 'scenario_key' => 'Invalid Key'],
            ['mode' => 'other'],
        ] as $source) {
            $this->expectRejection(fn () => $handler->normalizeConfig(['options_source' => $source]));
        }
    }

    #[Test]
    public function staticTypesCarryNoAnswerAndKeepTheirPresentationConfig(): void
    {
        $heading = $this->handler('form.static.heading');
        self::assertSame(['level' => 'h2'], $heading->getDefaultConfig());
        self::assertSame(['level' => 'h4'], $heading->normalizeConfig(['level' => 'h4']));
        $this->expectRejection(fn () => $heading->normalizeConfig(['level' => 'h1']));

        $separator = $this->handler('form.static.separator');
        self::assertSame(['spacing' => 'large'], $separator->normalizeConfig(['spacing' => 'large']));
        $this->expectRejection(fn () => $separator->normalizeConfig(['spacing' => '10px']));

        $text = $this->handler('form.static.text');
        self::assertSame([], $text->normalizeConfig([]));
        $this->expectRejection(fn () => $text->normalizeConfig(['css' => 'color:red']));
    }

    #[Test]
    public function submitRequiresALocalizedLabel(): void
    {
        $handler = $this->handler('form.technical.submit');

        self::assertSame(
            ['label' => ['fr' => 'Envoyer', 'en' => 'Send'], 'variant' => 'secondary'],
            $handler->normalizeConfig(['label' => ['fr' => 'Envoyer', 'en' => 'Send'], 'variant' => 'secondary']),
        );

        // Un brouillon peut rester sans libellé ; la publication le refuse.
        self::assertSame(['label' => '', 'variant' => 'primary'], $handler->normalizeConfig(['label' => '']));

        foreach ([
            [],
            ['label' => []],
            ['label' => 'Envoyer', 'variant' => 'danger'],
            ['label' => 'Envoyer', 'extra' => true],
        ] as $config) {
            $this->expectRejection(fn () => $handler->normalizeConfig($config));
        }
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
     * @param list<array{value: string, label: string, disabled?: bool}> $options
     */
    private function context(
        string $type,
        bool $required = false,
        array $config = [],
        array $options = [],
        FormRendererMode $mode = FormRendererMode::CREATE,
    ): FormQuestionContext {
        $questionConfig = array_merge([
            'max_length' => 255,
            'options_source' => ['mode' => 'static', 'options' => []],
        ], $config);

        return new FormQuestionContext(
            question: [
                'id' => '6cf58f2f-77be-4dbb-8785-9b172046b96d',
                'kind' => 'question',
                'type' => $type,
                'required' => $required,
                'config' => $questionConfig,
            ],
            content: ['schema_version' => 1, 'pages' => []],
            mode: $mode,
            locale: 'fr',
            options: $options,
        );
    }

    /** @return array{options_source: array{mode: string, options: list<array{value: string, label: string, disabled: bool}>}} */
    private function optionSource(): array
    {
        return ['options_source' => [
            'mode' => 'static',
            'options' => [
                ['value' => 'morning', 'label' => 'Matin', 'disabled' => false],
                ['value' => 'evening', 'label' => 'Soir', 'disabled' => true],
            ],
        ]];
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
