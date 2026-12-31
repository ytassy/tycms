<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\Definition\FormTextLimits;
use YTassy\Tycms\CoreExts\Form\Definition\LocalizedText;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Consentement légal sous forme booléenne.
 *
 * Le texte du consentement est localisé dans la version. Une case décochée
 * vaut `false` ; une question obligatoire exige explicitement `true`, jamais
 * une valeur « équivalente ».
 */
final class LegalQuestionType extends AbstractQuestionType
{
    public function getDefaultConfig(): array
    {
        return ['text' => ''];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['text'], 'config');

        $text = $config['text'] ?? '';

        LocalizedText::assertLocalized($text, 'config.text', FormTextLimits::CONTENT);

        return ['text' => $text];
    }

    public function getDefaultAnswer(array $question): mixed
    {
        return false;
    }

    public function normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed
    {
        if ($answer === null) {
            return false;
        }

        if (!is_bool($answer)) {
            throw new FormQuestionTypeException('invalid_type', 'answers.' . $context->question['id']);
        }

        return $answer;
    }

    public function validateAnswer(mixed $answer, FormQuestionContext $context): array
    {
        $required = ($context->question['required'] ?? false) === true;

        if ($required && $answer !== true) {
            return ['required'];
        }

        return [];
    }
}
