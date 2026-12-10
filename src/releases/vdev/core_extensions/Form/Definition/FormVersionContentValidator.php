<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Definition;

use YTassy\Tycms\CoreExts\Form\Conditions\FormConditionValidator;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormNodeKind;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormContentFormat;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormQuestionTypeDefinition;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormQuestionTypeException;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormRendererMode;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionTypeRegistry;
use YTassy\Tycms\Lib\HtmlSanitizer\HtmlSanitizer;
use YTassy\Tycms\CoreExts\Form\Runtime\FormValidationResult;

/**
 * Valide le contenu d'une version de formulaire.
 *
 * Le contenu est le JSON stocké dans `form_versions.content`. Le
 * validateur ne lit ni la base, ni la requête, ni une ACL : il ne travaille
 * que sur ce contenu et le registre de types. La publication vérifie en plus
 * les textes obligatoires dans la langue par défaut, tandis qu'un brouillon
 * peut rester incomplet.
 */
final class FormVersionContentValidator
{
    public const SCHEMA_VERSION = 1;
    public const MAX_BYTES = 1_048_576;
    public const MAX_PAGES = 50;
    public const MAX_SECTIONS_PER_PAGE = 50;
    public const MAX_ELEMENTS_PER_SECTION = 100;
    public const MAX_ELEMENTS = 1_000;
    public const MAX_RULES = 200;
    public const MAX_RULE_DEPTH = 5;
    public const MAX_CONDITIONS = 1_000;
    public const MAX_ACTIONS_PER_RULE = 20;
    public const MAX_LIST_VALUES = 100;
    public const MAX_TEXT_LENGTH = 255;

    private const UUID_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/';
    private const AXIS_OPTION_PATTERN = '/\A[a-z][a-z0-9_-]{0,63}\z/';
    private const SCENARIO_PATTERN = '/\A[a-z][a-z0-9_-]{0,63}\z/';

    private const ACTIONS = ['show', 'hide', 'set_value', 'copy_value'];

    private const OPERATORS = [
        'eq', 'neq', 'is_empty', 'is_not_empty',
        'lt', 'lte', 'gt', 'gte', 'between',
        'in', 'not_in',
        'contains', 'not_contains', 'starts_with', 'not_starts_with', 'ends_with', 'not_ends_with',
        'contains_any', 'contains_all', 'excludes',
    ];

    private const NO_VALUE_OPERATORS = ['is_empty', 'is_not_empty'];

    /** Types natifs dont la famille d'opérateurs est connue. */
    private const NATIVE_QUESTION_TYPES = [
        'form.question.text',
        'form.question.textarea',
        'form.question.number',
        'form.question.email',
        'form.question.telephone',
        'form.question.url',
        'form.question.color',
        'form.question.country',
        'form.question.datetime',
        'form.question.rich_text',
        'form.question.rating',
        'form.question.slider',
        'form.question.legal',
        'form.question.hidden',
        'form.question.select',
        'form.question.radio',
        'form.question.checkbox',
    ];
    private const LIST_OPERATORS = ['in', 'not_in', 'contains_any', 'contains_all', 'excludes'];
    private const TEXT_OPERATORS = [
        'contains', 'not_contains', 'starts_with', 'not_starts_with', 'ends_with', 'not_ends_with',
    ];

    public function __construct(private readonly FormQuestionTypeRegistry $types)
    {
    }

    public function validate(
        array $content,
        string $defaultLocale,
        bool $forPublication = false,
    ): FormValidationResult {
        $result = new FormValidationResult();

        $this->validateSize($content, $result);
        $this->validateEnvelope($content, $result);

        if (!$result->isValid()) {
            return $result;
        }

        $settings = $content['settings'];
        $this->validateSettings($settings, $defaultLocale, $forPublication, $result);

        $index = new FormVersionContentIndex();
        $submit = [];
        $captcha = [];
        $this->validatePages($content, $index, $submit, $captcha, $defaultLocale, $forPublication, $result);

        foreach ($index->duplicates() as $duplicate) {
            $result->addError($duplicate['path'], 'duplicate_id', ['kind' => $duplicate['kind']->value]);
        }

        $this->validateRules($content['rules'], $index, $result);
        $this->validateEvaluation($content['evaluation'], $result);
        $this->validateAutomations($content['automations'], $result);

        if ($forPublication
            && ($settings['store_responses'] ?? true) === false
            && !is_string($content['automations']['submission_scenario'] ?? null)) {
            $result->addError('automations.submission_scenario', 'scenario_required');
        }

        if ($forPublication
            && $this->hasAutomationOptions($content)
            && !is_string($content['automations']['display_scenario'] ?? null)) {
            $result->addError('automations.display_scenario', 'display_scenario_required');
        }

        // Les dépendances interdites et l'invariant du bouton utilisent les
        // références rassemblées par les règles : ils passent après elles.
        $analysis = new FormRuleAnalysis();
        $this->analyseRules($content['rules'], $index, $analysis, $forPublication, $result);
        (new FormConditionValidator($this->types))->validate(
            $content,
            $index,
            $defaultLocale,
            $forPublication,
            $result,
        );
        $this->validateSubmissionButton($submit, $content, $analysis, $forPublication, $result);
        $this->validateCaptcha($captcha, $submit, $content, $analysis, $forPublication, $result);

        return $result;
    }

    /**
     * Normalise les configurations de type d'un contenu structurellement valide.
     *
     * @param array<string, mixed> $content
     * @return array<string, mixed>
     */
    public function normalize(array $content): array
    {
        foreach ($content['pages'] as $pageIndex => $page) {
            foreach ($page['sections'] as $sectionIndex => $section) {
                foreach ($section['elements'] as $elementIndex => $element) {
                    $definition = $this->types->find($element['type']);
                    $handler = $this->types->handler($element['type']);

                    if ($definition === null || $handler === null) {
                        continue;
                    }

                    $content['pages'][$pageIndex]['sections'][$sectionIndex]['elements'][$elementIndex]['config']
                        = $handler->normalizeConfig($element['config'] ?? []);

                    // Le texte riche est purifié avant le hash et l'écriture :
                    // deux saisies équivalentes produisent la même version.
                    if ($definition->contentKey === 'content'
                        && $definition->contentFormat === FormContentFormat::HTML) {
                        $content['pages'][$pageIndex]['sections'][$sectionIndex]['elements'][$elementIndex]['content']
                            = $this->sanitizeLocalized($element['content'] ?? '');
                    }
                }
            }
        }

        // Le message de succès est du texte riche : il suit la même règle que
        // les paragraphes HTML.
        $content['settings']['success_message'] = $this->sanitizeLocalized(
            $content['settings']['success_message'] ?? '',
        );

        return $content;
    }

    /** Purifie chaque variante d'un texte localisé, sans changer sa forme. */
    private function sanitizeLocalized(mixed $value): mixed
    {
        if (is_string($value)) {
            return HtmlSanitizer::sanitize($value);
        }

        if (!is_array($value)) {
            return $value;
        }

        foreach ($value as $locale => $variant) {
            if (is_string($variant)) {
                $value[$locale] = HtmlSanitizer::sanitize($variant);
            }
        }

        return $value;
    }

    /** @param array<string, mixed> $content */
    private function validateSize(array $content, FormValidationResult $result): void
    {
        try {
            $encoded = json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $result->addError('', 'invalid_encoding');

            return;
        }

        if (strlen($encoded) > self::MAX_BYTES) {
            $result->addError('', 'content_too_large', ['limit' => self::MAX_BYTES]);
        }
    }

    /** @param array<string, mixed> $content */
    private function validateEnvelope(array $content, FormValidationResult $result): void
    {
        foreach (array_keys($content) as $key) {
            if (!in_array($key, ['schema_version', 'pages', 'rules', 'evaluation', 'automations', 'settings'], true)) {
                $result->addError((string) $key, 'unknown_property');
            }
        }

        if (($content['schema_version'] ?? null) !== self::SCHEMA_VERSION) {
            $result->addError('schema_version', 'invalid_schema_version', ['expected' => self::SCHEMA_VERSION]);
        }

        foreach (['pages', 'rules'] as $key) {
            if (!isset($content[$key]) || !is_array($content[$key]) || !array_is_list($content[$key])) {
                $result->addError($key, 'invalid_type', ['expected' => 'list']);
            }
        }

        if (!array_key_exists('evaluation', $content)
            || ($content['evaluation'] !== null && !$this->isMap($content['evaluation']))) {
            $result->addError('evaluation', 'invalid_type', ['expected' => 'object|null']);
        }

        if (!isset($content['automations']) || !$this->isMap($content['automations'])) {
            $result->addError('automations', 'invalid_type', ['expected' => 'object']);
        }

        if (!isset($content['settings']) || !$this->isMap($content['settings'])) {
            $result->addError('settings', 'invalid_type', ['expected' => 'object']);
        }
    }

    /** @param array<string, mixed> $settings */
    private function validateSettings(
        array $settings,
        string $defaultLocale,
        bool $forPublication,
        FormValidationResult $result,
    ): void {
        $allowed = [
            'store_responses', 'show_scenario_result', 'require_authentication', 'one_response_per_user',
            'success_message', 'previous_label', 'next_label', 'max_width', 'background_color',
            'background_text', 'after_submit',
        ];

        foreach (array_keys($settings) as $key) {
            if (!in_array($key, $allowed, true)) {
                $result->addError('settings.' . $key, 'unknown_property');
            }
        }

        foreach ([
            'store_responses', 'show_scenario_result', 'require_authentication', 'one_response_per_user',
        ] as $key) {
            // `store_responses` et `show_scenario_result` sont optionnels sur
            // les contenus antérieurs ; absents, ils prennent leur défaut.
            if (in_array($key, ['store_responses', 'show_scenario_result'], true)
                && !array_key_exists($key, $settings)) {
                continue;
            }

            if (!array_key_exists($key, $settings) || !is_bool($settings[$key])) {
                $result->addError('settings.' . $key, 'invalid_type', ['expected' => 'boolean']);
            }
        }

        if (($settings['store_responses'] ?? true) === false
            && ($settings['one_response_per_user'] ?? false) === true) {
            $result->addError('settings.one_response_per_user', 'responses_not_stored');
        }

        // Une réponse unique par compte suppose une session authentifiée.
        if (($settings['one_response_per_user'] ?? false) === true
            && ($settings['require_authentication'] ?? false) !== true) {
            $result->addError('settings.one_response_per_user', 'authentication_required');
        }

        foreach (['success_message', 'previous_label', 'next_label'] as $key) {
            $this->assertLocalized($settings[$key] ?? null, 'settings.' . $key, FormTextLimits::MESSAGE, $result);
        }

        $maxWidth = $settings['max_width'] ?? null;

        if ($maxWidth !== null && (!is_int($maxWidth) || $maxWidth < 320 || $maxWidth > 1600)) {
            $result->addError('settings.max_width', 'invalid_option');
        }

        $backgroundColor = $settings['background_color'] ?? null;

        if ($backgroundColor !== null
            && (!is_string($backgroundColor) || preg_match('/\A#[0-9a-fA-F]{6}\z/', $backgroundColor) !== 1)) {
            $result->addError('settings.background_color', 'invalid_color');
        }

        $backgroundText = $settings['background_text'] ?? 'dark';

        if (!in_array($backgroundText, ['dark', 'light'], true)) {
            $result->addError('settings.background_text', 'invalid_option');
        }

        $this->validateAfterSubmit($settings['after_submit'] ?? null, $result);

        if ($forPublication) {
            if (LocalizedText::isBlank($settings['success_message'] ?? null, $defaultLocale)) {
                $result->addWarning('settings.success_message', 'empty_success_message');
            }

            foreach (['previous_label', 'next_label'] as $key) {
                if (LocalizedText::isBlank($settings[$key] ?? null, $defaultLocale)) {
                    $result->addWarning('settings.' . $key, 'empty_navigation_label');
                }
            }
        }
    }

    /** Valide le comportement après soumission, absent sur les anciens contenus. */
    private function validateAfterSubmit(mixed $after, FormValidationResult $result): void
    {
        if ($after === null) {
            return;
        }

        if (!$this->isMap($after)) {
            $result->addError('settings.after_submit', 'invalid_type', ['expected' => 'object']);

            return;
        }

        foreach (array_keys($after) as $key) {
            if (!in_array($key, ['mode', 'redirect_path'], true)) {
                $result->addError('settings.after_submit.' . $key, 'unknown_property');
            }
        }

        $mode = $after['mode'] ?? null;

        if (!in_array($mode, ['message', 'reset', 'redirect'], true)) {
            $result->addError('settings.after_submit.mode', 'invalid_option');

            return;
        }

        if ($mode !== 'redirect') {
            if (($after['redirect_path'] ?? '') !== '') {
                $result->addError('settings.after_submit.redirect_path', 'unexpected_property');
            }

            return;
        }

        $path = $after['redirect_path'] ?? null;

        // Seul un chemin interne est accepté : pas de schéma, pas d'hôte, pas
        // de remontée par `//`.
        if (!is_string($path) || $path === '' || !str_starts_with($path, '/')
            || str_starts_with($path, '//') || str_contains($path, '\\')
            || preg_match('/\s/', $path) === 1 || mb_strlen($path) > 2048) {
            $result->addError('settings.after_submit.redirect_path', 'invalid_redirect');
        }
    }

    /**
     * @param array<string, mixed> $content
     * @param list<array<string, mixed>> $submit
     */
    private function validatePages(
        array $content,
        FormVersionContentIndex $index,
        array &$submit,
        array &$captcha,
        string $defaultLocale,
        bool $forPublication,
        FormValidationResult $result,
    ): void {
        $pages = $content['pages'];

        if ($pages === []) {
            $result->addError('pages', 'pages_required');
        }

        if (count($pages) > self::MAX_PAGES) {
            $result->addError('pages', 'too_many_pages', ['limit' => self::MAX_PAGES]);
        }

        $elementCount = 0;

        // Les noms techniques servent aux automatisations : ils restent
        // uniques dans toute la version, même en brouillon.
        $technicalNames = [];

        foreach ($pages as $pageIndex => $page) {
            $pagePath = 'pages.' . $pageIndex;

            if (!$this->isMap($page)) {
                $result->addError($pagePath, 'invalid_type', ['expected' => 'object']);
                continue;
            }

            $this->assertKnownKeys($page, ['id', 'kind', 'title', 'sections'], $pagePath, $result);
            $pageId = $this->readId($page['id'] ?? null, $pagePath . '.id', $result);

            if (($page['kind'] ?? null) !== 'page') {
                $result->addError($pagePath . '.kind', 'invalid_kind', ['expected' => 'page']);
            }

            $this->assertLocalized($page['title'] ?? null, $pagePath . '.title', FormTextLimits::TITLE, $result);

            if ($pageId !== null) {
                $index->register($pageId, FormNodeKind::PAGE, $page, $pageId, null, $pagePath);
            }

            $sections = $page['sections'] ?? null;

            if (!is_array($sections) || !array_is_list($sections)) {
                $result->addError($pagePath . '.sections', 'invalid_type', ['expected' => 'list']);
                continue;
            }

            if (count($sections) > self::MAX_SECTIONS_PER_PAGE) {
                $result->addError($pagePath . '.sections', 'too_many_sections', ['limit' => self::MAX_SECTIONS_PER_PAGE]);
            }

            foreach ($sections as $sectionIndex => $section) {
                $sectionPath = $pagePath . '.sections.' . $sectionIndex;

                if (!$this->isMap($section)) {
                    $result->addError($sectionPath, 'invalid_type', ['expected' => 'object']);
                    continue;
                }

                $this->assertKnownKeys($section, ['id', 'kind', 'title', 'show_title', 'elements'], $sectionPath, $result);
                $sectionId = $this->readId($section['id'] ?? null, $sectionPath . '.id', $result);

                if (($section['kind'] ?? null) !== 'section') {
                    $result->addError($sectionPath . '.kind', 'invalid_kind', ['expected' => 'section']);
                }

                $this->assertLocalized($section['title'] ?? null, $sectionPath . '.title', FormTextLimits::TITLE, $result);

                if (!array_key_exists('show_title', $section) || !is_bool($section['show_title'])) {
                    $result->addError($sectionPath . '.show_title', 'invalid_type', ['expected' => 'boolean']);
                }

                if ($sectionId !== null) {
                    $index->register($sectionId, FormNodeKind::SECTION, $section, $pageId, $sectionId, $sectionPath);
                }

                $elements = $section['elements'] ?? null;

                if (!is_array($elements) || !array_is_list($elements)) {
                    $result->addError($sectionPath . '.elements', 'invalid_type', ['expected' => 'list']);
                    continue;
                }

                if (count($elements) > self::MAX_ELEMENTS_PER_SECTION) {
                    $result->addError($sectionPath . '.elements', 'too_many_elements', [
                        'limit' => self::MAX_ELEMENTS_PER_SECTION,
                    ]);
                }

                $elementCount += count($elements);

                foreach ($elements as $elementIndex => $element) {
                    $elementPath = $sectionPath . '.elements.' . $elementIndex;

                    $this->validateElement(
                        $element,
                        $elementPath,
                        $content,
                        $index,
                        $pageId,
                        $sectionId,
                        $defaultLocale,
                        $forPublication,
                        $technicalNames,
                        $result,
                    );

                    if ($this->isMap($element) && ($element['type'] ?? null) === 'form.technical.submit') {
                        $submit[] = [
                            'page_index' => $pageIndex,
                            'page_id' => $pageId,
                            'section_id' => $sectionId,
                            'element_id' => $element['id'] ?? null,
                            'path' => $elementPath,
                        ];
                    }

                    if ($this->isMap($element) && ($element['type'] ?? null) === 'form.technical.captcha') {
                        $captcha[] = [
                            'page_index' => $pageIndex,
                            'page_id' => $pageId,
                            'section_id' => $sectionId,
                            'element_id' => $element['id'] ?? null,
                            'path' => $elementPath,
                        ];
                    }
                }
            }
        }

        if ($elementCount > self::MAX_ELEMENTS) {
            $result->addError('pages', 'too_many_elements_total', ['limit' => self::MAX_ELEMENTS]);
        }
    }

    /** @param array<string, mixed> $content */
    private function validateElement(
        mixed $element,
        string $path,
        array $content,
        FormVersionContentIndex $index,
        ?string $pageId,
        ?string $sectionId,
        string $defaultLocale,
        bool $forPublication,
        array &$technicalNames,
        FormValidationResult $result,
    ): void {
        if (!$this->isMap($element)) {
            $result->addError($path, 'invalid_type', ['expected' => 'object']);

            return;
        }

        $kindValue = $element['kind'] ?? null;
        $type = $element['type'] ?? null;

        $kind = is_string($kindValue) ? FormNodeKind::tryFrom($kindValue) : null;

        // Seuls les kinds d'élément sont admis ici : page et section vivent
        // un niveau au-dessus et ne portent ni type ni réponse.
        if ($kind === null || !$kind->isElement()) {
            $result->addError($path . '.kind', 'invalid_kind');

            return;
        }

        if (!is_string($type)) {
            $result->addError($path . '.type', 'invalid_type', ['expected' => 'string']);

            return;
        }

        $definition = $this->types->find($type);
        $handler = $this->types->handler($type);

        if ($definition === null || $handler === null) {
            // Le nœud est conservé en brouillon quand un type disparaît, mais
            // aucune configuration ne peut être interprétée ni publiée.
            $result->addError($path . '.type', 'unknown_question_type', ['type' => $type]);

            return;
        }

        if ($definition->nodeKind !== $kind) {
            $result->addError($path . '.kind', 'kind_mismatch', ['type' => $type]);
        }

        $elementId = $this->readId($element['id'] ?? null, $path . '.id', $result);

        if ($elementId !== null) {
            $index->register($elementId, $kind, $element, $pageId, $sectionId, $path);
        }

        // Les clés admises découlent du kind : un statique n'a ni required ni
        // réponse, et une question n'a pas de content.
        $allowed = ['id', 'kind', 'type', 'config', 'ui'];

        if ($kind === FormNodeKind::STATIC) {
            $allowed[] = 'content';
            $allowed[] = 'help';
        } elseif ($kind === FormNodeKind::QUESTION) {
            $allowed[] = 'label';
            $allowed[] = 'help';
            $allowed[] = 'required';
            $allowed[] = 'default';
            $allowed[] = 'validation';
            $allowed[] = 'technical_name';
        }

        $this->assertKnownKeys($element, $allowed, $path, $result);

        $config = $element['config'] ?? [];
        $normalizedConfig = [];

        if (!$this->isMap($config)) {
            $result->addError($path . '.config', 'invalid_type', ['expected' => 'object']);
        } else {
            try {
                $normalizedConfig = $handler->normalizeConfig($config);
            } catch (FormQuestionTypeException $exception) {
                $result->addError($path . '.' . $exception->path, $exception->errorCode);
            }
        }

        $this->validateUi($element['ui'] ?? [], $definition, $path . '.ui', $result);

        // Un libellé de configuration localisé (bouton de soumission) suit la
        // même règle que l'intitulé d'une question à la publication.
        if ($forPublication
            && in_array('label', $definition->localizedConfigPaths, true)
            && LocalizedText::isBlank($normalizedConfig['label'] ?? null, $defaultLocale)) {
            $result->addError($path . '.config.label', 'label_required');
        }

        // Le consentement légal n'a de sens que si son texte est présent dans
        // la langue par défaut : la preuve conservée doit rester explicite.
        if ($forPublication
            && $type === 'form.question.legal'
            && LocalizedText::isBlank($normalizedConfig['text'] ?? null, $defaultLocale)) {
            $result->addError($path . '.config.text', 'legal_text_required');
        }

        // Texte principal : content pour un statique, label pour une question,
        // libellé de config pour le bouton technique.
        if ($definition->contentKey === 'content') {
            $this->assertLocalized($element['content'] ?? null, $path . '.content', FormTextLimits::CONTENT, $result);

            if ($forPublication && LocalizedText::isBlank($element['content'] ?? null, $defaultLocale)) {
                $result->addWarning($path . '.content', 'empty_static_content');
            }
        }

        if ($definition->contentKey === 'content' || $kind === FormNodeKind::QUESTION) {
            if (array_key_exists('help', $element)) {
                $this->assertLocalized($element['help'], $path . '.help', FormTextLimits::HELP, $result);
            }
        }

        if ($kind !== FormNodeKind::QUESTION) {
            return;
        }

        $this->assertLocalized($element['label'] ?? null, $path . '.label', FormTextLimits::LABEL, $result);

        if ($forPublication && LocalizedText::isBlank($element['label'] ?? null, $defaultLocale)) {
            $result->addError($path . '.label', 'label_required');
        }

        $technicalName = $element['technical_name'] ?? null;

        if ($technicalName !== null) {
            if (!is_string($technicalName) || preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $technicalName) !== 1) {
                $result->addError($path . '.technical_name', 'invalid_technical_name');
            } elseif (isset($technicalNames[$technicalName])) {
                $result->addError($path . '.technical_name', 'duplicate_technical_name');
            } else {
                $technicalNames[$technicalName] = $path;
            }
        } elseif ($forPublication) {
            $result->addError($path . '.technical_name', 'technical_name_required');
        }

        if (!array_key_exists('required', $element) || !is_bool($element['required'])) {
            $result->addError($path . '.required', 'invalid_type', ['expected' => 'boolean']);
        }

        $validation = $element['validation'] ?? null;

        if (!$this->isMap($validation)) {
            $result->addError($path . '.validation', 'invalid_type', ['expected' => 'object']);
        } else {
            foreach (array_keys($validation) as $key) {
                if (!in_array($key, $definition->validationKeys, true)) {
                    $result->addError($path . '.validation.' . $key, 'unknown_property');
                }
            }
        }

        // Une valeur par défaut doit être acceptable pour le type et ses bornes.
        if (array_key_exists('default', $element) && $element['default'] !== null) {
            $question = $this->normalizedQuestion($element, $normalizedConfig, $type);
            $context = new FormQuestionContext($question, $content, FormRendererMode::PREVIEW, $defaultLocale);

            try {
                $normalizedDefault = $handler->normalizeAnswer($element['default'], $context);
                $codes = $handler->validateAnswer($normalizedDefault, $context);

                if ($codes !== []) {
                    $result->addError($path . '.default', 'invalid_default', ['codes' => $codes]);
                }
            } catch (FormQuestionTypeException $exception) {
                $result->addError($path . '.default', 'invalid_default', ['code' => $exception->errorCode]);
            }
        }

        // Une question à options statiques doit en proposer au moins une pour
        // pouvoir être publiée ; le brouillon peut rester vide.
        if ($forPublication && $definition->maxOptions > 0) {
            $source = $normalizedConfig['options_source'] ?? [];

            if (($source['mode'] ?? null) === 'static' && ($source['options'] ?? []) === []) {
                $result->addError($path . '.config.options_source.options', 'options_required');
            }
        }
    }

    /** @param array<string, mixed> $definition @param array<string, mixed> $ui */
    private function validateUi(mixed $ui, FormQuestionTypeDefinition $definition, string $path, FormValidationResult $result): void
    {
        if (!$this->isMap($ui)) {
            $result->addError($path, 'invalid_type', ['expected' => 'object']);

            return;
        }

        foreach ($ui as $key => $value) {
            if (!in_array($key, $definition->uiKeys, true)) {
                $result->addError($path . '.' . $key, 'unknown_property');
                continue;
            }

            if ($key === 'cols' && (!is_int($value) || $value < 1 || $value > 12)) {
                $result->addError($path . '.' . $key, 'invalid_option');
            }

            if ($key === 'size' && !in_array($value, ['sm', 'normal', 'lg'], true)) {
                $result->addError($path . '.' . $key, 'invalid_option');
            }

            if ($key === 'rows' && (!is_int($value) || $value < 2 || $value > 20)) {
                $result->addError($path . '.' . $key, 'invalid_option');
            }

            if ($key === 'layout' && !in_array($value, ['stacked', 'inline', 'columns_2', 'columns_3'], true)) {
                $result->addError($path . '.' . $key, 'invalid_option');
            }

            if ($key === 'css_class' && (!is_string($value)
                || ($value !== '' && preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/', $value) !== 1))) {
                $result->addError($path . '.' . $key, 'invalid_css_class');
            }
        }

        // Les textes d'invite suivent les règles des autres textes localisés.
        foreach ($definition->localizedUiPaths as $localizedPath) {
            if (array_key_exists($localizedPath, $ui)) {
                $this->assertLocalized($ui[$localizedPath], $path . '.' . $localizedPath, FormTextLimits::PLACEHOLDER, $result);
            }
        }
    }

    /**
     * @param array<mixed> $rules
     */
    private function validateRules(array $rules, FormVersionContentIndex $index, FormValidationResult $result): void
    {
        if (count($rules) > self::MAX_RULES) {
            $result->addError('rules', 'too_many_rules', ['limit' => self::MAX_RULES]);
        }

        $conditionCount = 0;
        $ruleIds = [];

        foreach ($rules as $ruleIndex => $rule) {
            $path = 'rules.' . $ruleIndex;

            if (!$this->isMap($rule)) {
                $result->addError($path, 'invalid_type', ['expected' => 'object']);
                continue;
            }

            $this->assertKnownKeys($rule, ['id', 'enabled', 'when', 'then'], $path, $result);
            $this->readId($rule['id'] ?? null, $path . '.id', $result, $ruleIds);

            if (!array_key_exists('enabled', $rule) || !is_bool($rule['enabled'])) {
                $result->addError($path . '.enabled', 'invalid_type', ['expected' => 'boolean']);
            }

            if (!isset($rule['when'])) {
                $result->addError($path . '.when', 'condition_required');
            } else {
                $this->walkCondition($rule['when'], $path . '.when', 0, $index, $conditionCount, $result);
            }

            $then = $rule['then'] ?? null;

            if (!is_array($then) || !array_is_list($then)) {
                $result->addError($path . '.then', 'invalid_type', ['expected' => 'list']);
                continue;
            }

            if (count($then) > self::MAX_ACTIONS_PER_RULE) {
                $result->addError($path . '.then', 'too_many_actions', ['limit' => self::MAX_ACTIONS_PER_RULE]);
            }

            foreach ($then as $actionIndex => $action) {
                $this->walkAction($action, $path . '.then.' . $actionIndex, $index, $result);
            }
        }

        if ($conditionCount > self::MAX_CONDITIONS) {
            $result->addError('rules', 'too_many_conditions', ['limit' => self::MAX_CONDITIONS]);
        }
    }

    private function walkCondition(
        mixed $condition,
        string $path,
        int $depth,
        FormVersionContentIndex $index,
        int &$count,
        FormValidationResult $result,
    ): void {
        if ($depth > self::MAX_RULE_DEPTH) {
            $result->addError($path, 'condition_too_deep', ['limit' => self::MAX_RULE_DEPTH]);

            return;
        }

        if (!$this->isMap($condition)) {
            $result->addError($path, 'invalid_type', ['expected' => 'object']);

            return;
        }

        $groups = array_values(array_intersect(array_keys($condition), ['all', 'any', 'not']));

        // Une feuille et un groupe ne se mélangent pas.
        if ($groups !== []) {
            if (count($condition) !== 1) {
                $result->addError($path, 'invalid_condition', ['reason' => 'mixed_group_and_leaf']);

                return;
            }

            $group = $groups[0];

            if ($group === 'not') {
                $this->walkCondition($condition['not'], $path . '.not', $depth + 1, $index, $count, $result);

                return;
            }

            $children = $condition[$group];

            if (!is_array($children) || !array_is_list($children) || $children === []) {
                $result->addError($path . '.' . $group, 'invalid_condition', ['reason' => 'empty_group']);

                return;
            }

            foreach ($children as $childIndex => $child) {
                $this->walkCondition($child, $path . '.' . $group . '.' . $childIndex, $depth + 1, $index, $count, $result);
            }

            return;
        }

        $this->validateLeaf($condition, $path, $index, $count, $result);
    }

    private function validateLeaf(
        array $leaf,
        string $path,
        FormVersionContentIndex $index,
        int &$count,
        FormValidationResult $result,
    ): void {
        $count++;

        $this->assertKnownKeys($leaf, ['question', 'operator', 'value'], $path, $result);

        $questionId = $leaf['question'] ?? null;

        if (!is_string($questionId) || !$index->has($questionId) || $index->kindOf($questionId) !== FormNodeKind::QUESTION) {
            $result->addError($path . '.question', 'unknown_question', ['question' => $questionId]);
        }

        $operator = $leaf['operator'] ?? null;

        if (!is_string($operator) || !in_array($operator, self::OPERATORS, true)) {
            $result->addError($path . '.operator', 'unknown_operator');

            return;
        }

        // L'opérateur doit être compatible avec le type de la question lue.
        $questionNode = is_string($questionId) ? $index->node($questionId) : null;
        $questionType = is_array($questionNode) ? (string) ($questionNode['type'] ?? '') : '';

        if ($questionType !== '' && !$this->operatorSupportsType($operator, $questionType)) {
            $result->addError($path . '.operator', 'operator_not_supported', ['type' => $questionType]);

            return;
        }

        if (in_array($operator, self::NO_VALUE_OPERATORS, true)) {
            if (array_key_exists('value', $leaf)) {
                $result->addError($path . '.value', 'unexpected_property');
            }

            return;
        }

        if (!array_key_exists('value', $leaf)) {
            $result->addError($path . '.value', 'value_required');

            return;
        }

        $value = $leaf['value'];

        if ($operator === 'between') {
            if (!$this->isMap($value) || !array_key_exists('min', $value) || !array_key_exists('max', $value)) {
                $result->addError($path . '.value', 'invalid_range');

                return;
            }

            if (!$this->isScalar($value['min']) || !$this->isScalar($value['max'])) {
                $result->addError($path . '.value', 'invalid_range');

                return;
            }

            // Les bornes incluses doivent rester ordonnées quand elles sont
            // comparables ; un couple de types différents est refusé.
            if (is_numeric($value['min']) && is_numeric($value['max']) && $value['min'] > $value['max']) {
                $result->addError($path . '.value', 'invalid_range');
            }

            return;
        }

        if (in_array($operator, self::LIST_OPERATORS, true)) {
            if (!is_array($value) || !array_is_list($value) || $value === []) {
                $result->addError($path . '.value', 'invalid_list');

                return;
            }

            if (count($value) > self::MAX_LIST_VALUES) {
                $result->addError($path . '.value', 'too_many_values', ['limit' => self::MAX_LIST_VALUES]);

                return;
            }

            foreach ($value as $item) {
                if (!$this->isScalar($item)) {
                    $result->addError($path . '.value', 'invalid_list');
                    break;
                }
            }

            return;
        }

        if (in_array($operator, self::TEXT_OPERATORS, true)) {
            if (!is_string($value) || trim($value) === '' || mb_strlen($value) > self::MAX_TEXT_LENGTH) {
                $result->addError($path . '.value', 'invalid_text_value');
            }

            return;
        }

        if (!$this->isScalar($value)) {
            $result->addError($path . '.value', 'invalid_type', ['expected' => 'scalar']);
        }
    }

    /** L'opérateur est-il admis pour ce type de question ? */
    private function operatorSupportsType(string $operator, string $type): bool
    {
        if (in_array($operator, self::NO_VALUE_OPERATORS, true)) {
            return true;
        }

        // Un type fourni par une extension garde son propre contrat : le
        // validateur natif ne présume pas de sa famille d'opérateurs.
        if (!in_array($type, self::NATIVE_QUESTION_TYPES, true)) {
            return true;
        }

        if ($type === 'form.question.checkbox') {
            return in_array($operator, ['contains_any', 'contains_all', 'excludes'], true);
        }

        $numeric = in_array($type, [
            'form.question.number',
            'form.question.rating',
            'form.question.slider',
            'form.question.datetime',
        ], true);

        if ($numeric) {
            return in_array($operator, ['eq', 'neq', 'lt', 'lte', 'gt', 'gte', 'between', 'in', 'not_in'], true);
        }

        if ($type === 'form.question.legal') {
            return in_array($operator, ['eq', 'neq', 'in', 'not_in'], true);
        }

        // Chaînes : texte, choix simples, champ caché et texte riche.
        return in_array($operator, [
            'eq', 'neq', 'in', 'not_in',
            'contains', 'not_contains', 'starts_with', 'not_starts_with', 'ends_with', 'not_ends_with',
        ], true);
    }

    private function walkAction(
        mixed $action,
        string $path,
        FormVersionContentIndex $index,
        FormValidationResult $result,
    ): void {
        if (!$this->isMap($action)) {
            $result->addError($path, 'invalid_type', ['expected' => 'object']);

            return;
        }

        $kind = $action['action'] ?? null;

        if (!is_string($kind) || !in_array($kind, self::ACTIONS, true)) {
            $result->addError($path . '.action', 'unknown_action');

            return;
        }

        if ($kind === 'set_value' || $kind === 'copy_value') {
            $this->assertKnownKeys($action, ['action', 'target', 'value', 'source'], $path, $result);
        } else {
            $this->assertKnownKeys($action, ['action', 'target'], $path, $result);
        }

        $target = $action['target'] ?? null;

        if (!is_string($target) || !$index->has($target)) {
            $result->addError($path . '.target', 'unknown_target', ['target' => $target]);
        }

        if ($kind === 'copy_value') {
            $source = $action['source'] ?? null;

            if (!is_string($source) || !$index->has($source) || $index->kindOf($source) !== FormNodeKind::QUESTION) {
                $result->addError($path . '.source', 'unknown_source', ['source' => $source]);
            }
        }

        if ($kind === 'set_value' && !array_key_exists('value', $action)) {
            $result->addError($path . '.value', 'value_required');
        }
    }

    /**
     * Rassemble les cibles de visibilité, de valeur et les questions lues.
     *
     * Les règles désactivées restent analysées : une réactivation ne doit pas
     * révéler une dépendance interdite. Ces contrôles bloquent la publication
     * et restent des avertissements pour un brouillon.
     *
     * @param array<mixed> $rules
     */
    private function analyseRules(
        array $rules,
        FormVersionContentIndex $index,
        FormRuleAnalysis $analysis,
        bool $forPublication,
        FormValidationResult $result,
    ): void {
        foreach ($rules as $ruleIndex => $rule) {
            if (!$this->isMap($rule)) {
                continue;
            }

            $this->collectConditions($rule['when'] ?? null, 'rules.' . $ruleIndex . '.when', $analysis);

            $then = is_array($rule['then'] ?? null) ? $rule['then'] : [];

            foreach ($then as $action) {
                if (!$this->isMap($action)) {
                    continue;
                }

                $actionKind = $action['action'] ?? null;
                $target = $action['target'] ?? null;

                if (($actionKind === 'show' || $actionKind === 'hide') && is_string($target)) {
                    $analysis->visibilityTargets[$target] = true;
                }

                if (($actionKind === 'set_value' || $actionKind === 'copy_value') && is_string($target)) {
                    $analysis->valueTargets[$target] = true;
                }

                if ($actionKind === 'copy_value' && is_string($action['source'] ?? null)) {
                    $analysis->copySources[$action['source']] = true;
                }
            }
        }

        $report = static function (string $path, array $params) use ($forPublication, $result): void {
            if ($forPublication) {
                $result->addError($path, 'forbidden_dependency', $params);
            } else {
                $result->addWarning($path, 'forbidden_dependency', $params);
            }
        };

        // Toute question lue par une condition doit rester visible et non
        // calculée, sinon un client pourrait l'influencer avant effacement.
        foreach ($analysis->readQuestions as $questionId => $positions) {
            if (!$index->has($questionId)) {
                continue;
            }

            $pageId = $index->pageOf($questionId);
            $sectionId = $index->sectionOf($questionId);

            $node = $index->node($questionId);
            $hiddenField = is_array($node) && ($node['type'] ?? null) === 'form.question.hidden';
            $controlled = isset($analysis->valueTargets[$questionId]);
            $hideable = isset($analysis->visibilityTargets[$questionId])
                || ($pageId !== null && isset($analysis->visibilityTargets[$pageId]))
                || ($sectionId !== null && isset($analysis->visibilityTargets[$sectionId]));

            foreach ($positions as $position) {
                // Un champ caché n'est jamais visible pour l'utilisateur : une
                // condition ne peut pas en dépendre, sinon le client et le
                // serveur n'évalueraient pas les mêmes valeurs initiales.
                if ($hiddenField) {
                    $report($position, ['reason' => 'hidden_question']);
                }

                if ($controlled) {
                    $report($position, ['reason' => 'controlled']);
                }

                if ($hideable) {
                    $report($position, ['reason' => 'hideable']);
                }
            }
        }

        // La source d'une copie doit elle aussi être visible et non contrôlée.
        foreach (array_keys($analysis->copySources) as $sourceId) {
            if (!is_string($sourceId) || !$index->has($sourceId)) {
                continue;
            }

            $sourceNode = $index->node($sourceId);

            if (is_array($sourceNode) && ($sourceNode['type'] ?? null) === 'form.question.hidden') {
                $report('rules', ['reason' => 'hidden_source']);
            }

            if (isset($analysis->valueTargets[$sourceId])) {
                $report('rules', ['reason' => 'controlled_source']);
            }

            $pageId = $index->pageOf($sourceId);
            $sectionId = $index->sectionOf($sourceId);

            if (isset($analysis->visibilityTargets[$sourceId])
                || ($pageId !== null && isset($analysis->visibilityTargets[$pageId]))
                || ($sectionId !== null && isset($analysis->visibilityTargets[$sectionId]))) {
                $report('rules', ['reason' => 'hideable_source']);
            }
        }
    }

    private function collectConditions(mixed $condition, string $path, FormRuleAnalysis $analysis): void
    {
        if (!is_array($condition)) {
            return;
        }

        if (isset($condition['question']) && is_string($condition['question'])) {
            $analysis->readQuestions[$condition['question']][] = $path;

            return;
        }

        foreach (['all', 'any'] as $group) {
            foreach ($condition[$group] ?? [] as $childIndex => $child) {
                $this->collectConditions($child, $path . '.' . $group . '.' . $childIndex, $analysis);
            }
        }

        if (isset($condition['not'])) {
            $this->collectConditions($condition['not'], $path . '.not', $analysis);
        }
    }

    /**
     * @param list<array<string, mixed>> $submit
     * @param array<string, mixed> $content
     */
    private function validateSubmissionButton(
        array $submit,
        array $content,
        FormRuleAnalysis $analysis,
        bool $forPublication,
        FormValidationResult $result,
    ): void {
        // Le bouton est facultatif : une autre extension peut fournir sa
        // propre soumission. S'il existe, il reste unique et sur la dernière page.
        $report = static function (string $path, string $code) use ($forPublication, $result): void {
            if ($forPublication) {
                $result->addError($path, $code);
            } else {
                $result->addWarning($path, $code);
            }
        };

        if ($submit === []) {
            return;
        }

        if (count($submit) > 1) {
            foreach (array_slice($submit, 1) as $extra) {
                $report($extra['path'], 'submit_multiple');
            }
        }

        $button = $submit[0];
        $lastPageIndex = count($content['pages']) - 1;

        if ($button['page_index'] !== $lastPageIndex) {
            $report($button['path'], 'submit_not_last_page');
        }

        foreach ([$button['page_id'], $button['section_id'], $button['element_id']] as $target) {
            if (is_string($target) && isset($analysis->visibilityTargets[$target])) {
                $report($button['path'], 'submit_hidden');

                return;
            }
        }
    }

    /**
     * Vérifie le captcha technique : unique, avec le bouton et non masquable.
     *
     * @param list<array<string, mixed>> $captcha
     * @param list<array<string, mixed>> $submit
     * @param array<string, mixed> $content
     */
    private function validateCaptcha(
        array $captcha,
        array $submit,
        array $content,
        FormRuleAnalysis $analysis,
        bool $forPublication,
        FormValidationResult $result,
    ): void {
        if ($captcha === []) {
            return;
        }

        $report = static function (string $path, string $code) use ($forPublication, $result): void {
            if ($forPublication) {
                $result->addError($path, $code);
            } else {
                $result->addWarning($path, $code);
            }
        };

        if (count($captcha) > 1) {
            foreach (array_slice($captcha, 1) as $extra) {
                $report($extra['path'], 'captcha_multiple');
            }
        }

        $element = $captcha[0];

        // Un captcha sans bouton ne peut pas être déclenché par la page publique ;
        // une extension hôte doit alors fournir sa propre soumission.
        if ($submit === []) {
            $report($element['path'], 'captcha_requires_submit');

            return;
        }

        $button = $submit[0];

        if ($element['page_index'] !== $button['page_index'] || $element['section_id'] !== $button['section_id']) {
            $report($element['path'], 'captcha_not_with_submit');
        }

        foreach ([$element['page_id'], $element['section_id'], $element['element_id']] as $target) {
            if (is_string($target) && isset($analysis->visibilityTargets[$target])) {
                $report($element['path'], 'captcha_hidden');

                return;
            }
        }
    }

    /** @param array<string, mixed>|null $evaluation */
    private function validateEvaluation(mixed $evaluation, FormValidationResult $result): void
    {
        if ($evaluation === null) {
            return;
        }

        if (!$this->isMap($evaluation)) {
            $result->addError('evaluation', 'invalid_type', ['expected' => 'object|null']);

            return;
        }

        $this->assertKnownKeys($evaluation, ['axes', 'options'], 'evaluation', $result);

        $axisIds = [];
        $axes = $evaluation['axes'] ?? null;

        if (!is_array($axes) || !array_is_list($axes) || $axes === []) {
            $result->addError('evaluation.axes', 'invalid_type', ['expected' => 'list']);
        } else {
            $coefficientSum = 0.0;

            foreach ($axes as $index => $axis) {
                $path = 'evaluation.axes.' . $index;

                if (!$this->isMap($axis)) {
                    $result->addError($path, 'invalid_type', ['expected' => 'object']);
                    continue;
                }

                $this->assertKnownKeys($axis, ['id', 'label', 'coefficient'], $path, $result);
                $axisId = $axis['id'] ?? null;

                if (!is_string($axisId) || preg_match(self::AXIS_OPTION_PATTERN, $axisId) !== 1 || isset($axisIds[$axisId])) {
                    $result->addError($path . '.id', 'invalid_axis_id');
                } else {
                    $axisIds[$axisId] = true;
                }

                $this->assertLocalized($axis['label'] ?? null, $path . '.label', FormTextLimits::LABEL, $result);
                $coefficient = $axis['coefficient'] ?? null;

                if (!$this->isUnitInterval($coefficient, 100_000.0)) {
                    $result->addError($path . '.coefficient', 'invalid_coefficient');
                } else {
                    $coefficientSum += (float) $coefficient;
                }
            }

            if ($coefficientSum <= 0.0) {
                $result->addError('evaluation.axes', 'zero_coefficient_sum');
            }
        }

        $optionIds = [];
        $options = $evaluation['options'] ?? null;

        if (!is_array($options) || !array_is_list($options) || $options === []) {
            $result->addError('evaluation.options', 'invalid_type', ['expected' => 'list']);
        } else {
            foreach ($options as $index => $option) {
                $path = 'evaluation.options.' . $index;

                if (!$this->isMap($option)) {
                    $result->addError($path, 'invalid_type', ['expected' => 'object']);
                    continue;
                }

                $this->assertKnownKeys($option, ['id', 'label', 'score', 'confidence'], $path, $result);
                $optionId = $option['id'] ?? null;

                if (!is_string($optionId) || preg_match(self::AXIS_OPTION_PATTERN, $optionId) !== 1 || isset($optionIds[$optionId])) {
                    $result->addError($path . '.id', 'invalid_option_id');
                } else {
                    $optionIds[$optionId] = true;
                }

                $this->assertLocalized($option['label'] ?? null, $path . '.label', FormTextLimits::LABEL, $result);

                if (!$this->isUnitInterval($option['score'] ?? null, 1.0)) {
                    $result->addError($path . '.score', 'invalid_score');
                }

                if (!$this->isUnitInterval($option['confidence'] ?? null, 1.0)) {
                    $result->addError($path . '.confidence', 'invalid_confidence');
                }
            }
        }
    }

    /** @param array<string, mixed> $content */
    private function hasAutomationOptions(array $content): bool
    {
        foreach ($content['pages'] ?? [] as $page) {
            foreach ($page['sections'] ?? [] as $section) {
                foreach ($section['elements'] ?? [] as $element) {
                    if (($element['config']['options_source']['mode'] ?? null) === 'automation') {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** @param array<string, mixed> $automations */
    private function validateAutomations(array $automations, FormValidationResult $result): void
    {
        $this->assertKnownKeys($automations, ['submission_scenario', 'display_scenario'], 'automations', $result);

        $scenario = $automations['submission_scenario'] ?? null;

        if ($scenario !== null
            && (!is_string($scenario) || preg_match(self::SCENARIO_PATTERN, $scenario) !== 1)) {
            $result->addError('automations.submission_scenario', 'invalid_scenario_key');
        }

        $display = $automations['display_scenario'] ?? null;

        if ($display !== null
            && (!is_string($display) || preg_match(self::SCENARIO_PATTERN, $display) !== 1)) {
            $result->addError('automations.display_scenario', 'invalid_scenario_key');
        }
    }

    /** @param array<string, mixed> $element @param array<string, mixed> $config */
    private function normalizedQuestion(array $element, array $config, string $type): array
    {
        return [
            'id' => $element['id'] ?? null,
            'kind' => 'question',
            'type' => $type,
            'label' => $element['label'] ?? '',
            'required' => ($element['required'] ?? false) === true,
            'config' => $config,
        ];
    }

    private function readId(
        mixed $id,
        string $path,
        FormValidationResult $result,
        ?array &$seen = null,
    ): ?string {
        if (!is_string($id) || preg_match(self::UUID_PATTERN, $id) !== 1) {
            $result->addError($path, 'invalid_id');

            return null;
        }

        if ($seen !== null) {
            if (isset($seen[$id])) {
                $result->addError($path, 'duplicate_id');

                return null;
            }

            $seen[$id] = true;
        }

        return $id;
    }

    private function assertLocalized(mixed $value, string $path, int $maxLength, FormValidationResult $result): void
    {
        try {
            LocalizedText::assertLocalized($value, $path, $maxLength);
        } catch (FormQuestionTypeException $exception) {
            $result->addError($path, $exception->errorCode);
        }
    }

    /** @param array<string, mixed> $node @param list<string> $allowed */
    private function assertKnownKeys(array $node, array $allowed, string $path, FormValidationResult $result): void
    {
        foreach (array_keys($node) as $key) {
            if (!in_array($key, $allowed, true)) {
                $result->addError($path . '.' . $key, 'unknown_property');
            }
        }
    }

    private function isMap(mixed $value): bool
    {
        return is_array($value) && ($value === [] || !array_is_list($value));
    }

    private function isScalar(mixed $value): bool
    {
        return is_string($value) || is_int($value) || is_float($value) || is_bool($value) || $value === null;
    }

    private function isUnitInterval(mixed $value, float $maximum): bool
    {
        if (!is_int($value) && !is_float($value)) {
            return false;
        }

        return is_finite((float) $value) && $value >= 0 && $value <= $maximum;
    }
}
