<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Numéro de téléphone sous forme de chaîne.
 *
 * Les séparateurs usuels sont conservés : un numéro n'est jamais converti en
 * nombre, ce qui perdrait le zéro initial et les préfixes internationaux. La
 * validation refuse les lettres et les valeurs trop courtes.
 */
final class TelephoneQuestionType extends AbstractQuestionType
{
    public const DEFAULT_MAX_LENGTH = 32;
    public const MIN_LENGTH = 3;

    /** Caractères admis : chiffres, préfixe +, parenthèses, tirets, points et espaces. */
    private const ALLOWED_PATTERN = '/\A[0-9+().\-\s]+\z/u';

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
        $required = ($context->question['required'] ?? false) === true;

        if ($answer === null || $answer === '') {
            return $required ? ['required'] : [];
        }

        $codes = [];
        $maxLength = $context->question['config']['max_length'] ?? self::DEFAULT_MAX_LENGTH;

        if (mb_strlen($answer) > $maxLength) {
            $codes[] = 'too_long';
        }

        if (mb_strlen($answer) < self::MIN_LENGTH) {
            $codes[] = 'too_short';
        }

        if (preg_match(self::ALLOWED_PATTERN, $answer) !== 1) {
            $codes[] = 'invalid_telephone';
        } elseif (preg_match_all('/\d/u', $answer) < self::MIN_LENGTH) {
            // Un numéro composé uniquement de séparateurs reste invalide.
            $codes[] = 'invalid_telephone';
        }

        return $codes;
    }
}
