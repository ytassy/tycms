<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Valeur numérique continue entre deux bornes.
 *
 * Le pas est facultatif ; quand il est déclaré, la valeur doit s'y aligner avec
 * la tolérance flottante du type. `0` reste une valeur présente.
 */
final class SliderQuestionType extends AbstractQuestionType
{
    public function getDefaultConfig(): array
    {
        return ['min' => 0, 'max' => 100, 'step' => 1];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['min', 'max', 'step'], 'config');

        $min = $config['min'] ?? 0;
        $max = $config['max'] ?? 100;

        foreach (['min' => $min, 'max' => $max] as $key => $value) {
            if (!is_int($value) && !is_float($value)) {
                throw new FormQuestionTypeException('invalid_option', 'config.' . $key);
            }

            if (is_float($value) && !is_finite($value)) {
                throw new FormQuestionTypeException('invalid_option', 'config.' . $key);
            }
        }

        if ($min >= $max) {
            throw new FormQuestionTypeException('invalid_range', 'config.min');
        }

        $step = $config['step'] ?? 1;

        if ((!is_int($step) && !is_float($step)) || $step <= 0 || (is_float($step) && !is_finite($step))) {
            throw new FormQuestionTypeException('invalid_step', 'config.step');
        }

        return ['min' => $min, 'max' => $max, 'step' => $step];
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

        return $answer;
    }

    public function validateAnswer(mixed $answer, FormQuestionContext $context): array
    {
        $required = ($context->question['required'] ?? false) === true;

        if ($answer === null) {
            return $required ? ['required'] : [];
        }

        $config = $context->question['config'] ?? [];
        $codes = [];

        if (isset($config['min']) && $answer < $config['min']) {
            $codes[] = 'out_of_range';
        }

        if (isset($config['max']) && $answer > $config['max']) {
            $codes[] = 'out_of_range';
        }

        if (isset($config['step']) && !NumericStep::matches((float) $answer, (float) $config['step'])) {
            $codes[] = 'invalid_step';
        }

        return $codes;
    }
}
