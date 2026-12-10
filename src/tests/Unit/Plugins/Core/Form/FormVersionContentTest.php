<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Form\Definition\FormVersionContentCanonicalizer;
use YTassy\Tycms\CoreExts\Form\Definition\FormVersionContentDefaults;
use YTassy\Tycms\CoreExts\Form\Definition\FormVersionContentProjector;
use YTassy\Tycms\CoreExts\Form\Definition\FormVersionContentValidator;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionCatalog;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionTypeRegistry;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class FormVersionContentTest extends FrameworkTestCase
{
    #[Test]
    public function aNewContentIsAValidDraftWithOneButtonOnItsLastPage(): void
    {
        $content = $this->defaults()->createContent();
        $result = $this->validator()->validate($content, 'fr');

        self::assertTrue($result->isValid(), json_encode($result->errors()));
        self::assertSame([], $result->errors());
        self::assertCount(1, $content['pages']);
        self::assertSame('form.technical.submit', $content['pages'][0]['sections'][0]['elements'][1]['type']);
    }

    #[Test]
    public function publicationRequiresQuestionAndButtonLabels(): void
    {
        $content = $this->defaults()->createContent();

        // Le bouton reçoit un libellé par défaut ; on le vide pour vérifier que
        // la publication exige aussi le sien.
        $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = '';

        $result = $this->validator()->validate($content, 'fr', forPublication: true);

        self::assertFalse($result->isValid());
        self::assertCount(2, $this->errorsWith($result->errors(), 'label_required'));
    }

    #[Test]
    public function aCompletedContentIsPublishable(): void
    {
        $result = $this->validator()->validate($this->publishableContent(), 'fr', forPublication: true);

        self::assertTrue($result->isValid(), json_encode($result->errors()));
    }

    #[Test]
    public function aNonStoringFormRequiresASelectedScenarioAtPublication(): void
    {
        $content = $this->publishableContent();
        $content['settings']['store_responses'] = false;

        $draft = $this->validator()->validate($content, 'fr');
        self::assertTrue($draft->isValid(), json_encode($draft->errors()));

        $result = $this->validator()->validate($content, 'fr', forPublication: true);
        self::assertCount(1, $this->errorsWith($result->errors(), 'scenario_required'));
    }

    #[Test]
    public function aNonStoringFormCanBePublishedWithAScenarioAndCannotRequireOneResponse(): void
    {
        $content = $this->publishableContent();
        $content['settings']['store_responses'] = false;
        $content['automations']['submission_scenario'] = 'form_test_key';

        $result = $this->validator()->validate($content, 'fr', forPublication: true);
        self::assertTrue($result->isValid(), json_encode($result->errors()));

        $content['settings']['one_response_per_user'] = true;
        $result = $this->validator()->validate($content, 'fr', forPublication: true);
        self::assertCount(1, $this->errorsWith($result->errors(), 'responses_not_stored'));
    }

    #[Test]
    public function publicationRequiresATechnicalNamePerQuestion(): void
    {
        $content = $this->publishableContent();
        unset($content['pages'][0]['sections'][0]['elements'][0]['technical_name']);

        $result = $this->validator()->validate($content, 'fr', forPublication: true);

        self::assertFalse($result->isValid());
        self::assertCount(1, $this->errorsWith($result->errors(), 'technical_name_required'));
    }

    #[Test]
    public function technicalNamesAreUniqueAndWellFormed(): void
    {
        $content = $this->publishableContent();
        $content['pages'][0]['sections'][0]['elements'][0]['technical_name'] = 'Nom invalide';

        $result = $this->validator()->validate($content, 'fr');

        self::assertCount(1, $this->errorsWith($result->errors(), 'invalid_technical_name'));

        $content = $this->publishableContent();
        $question = $content['pages'][0]['sections'][0]['elements'][0];
        $question['id'] = $this->uuid();
        $content['pages'][0]['sections'][0]['elements'][] = $question;

        $result = $this->validator()->validate($content, 'fr');

        self::assertCount(1, $this->errorsWith($result->errors(), 'duplicate_technical_name'));
    }

    #[Test]
    public function uiOptionsAreValidated(): void
    {
        $content = $this->publishableContent();
        $content['pages'][0]['sections'][0]['elements'][0]['ui'] = [
            'cols' => 0,
            'size' => 'huge',
            'css_class' => 'deux classes',
            'placeholder' => 123,
        ];

        $result = $this->validator()->validate($content, 'fr');

        self::assertCount(2, $this->errorsWith($result->errors(), 'invalid_option'));
        self::assertCount(1, $this->errorsWith($result->errors(), 'invalid_css_class'));
        self::assertCount(1, $this->errorsWith($result->errors(), 'localized_invalid'));
    }

    #[Test]
    public function projectionResolvesTheLocalizedPlaceholder(): void
    {
        $content = $this->publishableContent();
        $content['pages'][0]['sections'][0]['elements'][0]['ui'] = [
            'placeholder' => ['fr' => 'Votre nom', 'en' => 'Your name'],
        ];

        $localize = static fn (mixed $value, string $locale): string => is_array($value)
            ? (string) ($value[$locale] ?? $value['fr'] ?? '')
            : (string) $value;

        $projected = $this->projector()->project($content, 'en', $localize);

        self::assertSame('Your name', $projected['pages'][0]['sections'][0]['elements'][0]['ui']['placeholder']);
    }

    #[Test]
    public function richTextIsSanitizedOnNormalizationAndProjection(): void
    {
        $content = $this->publishableContent();
        $content['pages'][0]['sections'][0]['elements'] = array_values(array_merge(
            [$content['pages'][0]['sections'][0]['elements'][0]],
            [[
                'id' => $this->uuid(),
                'kind' => 'static',
                'type' => 'form.static.html',
                'content' => [
                    'fr' => '<p>Bonjour <strong>vous</strong></p><script>alert(1)</script>',
                    'en' => '<p>Hello</p>',
                ],
                'help' => '',
                'ui' => [],
            ]],
            [$content['pages'][0]['sections'][0]['elements'][1]],
        ));

        $normalized = $this->validator()->normalize($content);
        $stored = $normalized['pages'][0]['sections'][0]['elements'][1]['content']['fr'];

        self::assertStringContainsString('<strong>vous</strong>', $stored);
        self::assertStringNotContainsString('<script', $stored);

        $localize = static fn (mixed $value, string $locale): string => is_array($value)
            ? (string) ($value[$locale] ?? '')
            : (string) $value;

        $projected = $this->projector()->project($normalized, 'fr', $localize);
        $rendered = $projected['pages'][0]['sections'][0]['elements'][1]['content'];

        self::assertStringContainsString('<strong>vous</strong>', $rendered);
        self::assertStringNotContainsString('<script', $rendered);
    }

    #[Test]
    public function generalOptionsAreValidated(): void
    {
        $content = $this->publishableContent();
        $content['settings']['max_width'] = 100;
        $content['settings']['background_color'] = 'rouge';
        $content['settings']['background_text'] = 'blue';
        $content['settings']['after_submit'] = ['mode' => 'redirect', 'redirect_path' => 'https://evil.test'];

        $codes = $this->validator()->validate($content, 'fr')->errorCodes();

        self::assertContains('invalid_option', $codes);
        self::assertContains('invalid_color', $codes);
        self::assertContains('invalid_redirect', $codes);
    }

    #[Test]
    public function projectionCarriesGeneralOptionsAndSanitizedMessage(): void
    {
        $content = $this->publishableContent();
        $content['settings']['max_width'] = 640;
        $content['settings']['background_color'] = '#000000';
        $content['settings']['background_text'] = 'light';
        $content['settings']['success_message'] = [
            'fr' => '<p>Merci</p><script>alert(1)</script>',
            'en' => '<p>Thanks</p>',
        ];
        $content['settings']['after_submit'] = ['mode' => 'redirect', 'redirect_path' => '/merci'];

        $normalized = $this->validator()->normalize($content);
        $localize = static fn (mixed $value, string $locale): string => is_array($value)
            ? (string) ($value[$locale] ?? '')
            : (string) $value;

        $settings = $this->projector()->project($normalized, 'fr', $localize)['settings'];

        self::assertSame(640, $settings['max_width']);
        self::assertSame('#000000', $settings['background_color']);
        self::assertSame('light', $settings['background_text']);
        self::assertSame(['mode' => 'redirect', 'redirect_path' => '/merci'], $settings['after_submit']);
        self::assertStringContainsString('<p>Merci</p>', $settings['success_message']);
        self::assertStringNotContainsString('<script', $settings['success_message']);
    }

    #[Test]
    public function envelopeRejectsUnknownPropertiesAndWrongSchema(): void
    {
        $content = $this->publishableContent();
        $content['extra'] = true;
        $content['schema_version'] = 2;

        $codes = $this->validator()->validate($content, 'fr')->errorCodes();

        self::assertContains('unknown_property', $codes);
        self::assertContains('invalid_schema_version', $codes);
    }

    #[Test]
    public function identifiersAreUniqueAndWellFormed(): void
    {
        $content = $this->publishableContent();
        $page = &$content['pages'][0];
        $page['sections'][0]['elements'][1]['id'] = $page['sections'][0]['elements'][0]['id'];
        $page['sections'][0]['id'] = 'not-a-uuid';
        unset($page);

        $codes = $this->validator()->validate($content, 'fr')->errorCodes();

        self::assertContains('duplicate_id', $codes);
        self::assertContains('invalid_id', $codes);
    }

    #[Test]
    public function aTypeMustMatchTheNodeKind(): void
    {
        $content = $this->publishableContent();
        $content['pages'][0]['sections'][0]['elements'][0]['kind'] = 'static';

        self::assertContains(
            'kind_mismatch',
            $this->validator()->validate($content, 'fr')->errorCodes(),
        );
    }

    #[Test]
    public function unknownQuestionTypesAreReportedWithoutCrashing(): void
    {
        $content = $this->publishableContent();
        $content['pages'][0]['sections'][0]['elements'][0]['type'] = 'form.question.password';

        self::assertContains(
            'unknown_question_type',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );
    }

    #[Test]
    public function aStaticQuestionCannotCarryAnAnswer(): void
    {
        $content = $this->publishableContent();
        $content['pages'][0]['sections'][0]['elements'][0]['kind'] = 'static';
        $content['pages'][0]['sections'][0]['elements'][0]['type'] = 'form.static.text';
        $content['pages'][0]['sections'][0]['elements'][0]['content'] = 'Bonjour';
        $content['pages'][0]['sections'][0]['elements'][0]['required'] = false;

        self::assertContains(
            'unknown_property',
            $this->validator()->validate($content, 'fr')->errorCodes(),
        );
    }

    #[Test]
    public function optionsAreRequiredOnPublicationOnly(): void
    {
        $content = $this->publishableContent();
        $content['pages'][0]['sections'][0]['elements'][0]['type'] = 'form.question.select';
        $content['pages'][0]['sections'][0]['elements'][0]['config'] = [
            'options_source' => ['mode' => 'static', 'options' => []],
        ];

        $draft = $this->validator()->validate($content, 'fr');
        self::assertTrue($draft->isValid(), json_encode($draft->errors()));

        self::assertContains(
            'options_required',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );
    }

    #[Test]
    public function theSubmitButtonMustBeUniqueAndLast(): void
    {
        $content = $this->publishableContent();
        $button = $content['pages'][0]['sections'][0]['elements'][1];
        $content['pages'][0]['sections'][0]['elements'][] = $button;

        $codes = $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes();
        self::assertContains('submit_multiple', $codes);
    }

    #[Test]
    public function aContentWithoutSubmitButtonIsPublishable(): void
    {
        $content = $this->publishableContent();
        $content['pages'][0]['sections'][0]['elements'] = array_values(array_filter(
            $content['pages'][0]['sections'][0]['elements'],
            static fn (array $element): bool => $element['type'] !== 'form.technical.submit',
        ));

        $result = $this->validator()->validate($content, 'fr', forPublication: true);

        self::assertTrue($result->isValid(), json_encode($result->errors()));
    }

    #[Test]
    public function aRuleCannotReadAControlledOrHideableQuestion(): void
    {
        $content = $this->publishableContent();
        $page = &$content['pages'][0];
        $section = &$page['sections'][0];
        $readId = $section['elements'][0]['id'];
        $controlledId = $section['elements'][0]['id'];
        unset($page, $section);

        // La même question est lue et calculée : la publication doit refuser.
        $content['rules'] = [[
            'id' => $this->uuid(),
            'enabled' => true,
            'when' => ['question' => $readId, 'operator' => 'is_not_empty'],
            'then' => [['action' => 'set_value', 'target' => $controlledId, 'value' => 'x']],
        ]];

        $draft = $this->validator()->validate($content, 'fr');
        self::assertTrue($draft->isValid(), json_encode($draft->errors()));

        self::assertContains(
            'forbidden_dependency',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );
    }

    #[Test]
    public function aRuleCannotHideTheSubmitButton(): void
    {
        $content = $this->publishableContent();
        $buttonId = $content['pages'][0]['sections'][0]['elements'][1]['id'];
        $content['rules'] = [[
            'id' => $this->uuid(),
            'enabled' => false,
            'when' => ['question' => $content['pages'][0]['sections'][0]['elements'][0]['id'], 'operator' => 'eq', 'value' => 'cache'],
            'then' => [['action' => 'hide', 'target' => $buttonId]],
        ]];

        self::assertContains(
            'submit_hidden',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );
    }

    #[Test]
    public function ruleOperatorsAndTargetsAreValidated(): void
    {
        $content = $this->publishableContent();
        $questionId = $content['pages'][0]['sections'][0]['elements'][0]['id'];
        $content['rules'] = [[
            'id' => $this->uuid(),
            'enabled' => true,
            'when' => ['all' => [
                ['question' => $questionId, 'operator' => 'regex', 'value' => 'x'],
                ['question' => $this->uuid(), 'operator' => 'eq', 'value' => 'x'],
                ['question' => $questionId, 'operator' => 'is_empty', 'value' => 'inutile'],
            ]],
            'then' => [['action' => 'delete', 'target' => $questionId]],
        ]];

        $codes = $this->validator()->validate($content, 'fr')->errorCodes();

        self::assertContains('unknown_operator', $codes);
        self::assertContains('unknown_question', $codes);
        self::assertContains('unexpected_property', $codes);
        self::assertContains('unknown_action', $codes);
    }

    #[Test]
    public function evaluationCoordinatesAreBounded(): void
    {
        $content = $this->publishableContent();
        $content['evaluation'] = [
            'axes' => [['id' => 'autonomy', 'label' => 'Autonomie', 'coefficient' => 2]],
            'options' => [['id' => 'fully', 'label' => 'Tout à fait', 'score' => 1, 'confidence' => 1]],
        ];

        self::assertTrue($this->validator()->validate($content, 'fr')->isValid());

        $content['evaluation']['options'][0]['score'] = 1.5;
        $content['evaluation']['axes'][0]['coefficient'] = -1;

        $codes = $this->validator()->validate($content, 'fr')->errorCodes();
        self::assertContains('invalid_score', $codes);
        self::assertContains('invalid_coefficient', $codes);
    }

    #[Test]
    public function canonicalFormIsOrderIndependentAndStable(): void
    {
        $first = ['b' => 1, 'a' => ['d' => 2, 'c' => [3, 1]]];
        $second = ['a' => ['c' => [3, 1], 'd' => 2], 'b' => 1];

        self::assertSame(
            FormVersionContentCanonicalizer::encode($first),
            FormVersionContentCanonicalizer::encode($second),
        );
        self::assertSame(
            FormVersionContentCanonicalizer::hash($first),
            FormVersionContentCanonicalizer::hash($second),
        );
        self::assertSame(64, strlen(FormVersionContentCanonicalizer::hash($first)));
    }

    #[Test]
    public function projectionResolvesTextsAndHidesInternalConfiguration(): void
    {
        $content = $this->publishableContent();
        $content['pages'][0]['title'] = ['fr' => 'Coordonnées', 'en' => 'Contact'];
        $content['pages'][0]['sections'][0]['title'] = ['fr' => 'Vous', 'en' => 'You'];
        $content['settings']['success_message'] = ['fr' => 'Merci', 'en' => 'Thanks'];

        $projected = (new FormVersionContentProjector($this->registry()))->project(
            $content,
            'en',
            static fn (mixed $value, string $locale): string => is_array($value)
                ? (string) ($value[$locale] ?? '')
                : (string) $value,
        );

        self::assertSame('Contact', $projected['pages'][0]['title']);
        self::assertSame('You', $projected['pages'][0]['sections'][0]['title']);
        self::assertSame('Thanks', $projected['settings']['success_message']);
        self::assertSame('Send', $projected['pages'][0]['sections'][0]['elements'][1]['config']['label']);
        self::assertArrayNotHasKey('automations', $projected);
        self::assertArrayNotHasKey('require_authentication', $projected['settings']);
    }

    #[Test]
    public function ruleValueActionsAreCheckedAgainstTheTargetType(): void
    {
        $content = $this->publishableContent();
        $textId = $content['pages'][0]['sections'][0]['elements'][0]['id'];
        $email = $this->questionElement('form.question.email', 'E-mail', 'email_action', [
            'max_length' => 254,
        ]);
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$email]);
        $content['rules'] = [[
            'id' => $this->uuid(),
            'enabled' => true,
            'when' => ['question' => $textId, 'operator' => 'is_not_empty'],
            'then' => [[
                'action' => 'set_value',
                'target' => $email['id'],
                'value' => 'pas-un-email',
            ]],
        ]];

        $draft = $this->validator()->validate($content, 'fr');
        self::assertTrue($draft->isValid(), json_encode($draft->errors()));

        self::assertContains(
            'invalid_action_value',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );

        $content['rules'][0]['then'][0]['value'] = 'jean@example.test';
        $published = $this->validator()->validate($content, 'fr', forPublication: true);
        self::assertTrue($published->isValid(), json_encode($published->errors()));
    }

    #[Test]
    public function hiddenFixedOrContextFieldsCannotBeControlled(): void
    {
        foreach (['fixed', 'context'] as $source) {
            $content = $this->publishableContent();
            $textId = $content['pages'][0]['sections'][0]['elements'][0]['id'];
            $hidden = $this->questionElement('form.question.hidden', 'Contexte', 'contexte_' . $source, [
                'source' => $source,
                'value' => 'x',
                'key' => $source === 'context' ? 'campaign' : '',
                'max_length' => 2_048,
            ]);
            array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$hidden]);
            $content['rules'] = [[
                'id' => $this->uuid(),
                'enabled' => true,
                'when' => ['question' => $textId, 'operator' => 'is_not_empty'],
                'then' => [['action' => 'set_value', 'target' => $hidden['id'], 'value' => 'calculé']],
            ]];

            self::assertContains(
                'hidden_value_not_controllable',
                $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
                $source,
            );
        }
    }

    #[Test]
    public function aControlledHiddenFieldAcceptsOnlyAString(): void
    {
        $content = $this->publishableContent();
        $textId = $content['pages'][0]['sections'][0]['elements'][0]['id'];
        $hidden = $this->questionElement('form.question.hidden', 'Contexte', 'contexte_controle', [
            'source' => 'controlled',
            'value' => '',
            'key' => '',
            'max_length' => 2_048,
        ]);
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$hidden]);
        $content['rules'] = [[
            'id' => $this->uuid(),
            'enabled' => true,
            'when' => ['question' => $textId, 'operator' => 'is_not_empty'],
            'then' => [['action' => 'set_value', 'target' => $hidden['id'], 'value' => 42]],
        ]];

        self::assertContains(
            'invalid_action_value',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );

        $content['rules'][0]['then'][0]['value'] = 'calculé';
        $published = $this->validator()->validate($content, 'fr', forPublication: true);
        self::assertTrue($published->isValid(), json_encode($published->errors()));
    }

    #[Test]
    public function copyValueRequiresCompatibleTypesAndAQuestionTarget(): void
    {
        $content = $this->publishableContent();
        $textId = $content['pages'][0]['sections'][0]['elements'][0]['id'];
        $number = $this->questionElement('form.question.number', 'Nombre', 'nombre_action', [
            'integer' => true,
            'min' => 0,
            'max' => 10,
            'step' => 1,
        ]);
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$number]);
        $content['rules'] = [[
            'id' => $this->uuid(),
            'enabled' => true,
            'when' => ['question' => $textId, 'operator' => 'is_not_empty'],
            'then' => [['action' => 'copy_value', 'target' => $number['id'], 'source' => $textId]],
        ]];

        self::assertContains(
            'incompatible_copy',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );

        // Une cible technique n'est pas une question contrôlable.
        $content['rules'][0]['then'][0] = [
            'action' => 'set_value',
            'target' => $content['pages'][0]['sections'][0]['elements'][2]['id'],
            'value' => 'x',
        ];
        self::assertContains(
            'invalid_action_target',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );
    }

    #[Test]
    public function aConditionCannotReadAHiddenField(): void
    {
        $content = $this->publishableContent();
        $hidden = $this->questionElement('form.question.hidden', 'Contexte', 'contexte_lecture', [
            'source' => 'fixed',
            'value' => 'x',
            'key' => '',
            'max_length' => 2_048,
        ]);
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$hidden]);
        $content['rules'] = [[
            'id' => $this->uuid(),
            'enabled' => true,
            'when' => ['question' => $hidden['id'], 'operator' => 'is_not_empty'],
            'then' => [['action' => 'hide', 'target' => $content['pages'][0]['sections'][0]['elements'][0]['id']]],
        ]];

        self::assertContains(
            'forbidden_dependency',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );
    }

    #[Test]
    public function ruleOperatorsMustMatchTheQuestionType(): void
    {
        $content = $this->publishableContent();
        $number = $this->questionElement('form.question.number', 'Nombre', 'nombre_operateur', [
            'integer' => true, 'min' => 0, 'max' => 10, 'step' => 1,
        ]);
        $checkbox = $this->questionElement('form.question.checkbox', 'Cases', 'cases_operateur', [
            'options_source' => ['mode' => 'static', 'options' => [
                ['value' => 'x', 'label' => 'X', 'disabled' => false],
            ]],
        ]);
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$number, $checkbox]);
        $content['rules'] = [
            [
                'id' => $this->uuid(),
                'enabled' => true,
                'when' => ['question' => $number['id'], 'operator' => 'contains', 'value' => 'x'],
                'then' => [],
            ],
            [
                'id' => $this->uuid(),
                'enabled' => true,
                'when' => ['question' => $checkbox['id'], 'operator' => 'eq', 'value' => 'x'],
                'then' => [],
            ],
        ];

        $codes = $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes();
        self::assertContains('operator_not_supported', $codes);
        self::assertCount(2, $this->errorsWith(
            $this->validator()->validate($content, 'fr', forPublication: true)->errors(),
            'operator_not_supported',
        ));
    }

    #[Test]
    public function copyValueRejectsAHiddenSource(): void
    {
        $content = $this->publishableContent();
        $textId = $content['pages'][0]['sections'][0]['elements'][0]['id'];
        $source = $this->questionElement('form.question.text', 'Source', 'source_lisible', ['max_length' => 255]);
        $hidden = $this->questionElement('form.question.hidden', 'Contexte', 'contexte_source', [
            'source' => 'fixed', 'value' => 'x', 'key' => '', 'max_length' => 2048,
        ]);
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$source, $hidden]);
        $content['rules'] = [[
            'id' => $this->uuid(),
            'enabled' => true,
            'when' => ['question' => $source['id'], 'operator' => 'is_not_empty'],
            'then' => [['action' => 'copy_value', 'target' => $textId, 'source' => $hidden['id']]],
        ]];

        $errors = $this->errorsWith(
            $this->validator()->validate($content, 'fr', forPublication: true)->errors(),
            'forbidden_dependency',
        );

        self::assertNotEmpty($errors);
        self::assertSame('hidden_source', $errors[0]['params']['reason']);
    }

    #[Test]
    public function copyValueRejectsAHiddenFixedOrContextTarget(): void
    {
        foreach (['fixed', 'context'] as $source) {
            $content = $this->publishableContent();
            $textId = $content['pages'][0]['sections'][0]['elements'][0]['id'];
            $hidden = $this->questionElement('form.question.hidden', 'Contexte', 'contexte_cible_' . $source, [
                'source' => $source,
                'value' => 'x',
                'key' => $source === 'context' ? 'campaign' : '',
                'max_length' => 2048,
            ]);
            array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$hidden]);
            $content['rules'] = [[
                'id' => $this->uuid(),
                'enabled' => true,
                'when' => ['question' => $textId, 'operator' => 'is_not_empty'],
                'then' => [['action' => 'copy_value', 'target' => $hidden['id'], 'source' => $textId]],
            ]];

            self::assertContains(
                'hidden_value_not_controllable',
                $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
                $source,
            );
        }
    }

    #[Test]
    public function setValueOnOptionsRequiresAnExistingActiveOption(): void
    {
        $content = $this->publishableContent();
        $textId = $content['pages'][0]['sections'][0]['elements'][0]['id'];
        $select = $this->questionElement('form.question.select', 'Choix', 'choix_calcule', [
            'options_source' => ['mode' => 'static', 'options' => [
                ['value' => 'a', 'label' => 'A', 'disabled' => false],
                ['value' => 'b', 'label' => 'B', 'disabled' => true],
            ]],
        ]);
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$select]);
        $content['rules'] = [[
            'id' => $this->uuid(),
            'enabled' => true,
            'when' => ['question' => $textId, 'operator' => 'is_not_empty'],
            'then' => [['action' => 'set_value', 'target' => $select['id'], 'value' => 'z']],
        ]];

        $unknown = $this->errorsWith(
            $this->validator()->validate($content, 'fr', forPublication: true)->errors(),
            'invalid_action_value',
        );
        self::assertNotEmpty($unknown);
        self::assertContains('invalid_option', $unknown[0]['params']['codes']);

        $content['rules'][0]['then'][0]['value'] = 'b';
        $disabled = $this->errorsWith(
            $this->validator()->validate($content, 'fr', forPublication: true)->errors(),
            'invalid_action_value',
        );
        self::assertNotEmpty($disabled);
        self::assertContains('invalid_option', $disabled[0]['params']['codes']);

        $content['rules'][0]['then'][0]['value'] = 'a';
        $valid = $this->validator()->validate($content, 'fr', forPublication: true);
        self::assertTrue($valid->isValid(), json_encode($valid->errors()));
    }

    #[Test]
    public function betweenRequiresARangeObject(): void
    {
        $content = $this->publishableContent();
        $textId = $content['pages'][0]['sections'][0]['elements'][0]['id'];
        $number = $this->questionElement('form.question.number', 'Nombre', 'nombre_intervalle', [
            'integer' => true, 'min' => 0, 'max' => 10, 'step' => 1,
        ]);
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$number]);
        $content['rules'] = [[
            'id' => $this->uuid(),
            'enabled' => true,
            'when' => [
                'question' => $number['id'],
                'operator' => 'between',
                'value' => ['min' => 1],
            ],
            'then' => [],
        ]];

        self::assertContains(
            'invalid_range',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );

        $content['rules'][0]['when']['value'] = ['min' => 1, 'max' => 3];
        $valid = $this->validator()->validate($content, 'fr', forPublication: true);
        self::assertTrue($valid->isValid(), json_encode($valid->errors()));
    }

    #[Test]
    public function operatorSupportAlsoCoversLegalDatetimeAndSelect(): void
    {
        $content = $this->publishableContent();
        $textId = $content['pages'][0]['sections'][0]['elements'][0]['id'];
        $legal = $this->questionElement('form.question.legal', 'Consentement', 'legal_operateur', [
            'text' => ['fr' => 'J’accepte.'],
        ]);
        $datetime = $this->questionElement('form.question.datetime', 'Date', 'date_operateur', [
            'mode' => 'date', 'min' => null, 'max' => null,
        ]);
        $select = $this->questionElement('form.question.select', 'Choix', 'choix_operateur', [
            'options_source' => ['mode' => 'static', 'options' => [
                ['value' => 'a', 'label' => 'A', 'disabled' => false],
            ]],
        ]);
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$legal, $datetime, $select]);
        $content['rules'] = [
            [
                'id' => $this->uuid(), 'enabled' => true,
                'when' => ['question' => $legal['id'], 'operator' => 'lt', 'value' => 1],
                'then' => [],
            ],
            [
                'id' => $this->uuid(), 'enabled' => true,
                'when' => ['question' => $datetime['id'], 'operator' => 'contains', 'value' => 'x'],
                'then' => [],
            ],
            [
                'id' => $this->uuid(), 'enabled' => true,
                'when' => ['question' => $select['id'], 'operator' => 'between', 'value' => ['min' => 'a', 'max' => 'b']],
                'then' => [],
            ],
        ];

        self::assertCount(
            3,
            $this->errorsWith(
                $this->validator()->validate($content, 'fr', forPublication: true)->errors(),
                'operator_not_supported',
            ),
        );
    }

    #[Test]
    public function aDisabledRuleIsStillCheckedForForbiddenDependencies(): void
    {
        $content = $this->publishableContent();
        $textId = $content['pages'][0]['sections'][0]['elements'][0]['id'];
        $content['rules'] = [[
            'id' => $this->uuid(),
            'enabled' => false,
            'when' => ['question' => $textId, 'operator' => 'is_not_empty'],
            'then' => [['action' => 'set_value', 'target' => $textId, 'value' => 'x']],
        ]];

        self::assertContains(
            'forbidden_dependency',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );
    }

    #[Test]
    public function initialAnswersUseDefaultsAndEmptyCheckboxLists(): void
    {
        $content = $this->publishableContent();
        $question = &$content['pages'][0]['sections'][0]['elements'][0];
        $question['default'] = 'pré-rempli';
        unset($question);

        $answers = $this->defaults()->initialAnswers($content);
        $questionId = $content['pages'][0]['sections'][0]['elements'][0]['id'];

        self::assertSame('pré-rempli', $answers[$questionId]);
        self::assertArrayNotHasKey($content['pages'][0]['sections'][0]['elements'][1]['id'], $answers);
    }

    #[Test]
    public function normalizationWritesTheTypeDefaultsIntoTheContent(): void
    {
        $content = $this->publishableContent();
        $content['pages'][0]['sections'][0]['elements'][0]['config'] = [];

        $normalized = $this->validator()->normalize($content);

        self::assertSame(255, $normalized['pages'][0]['sections'][0]['elements'][0]['config']['max_length']);
        self::assertSame('primary', $normalized['pages'][0]['sections'][0]['elements'][1]['config']['variant']);
    }

    #[Test]
    public function captchaMustShareTheSubmitSectionAndRemainVisible(): void
    {
        $content = $this->publishableContent();
        $captcha = $this->captchaElement();
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$captcha]);

        $draft = $this->validator()->validate($content, 'fr');
        self::assertTrue($draft->isValid(), json_encode($draft->errors()));

        $published = $this->validator()->validate($content, 'fr', forPublication: true);
        self::assertTrue($published->isValid(), json_encode($published->errors()));

        // Un captcha isolé dans une autre section ne peut plus accompagner le bouton.
        $content['pages'][0]['sections'][] = [
            'id' => $this->uuid(),
            'kind' => 'section',
            'title' => '',
            'show_title' => false,
            'elements' => [$captcha],
        ];
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 1);

        self::assertContains(
            'captcha_not_with_submit',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );

        // Une règle qui masque l'élément rend la publication impossible.
        $content = $this->publishableContent();
        $captcha = $this->captchaElement();
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$captcha]);
        $content['rules'] = [[
            'id' => $this->uuid(),
            'enabled' => true,
            'when' => ['question' => $content['pages'][0]['sections'][0]['elements'][0]['id'], 'operator' => 'eq', 'value' => 'x'],
            'then' => [['action' => 'hide', 'target' => $captcha['id']]],
        ]];

        self::assertContains(
            'captcha_hidden',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );
    }

    #[Test]
    public function captchaWithoutSubmitIsRefusedOnPublicationOnly(): void
    {
        $content = $this->publishableContent();
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$this->captchaElement()]);
        $content['pages'][0]['sections'][0]['elements'] = array_values(array_filter(
            $content['pages'][0]['sections'][0]['elements'],
            static fn (array $element): bool => $element['type'] !== 'form.technical.submit',
        ));

        $draft = $this->validator()->validate($content, 'fr');
        self::assertTrue($draft->isValid(), json_encode($draft->errors()));

        self::assertContains(
            'captcha_requires_submit',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );
    }

    #[Test]
    public function aVersionCannotCarryTwoCaptchaElements(): void
    {
        $content = $this->publishableContent();
        array_splice(
            $content['pages'][0]['sections'][0]['elements'],
            1,
            0,
            [$this->captchaElement(), $this->captchaElement()],
        );

        self::assertContains(
            'captcha_multiple',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );
    }

    #[Test]
    public function legalConsentRequiresItsTextOnPublication(): void
    {
        $content = $this->publishableContent();
        $question = &$content['pages'][0]['sections'][0]['elements'][0];
        $question['type'] = 'form.question.legal';
        $question['config'] = ['text' => ''];
        unset($question);

        $draft = $this->validator()->validate($content, 'fr');
        self::assertTrue($draft->isValid(), json_encode($draft->errors()));

        self::assertContains(
            'legal_text_required',
            $this->validator()->validate($content, 'fr', forPublication: true)->errorCodes(),
        );

        $content['pages'][0]['sections'][0]['elements'][0]['config']['text'] = ['fr' => 'J’accepte.'];
        $published = $this->validator()->validate($content, 'fr', forPublication: true);
        self::assertTrue($published->isValid(), json_encode($published->errors()));
    }

    #[Test]
    public function initialAnswersSanitizeRichTextAndOmitHiddenFields(): void
    {
        $content = $this->publishableContent();
        $question = &$content['pages'][0]['sections'][0]['elements'][0];
        $question['type'] = 'form.question.rich_text';
        $question['config'] = ['max_length' => 100_000];
        $question['default'] = '<p onclick="x()">Bonjour</p>';
        unset($question);

        $hidden = [
            'id' => $this->uuid(),
            'kind' => 'question',
            'type' => 'form.question.hidden',
            'label' => 'Contexte',
            'help' => '',
            'required' => false,
            'default' => null,
            'technical_name' => 'contexte_interne',
            'validation' => [],
            'config' => ['source' => 'fixed', 'value' => 'secret', 'key' => '', 'max_length' => 2_048],
            'ui' => [],
        ];
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$hidden]);

        $answers = $this->defaults()->initialAnswers($content);
        $richId = $content['pages'][0]['sections'][0]['elements'][0]['id'];

        self::assertStringNotContainsString('onclick', (string) $answers[$richId]);
        self::assertArrayNotHasKey($hidden['id'], $answers);
    }

    private function registry(): FormQuestionTypeRegistry
    {
        $registry = new FormQuestionTypeRegistry($this->createApplication());
        $registry->registerProvider('plg_form', new FormQuestionCatalog());

        return $registry;
    }

    private function validator(): FormVersionContentValidator
    {
        return new FormVersionContentValidator($this->registry());
    }

    private function defaults(): FormVersionContentDefaults
    {
        return new FormVersionContentDefaults($this->registry());
    }

    private function projector(): FormVersionContentProjector
    {
        return new FormVersionContentProjector($this->registry());
    }

    /** @return array<string, mixed> */
    private function publishableContent(): array
    {
        $content = $this->defaults()->createContent();
        $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Votre nom';
        $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = ['fr' => 'Envoyer', 'en' => 'Send'];
        $content['settings']['success_message'] = ['fr' => 'Merci', 'en' => 'Thanks'];

        return $content;
    }

    /** @param list<array{path: string, code: string, params: array<string, mixed>}> $errors */
    private function errorsWith(array $errors, string $code): array
    {
        return array_values(array_filter($errors, static fn (array $error): bool => $error['code'] === $code));
    }

    /** @param array<string, mixed> $config @return array<string, mixed> */
    private function questionElement(string $type, string $label, string $technicalName, array $config): array
    {
        return [
            'id' => $this->uuid(),
            'kind' => 'question',
            'type' => $type,
            'label' => $label,
            'help' => '',
            'required' => false,
            'default' => null,
            'technical_name' => $technicalName,
            'validation' => [],
            'config' => $config,
            'ui' => [],
        ];
    }

    /** @return array<string, mixed> */
    private function captchaElement(): array
    {
        return [
            'id' => $this->uuid(),
            'kind' => 'technical',
            'type' => 'form.technical.captcha',
            'config' => ['provider' => 'pow'],
            'ui' => [],
        ];
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
