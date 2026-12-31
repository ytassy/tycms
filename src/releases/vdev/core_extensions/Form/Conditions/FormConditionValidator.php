<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Conditions;

use YTassy\Tycms\CoreExts\Form\Definition\FormVersionContentIndex;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormNodeKind;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormRendererMode;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionTypeRegistry;
use YTassy\Tycms\CoreExts\Form\Runtime\FormValidationResult;

/**
 * Contrôles sémantiques des actions de valeur.
 *
 * La structure des règles (opérateurs, références, bornes) est déjà vérifiée
 * par le validateur de contenu. Cette classe vérifie ce qui dépend du type de
 * la cible : littéral compatible, copie entre types compatibles et interdiction
 * de contrôler un champ caché `fixed` ou `context`.
 */
final class FormConditionValidator
{
    /** Types dont la valeur persistée est une chaîne. */
    private const STRING_TYPES = [
        'form.question.text',
        'form.question.textarea',
        'form.question.email',
        'form.question.telephone',
        'form.question.url',
        'form.question.color',
        'form.question.country',
        'form.question.select',
        'form.question.radio',
        'form.question.hidden',
        'form.question.rich_text',
    ];

    /** Types dont la valeur persistée est un nombre. */
    private const NUMBER_TYPES = [
        'form.question.number',
        'form.question.rating',
        'form.question.slider',
    ];

    public function __construct(private readonly FormQuestionTypeRegistry $types)
    {
    }

    /**
     * @param array<string, mixed> $content
     */
    public function validate(
        array $content,
        FormVersionContentIndex $index,
        string $defaultLocale,
        bool $forPublication,
        FormValidationResult $result,
    ): void {
        foreach ($content['rules'] ?? [] as $ruleIndex => $rule) {
            if (!is_array($rule)) {
                continue;
            }

            foreach ($rule['then'] ?? [] as $actionIndex => $action) {
                if (!is_array($action)) {
                    continue;
                }

                $kind = $action['action'] ?? null;

                if ($kind !== 'set_value' && $kind !== 'copy_value') {
                    continue;
                }

                $path = 'rules.' . $ruleIndex . '.then.' . $actionIndex;
                $this->validateValueAction(
                    $kind,
                    $action,
                    $path,
                    $content,
                    $index,
                    $defaultLocale,
                    $forPublication,
                    $result,
                );
            }
        }
    }

    /**
     * @param array<string, mixed> $action
     * @param array<string, mixed> $content
     */
    private function validateValueAction(
        string $kind,
        array $action,
        string $path,
        array $content,
        FormVersionContentIndex $index,
        string $defaultLocale,
        bool $forPublication,
        FormValidationResult $result,
    ): void {
        $target = $action['target'] ?? null;

        if (!is_string($target) || !$index->has($target)) {
            return;
        }

        if ($index->kindOf($target) !== FormNodeKind::QUESTION) {
            $this->report($path . '.target', 'invalid_action_target', [], $forPublication, $result);

            return;
        }

        $targetNode = $index->node($target);

        if ($targetNode === null) {
            return;
        }

        $targetType = (string) ($targetNode['type'] ?? '');
        $handler = $this->types->handler($targetType);

        if ($handler === null) {
            return;
        }

        $source = $targetNode['config']['source'] ?? null;

        if ($targetType === 'form.question.hidden' && $source !== 'controlled') {
            $this->report($path . '.target', 'hidden_value_not_controllable', [], $forPublication, $result);

            return;
        }

        $context = new FormQuestionContext(
            question: $targetNode,
            content: $content,
            mode: FormRendererMode::CREATE,
            locale: $defaultLocale !== '' ? $defaultLocale : 'fr',
        );

        if ($kind === 'copy_value') {
            $sourceId = $action['source'] ?? null;

            if (!is_string($sourceId) || !$index->has($sourceId)
                || $index->kindOf($sourceId) !== FormNodeKind::QUESTION) {
                return;
            }

            $sourceNode = $index->node($sourceId);
            $sourceType = is_array($sourceNode) ? (string) ($sourceNode['type'] ?? '') : '';

            if (!$this->areCompatible($sourceType, $targetType)) {
                $this->report($path . '.source', 'incompatible_copy', [
                    'source' => $sourceType,
                    'target' => $targetType,
                ], $forPublication, $result);
            }

            return;
        }

        if (!array_key_exists('value', $action)) {
            return;
        }

        $literal = $action['value'];

        // Le champ caché contrôlé reçoit une chaîne calculée, jamais une
        // valeur libre du navigateur.
        if ($targetType === 'form.question.hidden') {
            if ($literal !== null && !is_string($literal)) {
                $this->report($path . '.value', 'invalid_action_value', ['code' => 'invalid_type'], $forPublication, $result);

                return;
            }

            $codes = $handler->validateAnswer($literal, $context);

            if ($codes !== []) {
                $this->report($path . '.value', 'invalid_action_value', [
                    'codes' => $codes,
                ], $forPublication, $result);
            }

            return;
        }

        try {
            $normalized = $handler->normalizeAnswer($literal, $context);
        } catch (FormQuestionTypeException $exception) {
            $this->report($path . '.value', 'invalid_action_value', [
                'code' => $exception->errorCode,
            ], $forPublication, $result);

            return;
        }

        $codes = $handler->validateAnswer($normalized, $context);

        if ($codes !== []) {
            $this->report($path . '.value', 'invalid_action_value', ['codes' => $codes], $forPublication, $result);
        }
    }

    private function areCompatible(string $source, string $target): bool
    {
        if ($source === '' || $target === '') {
            return false;
        }

        if ($source === $target) {
            return true;
        }

        return (in_array($source, self::STRING_TYPES, true) && in_array($target, self::STRING_TYPES, true))
            || (in_array($source, self::NUMBER_TYPES, true) && in_array($target, self::NUMBER_TYPES, true));
    }

    /**
     * @param array<string, mixed> $params
     */
    private function report(
        string $path,
        string $code,
        array $params,
        bool $forPublication,
        FormValidationResult $result,
    ): void {
        if ($forPublication) {
            $result->addError($path, $code, $params);
        } else {
            $result->addWarning($path, $code, $params);
        }
    }
}
