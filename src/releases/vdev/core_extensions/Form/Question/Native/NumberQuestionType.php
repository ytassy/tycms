<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Nombre entier ou flottant.
 *
 * `0` et `0.0` sont des valeurs présentes. Les chaînes ne sont pas converties
 * silencieusement : un client qui envoie `"12"` reçoit un refus de type.
 */
final class NumberQuestionType extends AbstractQuestionType
{
    /** Tolérance de comparaison pour les pas flottants. */
    private const STEP_EPSILON = 1.0e-9;

    public function getDefaultConfig(): array
    {
        return ['integer' => false, 'min' => null, 'max' => null, 'step' => null];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['integer', 'min', 'max', 'step'], 'config');

        $integer = $config['integer'] ?? false;

        if (!is_bool($integer)) {
            throw new FormQuestionTypeException('invalid_option', 'config.integer');
        }

        $min = $config['min'] ?? null;
        $max = $config['max'] ?? null;

        foreach (['min' => $min, 'max' => $max] as $key => $value) {
            if ($value !== null && !is_int($value) && !is_float($value)) {
                throw new FormQuestionTypeException('invalid_option', 'config.' . $key);
            }
        }

        if ($min !== null && $max !== null && $min > $max) {
            throw new FormQuestionTypeException('invalid_range', 'config.min');
        }

        if ($integer) {
            if (($min !== null && floor($min) !== (float) $min) || ($max !== null && floor($max) !== (float) $max)) {
                throw new FormQuestionTypeException('invalid_range', 'config.range');
            }
        }

        $step = $config['step'] ?? null;

        if ($step !== null) {
            if ((!is_int($step) && !is_float($step)) || $step <= 0 || !is_finite((float) $step)) {
                throw new FormQuestionTypeException('invalid_step', 'config.step');
            }
        }

        return ['integer' => $integer, 'min' => $min, 'max' => $max, 'step' => $step];
    }

    public function normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed
    {
        if ($answer === null) {
            return null;
        }

        if (!is_int($answer) && !is_float($answer)) {
            throw new FormQuestionTypeException('invalid_type', 'answers.' . $context->question['id']);
        }

        if (is_float($answer) && !is_finite($answer)) {
            throw new FormQuestionTypeException('invalid_type', 'answers.' . $context->question['id']);
        }

        if (($context->question['config']['integer'] ?? false) === true) {
            if (is_float($answer) && floor($answer) !== $answer) {
                throw new FormQuestionTypeException('invalid_type', 'answers.' . $context->question['id']);
            }

            return (int) $answer;
        }

        return is_int($answer) ? (float) $answer : $answer;
    }

    public function validateAnswer(mixed $answer, FormQuestionContext $context): array
    {
        $codes = [];
        $required = ($context->question['required'] ?? false) === true;

        if ($answer === null) {
            return $required ? ['required'] : [];
        }

        $config = $context->question['config'] ?? [];

        if (isset($config['min']) && $answer < $config['min']) {
            $codes[] = 'out_of_range';
        }

        if (isset($config['max']) && $answer > $config['max']) {
            $codes[] = 'out_of_range';
        }

        if (isset($config['step']) && $config['step'] > 0 && !$this->matchesStep((float) $answer, (float) $config['step'])) {
            $codes[] = 'invalid_step';
        }

        return $codes;
    }

    private function matchesStep(float $value, float $step): bool
    {
        $quotient = $value / $step;

        return abs($quotient - round($quotient)) <= self::STEP_EPSILON;
    }
}
