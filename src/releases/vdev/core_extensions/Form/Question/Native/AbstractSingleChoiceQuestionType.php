<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Question à choix unique : une option, ou `null`.
 *
 * `select` et `radio` ne diffèrent que par leur rendu ; la valeur et sa
 * validation sont identiques.
 */
abstract class AbstractSingleChoiceQuestionType extends AbstractOptionsQuestionType
{
    public function normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed
    {
        if ($answer === null) {
            return null;
        }

        if (!is_string($answer) || $answer === '') {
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

        if (!$this->isSelectable($answer, $this->effectiveOptions($context->question, $context), $context->allowDisabledOptions)) {
            return ['invalid_option'];
        }

        return [];
    }
}
