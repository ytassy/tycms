<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Saisie libre courte.
 *
 * Les espaces de bord sont retirés avant validation et persistance ; la
 * longueur est bornée par la configuration du type, elle-même bornée à 255.
 */
final class TextQuestionType extends AbstractQuestionType
{
    public const DEFAULT_MAX_LENGTH = 255;

    public function getDefaultConfig(): array
    {
        return ['max_length' => self::DEFAULT_MAX_LENGTH];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['max_length'], 'config');

        return ['max_length' => $this->readMaxLength($config, self::DEFAULT_MAX_LENGTH, self::DEFAULT_MAX_LENGTH)];
    }

    public function normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed
    {
        if ($answer === null) {
            return null;
        }

        if (!is_string($answer)) {
            throw new FormQuestionTypeException('invalid_type', 'answers.' . $context->question['id']);
        }

        return trim($answer);
    }

    public function validateAnswer(mixed $answer, FormQuestionContext $context): array
    {
        $codes = [];
        $required = ($context->question['required'] ?? false) === true;

        if ($required && ($answer === null || $answer === '')) {
            $codes[] = 'required';
        }

        $maxLength = $context->question['config']['max_length'] ?? self::DEFAULT_MAX_LENGTH;

        if (is_string($answer) && mb_strlen($answer) > $maxLength) {
            $codes[] = 'too_long';
        }

        return $codes;
    }
}
