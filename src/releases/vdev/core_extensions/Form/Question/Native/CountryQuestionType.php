<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Code pays ISO 3166-1 alpha-2.
 *
 * La valeur est normalisée en majuscules puis vérifiée dans le catalogue
 * serveur. Un code inconnu n'est jamais stocké, même si le client l'a proposé.
 */
final class CountryQuestionType extends AbstractQuestionType
{
    public function getDefaultConfig(): array
    {
        return [];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, [], 'config');

        return [];
    }

    public function normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed
    {
        if ($answer === null) {
            return null;
        }

        if (!is_string($answer)) {
            throw new FormQuestionTypeException('invalid_type', 'answers.' . $context->question['id']);
        }

        return strtoupper(trim($answer));
    }

    public function validateAnswer(mixed $answer, FormQuestionContext $context): array
    {
        $required = ($context->question['required'] ?? false) === true;

        if ($answer === null || $answer === '') {
            return $required ? ['required'] : [];
        }

        if (strlen($answer) !== 2 || !CountryCodeCatalog::contains($answer)) {
            return ['invalid_country'];
        }

        return [];
    }
}
