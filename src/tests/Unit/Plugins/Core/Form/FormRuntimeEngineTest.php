<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormRendererMode;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeContext;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionCatalog;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionTypeRegistry;
use YTassy\Tycms\CoreExts\Form\ExtensionApiAdapter\V1\FormRuntimeEngine;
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

    #[Test]
    public function hiddenQuestionsArePersistedAsNullWithoutRequiredErrors(): void
    {
        $content = $this->content();
        $content['rules'] = [[
            'id' => '11111111-1111-4111-8111-111111111111',
            'enabled' => true,
            'when' => ['question' => 'q-checkbox', 'operator' => 'is_empty'],
            'then' => [['action' => 'hide', 'target' => 'q-text']],
        ]];

        $result = $this->engine()->normalize(
            ['q-text' => null, 'q-select' => 'a'],
            $this->context($content),
        );

        self::assertSame(null, $result->answers()['q-text']);
        self::assertArrayNotHasKey('q-text', $result->errors());
    }

    #[Test]
    public function setValueOverridesAFalsifiedClientValue(): void
    {
        $content = $this->content();
        $content['rules'] = [[
            'id' => '11111111-1111-4111-8111-111111111111',
            'enabled' => true,
            'when' => ['question' => 'q-select', 'operator' => 'eq', 'value' => 'a'],
            'then' => [['action' => 'set_value', 'target' => 'q-text', 'value' => 'calculé']],
        ]];

        $result = $this->engine()->normalize(
            ['q-text' => 'valeur client', 'q-select' => 'a'],
            $this->context($content),
        );

        self::assertSame('calculé', $result->answers()['q-text']);
        self::assertTrue($result->isValid(), json_encode($result->errors()));
    }

    #[Test]
    public function copyValueOverridesAFalsifiedClientValueAndItsErrors(): void
    {
        $content = $this->content();
        $content['rules'] = [[
            'id' => '11111111-1111-4111-8111-111111111111',
            'enabled' => true,
            'when' => ['question' => 'q-email', 'operator' => 'is_not_empty'],
            'then' => [['action' => 'copy_value', 'target' => 'q-text', 'source' => 'q-email']],
        ]];

        $result = $this->engine()->normalize(
            ['q-text' => 'valeur client', 'q-email' => 'jean@example.test', 'q-select' => 'a'],
            $this->context($content),
        );

        self::assertSame('jean@example.test', $result->answers()['q-text']);
        self::assertArrayNotHasKey('q-text', $result->errors());
    }

    #[Test]
    public function aControlledHiddenFieldNeverUsesTheClientValue(): void
    {
        $content = $this->content();
        array_splice($content['pages'][0]['sections'][0]['elements'], 4, 0, [[
            'id' => 'q-hidden',
            'kind' => 'question',
            'type' => 'form.question.hidden',
            'label' => 'Contexte',
            'required' => false,
            'default' => null,
            'technical_name' => 'contexte',
            'config' => ['source' => 'controlled', 'value' => '', 'key' => '', 'max_length' => 2048],
            'validation' => [],
        ]]);
        $content['rules'] = [[
            'id' => '11111111-1111-4111-8111-111111111111',
            'enabled' => true,
            'when' => ['question' => 'q-select', 'operator' => 'eq', 'value' => 'a'],
            'then' => [['action' => 'set_value', 'target' => 'q-hidden', 'value' => 'calculé']],
        ]];

        $result = $this->engine()->normalize(
            ['q-text' => 'Jean', 'q-select' => 'a', 'q-hidden' => 'valeur client'],
            $this->context($content),
        );

        self::assertSame('calculé', $result->answers()['q-hidden']);
    }

    #[Test]
    public function ancestorVisibilityMasksDescendants(): void
    {
        $content = $this->content();
        $content['rules'] = [[
            'id' => '11111111-1111-4111-8111-111111111111',
            'enabled' => true,
            'when' => ['question' => 'q-select', 'operator' => 'eq', 'value' => 'a'],
            'then' => [['action' => 'hide', 'target' => 'section-1']],
        ]];

        $result = $this->engine()->normalize(
            ['q-text' => 'Jean', 'q-select' => 'a', 'q-email' => 'bad'],
            $this->context($content),
        );

        self::assertSame(null, $result->answers()['q-text']);
        self::assertSame(null, $result->answers()['q-email']);
        self::assertArrayNotHasKey('q-email', $result->errors());
    }

    #[Test]
    public function conditionsReadNormalizedValuesNotRawInput(): void
    {
        $content = $this->content();
        $content['rules'] = [[
            'id' => '11111111-1111-4111-8111-111111111111',
            'enabled' => true,
            'when' => ['question' => 'q-text', 'operator' => 'eq', 'value' => 'Jean'],
            'then' => [['action' => 'hide', 'target' => 'q-email']],
        ]];

        $result = $this->engine()->normalize(
            ['q-text' => '  Jean  ', 'q-select' => 'a', 'q-email' => 'x'],
            $this->context($content),
        );

        self::assertSame('Jean', $result->answers()['q-text']);
        self::assertSame(null, $result->answers()['q-email']);
    }

    #[Test]
    public function aConditionFalseKeepsTheClientValue(): void
    {
        $content = $this->content();
        $content['rules'] = [[
            'id' => '11111111-1111-4111-8111-111111111111',
            'enabled' => true,
            'when' => ['question' => 'q-select', 'operator' => 'eq', 'value' => 'non'],
            'then' => [['action' => 'set_value', 'target' => 'q-text', 'value' => 'auto']],
        ]];

        $result = $this->engine()->normalize(
            ['q-text' => 'client', 'q-select' => 'a'],
            $this->context($content),
        );

        self::assertSame('client', $result->answers()['q-text']);
    }

    #[Test]
    public function aDisabledValueRuleDoesNotControl(): void
    {
        $content = $this->content();
        $content['rules'] = [[
            'id' => '11111111-1111-4111-8111-111111111111',
            'enabled' => false,
            'when' => ['question' => 'q-checkbox', 'operator' => 'is_empty'],
            'then' => [['action' => 'set_value', 'target' => 'q-text', 'value' => 'auto']],
        ]];

        $result = $this->engine()->normalize(
            ['q-text' => 'client', 'q-select' => 'a'],
            $this->context($content),
        );

        self::assertSame('client', $result->answers()['q-text']);
    }

    #[Test]
    public function aControlledInvalidValueIsReported(): void
    {
        $content = $this->content();
        $content['rules'] = [[
            'id' => '11111111-1111-4111-8111-111111111111',
            'enabled' => true,
            'when' => ['question' => 'q-checkbox', 'operator' => 'is_empty'],
            'then' => [['action' => 'set_value', 'target' => 'q-email', 'value' => 'pas-un-email']],
        ]];

        $result = $this->engine()->normalize(
            ['q-text' => 'Jean', 'q-select' => 'a'],
            $this->context($content),
        );

        self::assertSame('pas-un-email', $result->answers()['q-email']);
        self::assertContains('invalid_email', $result->errors()['q-email']);
    }

    #[Test]
    public function aControlledRequiredValueCannotBeNull(): void
    {
        $content = $this->content();
        $content['rules'] = [[
            'id' => '11111111-1111-4111-8111-111111111111',
            'enabled' => true,
            'when' => ['question' => 'q-checkbox', 'operator' => 'is_empty'],
            'then' => [['action' => 'set_value', 'target' => 'q-text', 'value' => null]],
        ]];

        $result = $this->engine()->normalize(
            ['q-select' => 'a'],
            $this->context($content),
        );

        self::assertNull($result->answers()['q-text']);
        self::assertContains('required', $result->errors()['q-text']);
    }

    #[Test]
    public function hidingAPageMasksAllItsQuestions(): void
    {
        $content = $this->content();
        $content['pages'][] = [
            'id' => 'page-2',
            'kind' => 'page',
            'sections' => [[
                'id' => 'section-2',
                'kind' => 'section',
                'elements' => [[
                    'id' => 'q-last',
                    'kind' => 'question',
                    'type' => 'form.question.text',
                    'label' => 'Dernier',
                    'required' => true,
                    'default' => null,
                    'config' => ['max_length' => 255],
                    'validation' => [],
                ]],
            ]],
        ];
        $content['rules'] = [[
            'id' => '11111111-1111-4111-8111-111111111111',
            'enabled' => true,
            'when' => ['question' => 'q-select', 'operator' => 'eq', 'value' => 'a'],
            'then' => [['action' => 'hide', 'target' => 'page-2']],
        ]];

        $result = $this->engine()->normalize(
            ['q-text' => 'Jean', 'q-select' => 'a', 'q-last' => 'x'],
            $this->context($content),
        );

        self::assertNull($result->answers()['q-last']);
        self::assertArrayNotHasKey('q-last', $result->errors());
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
                'id' => 'page-1',
                'sections' => [[
                    'id' => 'section-1',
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
