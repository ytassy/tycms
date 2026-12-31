<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Sélection multiple.
 *
 * La valeur persistée est une liste d'identifiants uniques, dans l'ordre de
 * sélection ; une question sans réponse vaut une liste vide, jamais `null`.
 */
final class CheckboxQuestionType extends AbstractOptionsQuestionType
{
    public function getDefaultAnswer(array $question): mixed
    {
        return [];
    }

    public function normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed
    {
        if ($answer === null) {
            return [];
        }

        if (!is_array($answer) || !array_is_list($answer)) {
            throw new FormQuestionTypeException('invalid_type', 'answers.' . $context->question['id']);
        }

        $values = [];

        foreach ($answer as $value) {
            if (!is_string($value) || $value === '') {
                throw new FormQuestionTypeException('invalid_type', 'answers.' . $context->question['id']);
            }

            // L'ordre de sélection est conservé ; un doublon client est ignoré.
            $values[$value] = $value;
        }

        return array_values($values);
    }

    public function validateAnswer(mixed $answer, FormQuestionContext $context): array
    {
        $required = ($context->question['required'] ?? false) === true;

        if ($answer === []) {
            return $required ? ['required'] : [];
        }

        $options = $this->effectiveOptions($context->question, $context);

        foreach ($answer as $value) {
            if (!$this->isSelectable($value, $options, $context->allowDisabledOptions)) {
                return ['invalid_option'];
            }
        }

        return [];
    }
}
