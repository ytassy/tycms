<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Couleur hexadécimale `#RRGGBB` ou `#RRGGBBAA`.
 *
 * La valeur est stockée en minuscules pour que deux saisies équivalentes
 * produisent la même réponse. La transparence n'est admise que si le type le
 * déclare, en cohérence avec le composant de couleur de l'interface.
 */
final class ColorQuestionType extends AbstractQuestionType
{
    private const COLOR_PATTERN = '/\A#[0-9a-f]{6}(?:[0-9a-f]{2})?\z/';

    public function getDefaultConfig(): array
    {
        return ['allowAlpha' => false];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['allowAlpha'], 'config');

        $allowAlpha = $config['allowAlpha'] ?? false;

        if (!is_bool($allowAlpha)) {
            throw new FormQuestionTypeException('invalid_option', 'config.allowAlpha');
        }

        return ['allowAlpha' => $allowAlpha];
    }

    public function normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed
    {
        if ($answer === null) {
            return null;
        }

        if (!is_string($answer)) {
            throw new FormQuestionTypeException('invalid_type', 'answers.' . $context->question['id']);
        }

        return strtolower(trim($answer));
    }

    public function validateAnswer(mixed $answer, FormQuestionContext $context): array
    {
        $required = ($context->question['required'] ?? false) === true;

        if ($answer === null || $answer === '') {
            return $required ? ['required'] : [];
        }

        if (preg_match(self::COLOR_PATTERN, $answer) !== 1) {
            return ['invalid_color'];
        }

        $allowAlpha = ($context->question['config']['allowAlpha'] ?? false) === true;

        if (!$allowAlpha && strlen($answer) === 9) {
            return ['invalid_color'];
        }

        return [];
    }
}
