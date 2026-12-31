<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;
use YTassy\Tycms\Lib\HtmlSanitizer\HtmlSanitizer;

/**
 * Réponse en texte riche.
 *
 * Le HTML est purifié à l'entrée, avant validation et persistance. La présence
 * est évaluée sur le texte ou un média réellement présent, jamais sur des
 * balises vides. La limite est exprimée en octets de HTML purifié.
 */
final class RichTextQuestionType extends AbstractQuestionType
{
    public const DEFAULT_MAX_LENGTH = 100_000;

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

        return HtmlSanitizer::sanitize($answer);
    }

    public function validateAnswer(mixed $answer, FormQuestionContext $context): array
    {
        $required = ($context->question['required'] ?? false) === true;

        if ($answer === null || $answer === '') {
            return $required ? ['required'] : [];
        }

        $codes = [];
        $maxLength = $context->question['config']['max_length'] ?? self::DEFAULT_MAX_LENGTH;

        if (strlen($answer) > $maxLength) {
            $codes[] = 'too_long';
        }

        if ($required && !$this->hasContent($answer)) {
            $codes[] = 'required';
        }

        return $codes;
    }

    /** Un média seul compte comme contenu ; un paragraphe vide ne compte pas. */
    private function hasContent(string $html): bool
    {
        if (preg_match('/<(img|video|iframe|audio)\b/i', $html) === 1) {
            return true;
        }

        return trim(strip_tags($html)) !== '';
    }
}
