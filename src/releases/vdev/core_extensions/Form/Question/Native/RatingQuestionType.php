<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Notation entière de 1 à `max`.
 *
 * La représentation en étoiles est purement visuelle ; la valeur persistée
 * reste un entier, sans conversion depuis une chaîne côté serveur.
 */
final class RatingQuestionType extends AbstractQuestionType
{
    public const MIN_MAX = 3;
    public const MAX_MAX = 10;
    public const DEFAULT_MAX = 5;

    public function getDefaultConfig(): array
    {
        return ['max' => self::DEFAULT_MAX];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['max'], 'config');

        $max = $config['max'] ?? self::DEFAULT_MAX;

        if (!is_int($max) || $max < self::MIN_MAX || $max > self::MAX_MAX) {
            throw new FormQuestionTypeException('invalid_option', 'config.max');
        }

        return ['max' => $max];
    }

    public function normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed
    {
        if ($answer === null) {
            return null;
        }

        if (!is_int($answer)) {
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

        $max = $context->question['config']['max'] ?? self::DEFAULT_MAX;

        if ($answer < 1 || $answer > $max) {
            return ['out_of_range'];
        }

        return [];
    }
}
