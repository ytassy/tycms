<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime;

/**
 * Résultat d'une normalisation de réponses.
 *
 * `answers` contient une clé pour chaque question de la version, même sans
 * réponse (`null`, ou `[]` pour une multi-sélection). `errors` regroupe les
 * codes stables par identifiant de question, au format attendu par l'interface.
 */
final class FormRuntimeResult
{
    /** @var array<string, mixed> */
    private array $answers = [];

    /** @var array<string, list<string>> */
    private array $errors = [];

    public function setAnswer(string $questionId, mixed $value): void
    {
        $this->answers[$questionId] = $value;
    }

    public function addError(string $questionId, string $code): void
    {
        $this->errors[$questionId] ??= [];

        if (!in_array($code, $this->errors[$questionId], true)) {
            $this->errors[$questionId][] = $code;
        }
    }

    /** @return array<string, mixed> */
    public function answers(): array
    {
        return $this->answers;
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /** @return array{answers: array<string, mixed>, errors: array<string, list<string>>, valid: bool} */
    public function toArray(): array
    {
        return [
            'answers' => $this->answers,
            'errors' => $this->errors,
            'valid' => $this->isValid(),
        ];
    }
}
