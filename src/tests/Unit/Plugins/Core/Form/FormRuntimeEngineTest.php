<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormRendererMode;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Runtime\FormRuntimeContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Runtime\FormRuntimeEngine;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionCatalog;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionTypeRegistry;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class FormRuntimeEngineTest extends FrameworkTestCase
{
    #[Test]
    public function missingKeysUseTheVersionDefaultThenTheTypeDefault(): void
    {
        $result = $this->engine()->normalize(['q-select' => 'a'], $this->context());

        self::assertTrue($result->isValid(), json_encode($result->errors()));
        self::assertSame('défaut', $result->answers()['q-text']);
        self::assertNull($result->answers()['q-email']);
        self::assertSame('a', $result->answers()['q-select']);
        self::assertSame([], $result->answers()['q-checkbox']);
        self::assertArrayNotHasKey('submit', $result->answers());
    }

    #[Test]
    public function anExplicitNullClearsTheDefaultAndTriggersRequired(): void
    {
        $result = $this->engine()->normalize(['q-text' => null, 'q-select' => null], $this->context());

        self::assertNull($result->answers()['q-text']);
        self::assertContains('required', $result->errors()['q-text']);
        self::assertContains('required', $result->errors()['q-select']);
    }

    #[Test]
    public function unknownKeysAreReportedAndIgnored(): void
    {
        $result = $this->engine()->normalize(
            ['q-select' => 'a', 'submit' => 'x', 'inconnu' => 'y'],
            $this->context(),
        );

        self::assertContains('unknown_question', $result->errors()['submit']);
        self::assertContains('unknown_question', $result->errors()['inconnu']);
        self::assertArrayNotHasKey('inconnu', $result->answers());
    }

    #[Test]
    public function valuesAreNormalizedBeforeValidation(): void
    {
        $result = $this->engine()->normalize(
            ['q-text' => '  Jean  ', 'q-email' => 'jean@', 'q-select' => 'a'],
            $this->context(),
        );

        self::assertSame('Jean', $result->answers()['q-text']);
        self::assertContains('invalid_email', $result->errors()['q-email']);
    }

    #[Test]
    public function staticOptionsRejectAbsentOrDisabledChoices(): void
    {
        $disabled = $this->engine()->normalize(['q-text' => 'Jean', 'q-select' => 'b'], $this->context());
        self::assertContains('invalid_option', $disabled->errors()['q-select']);

        $unknown = $this->engine()->normalize(['q-text' => 'Jean', 'q-select' => 'z'], $this->context());
        self::assertContains('invalid_option', $unknown->errors()['q-select']);

        $checkbox = $this->engine()->normalize(
            ['q-text' => 'Jean', 'q-select' => 'a', 'q-checkbox' => ['x', 'z']],
            $this->context(),
        );
        self::assertContains('invalid_option', $checkbox->errors()['q-checkbox']);
    }

    #[Test]
    public function dynamicOptionsComeFromTheTrustedContext(): void
    {
        $content = $this->content();
        $content['pages'][0]['sections'][0]['elements'][2]['config']['options_source'] = [
            'mode' => 'automation',
            'scenario_key' => 'workshop-events',
        ];

        $context = new FormRuntimeContext(
            content: $content,
            mode: FormRendererMode::CREATE,
            locale: 'fr',
            optionsByQuestion: [
                'q-select' => [['value' => 'event_1', 'label' => '12 janvier', 'disabled' => false]],
            ],
        );

        $result = $this->engine()->normalize(['q-text' => 'Jean', 'q-select' => 'event_1'], $context);
        self::assertTrue($result->isValid(), json_encode($result->errors()));

        $refused = $this->engine()->normalize(['q-text' => 'Jean', 'q-select' => 'event_2'], $context);
        self::assertContains('invalid_option', $refused->errors()['q-select']);
    }

    #[Test]
    public function anUnavailableTypeIsReportedWithoutCrashing(): void
    {
        $content = $this->content();
        $content['pages'][0]['sections'][0]['elements'][1]['type'] = 'form.question.password';

        $result = $this->engine()->normalize(['q-text' => 'Jean', 'q-select' => 'a'], $this->context($content));

        self::assertContains('unavailable_type', $result->errors()['q-email']);
        self::assertNull($result->answers()['q-email']);
        self::assertFalse($result->isValid());
    }

    #[Test]
    public function everyQuestionAppearsExactlyOnceInTheAnswers(): void
    {
        $result = $this->engine()->normalize(['q-text' => 'Jean', 'q-select' => 'a'], $this->context());

        self::assertSame(['q-text', 'q-email', 'q-select', 'q-checkbox'], array_keys($result->answers()));
    }

    private function engine(): FormRuntimeEngine
    {
        $registry = new FormQuestionTypeRegistry($this->createApplication());
        $registry->registerProvider('plg_form', new FormQuestionCatalog());

        return new FormRuntimeEngine($registry);
    }

    private function context(?array $content = null): FormRuntimeContext
    {
        return new FormRuntimeContext(
            content: $content ?? $this->content(),
            mode: FormRendererMode::CREATE,
            locale: 'fr',
        );
    }

    /** @return array<string, mixed> */
    private function content(): array
    {
        return [
            'pages' => [[
                'sections' => [[
                    'elements' => [
                        [
                            'id' => 'q-text',
                            'kind' => 'question',
                            'type' => 'form.question.text',
                            'label' => 'Nom',
                            'required' => true,
                            'default' => 'défaut',
                            'config' => ['max_length' => 255],
                            'validation' => [],
                        ],
                        [
                            'id' => 'q-email',
                            'kind' => 'question',
                            'type' => 'form.question.email',
                            'label' => 'E-mail',
                            'required' => false,
                            'default' => null,
                            'config' => ['max_length' => 254],
                            'validation' => [],
                        ],
                        [
                            'id' => 'q-select',
                            'kind' => 'question',
                            'type' => 'form.question.select',
                            'label' => 'Choix',
                            'required' => true,
                            'default' => null,
                            'config' => ['options_source' => ['mode' => 'static', 'options' => [
                                ['value' => 'a', 'label' => 'A', 'disabled' => false],
                                ['value' => 'b', 'label' => 'B', 'disabled' => true],
                            ]]],
                            'validation' => [],
                        ],
                        [
                            'id' => 'q-checkbox',
                            'kind' => 'question',
                            'type' => 'form.question.checkbox',
                            'label' => 'Cases',
                            'required' => false,
                            'default' => null,
                            'config' => ['options_source' => ['mode' => 'static', 'options' => [
                                ['value' => 'x', 'label' => 'X', 'disabled' => false],
                                ['value' => 'y', 'label' => 'Y', 'disabled' => false],
                            ]]],
                            'validation' => [],
                        ],
                        [
                            'id' => 'submit',
                            'kind' => 'technical',
                            'type' => 'form.technical.submit',
                            'config' => ['label' => 'Envoyer', 'variant' => 'primary'],
                            'ui' => [],
                        ],
                    ],
                ]],
            ]],
            'rules' => [],
            'evaluation' => null,
        ];
    }
}
