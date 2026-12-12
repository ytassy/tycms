<?php

namespace YTassy\Tycms\Lib\ObjectValidator;

use JsonSerializable;

/**
 * Immutable result of an ObjectValidator call.
 */
final class ObjectValidationResult implements JsonSerializable
{
    /**
     * @param list<ObjectValidationError> $errors
     */
    public function __construct(
        public readonly mixed $value,
        private readonly array $errors,
    ) {
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /**
     * @return list<ObjectValidationError>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getFirstError(): ?ObjectValidationError
    {
        return $this->errors[0] ?? null;
    }

    public function getErrorsAsString(): string
    {
        $messages = [];

        foreach ($this->errors as $error) {
            $field = $this->fieldLabel($error->path);

            // Le détail technique seul ne permet pas de savoir quel champ
            // corriger dans un formulaire : préfixer par le chemin lisible.
            $messages[] = $field === ''
                ? $error->message
                : "Champ « $field » : " . $error->message;
        }

        return implode("\n", $messages);
    }

    /**
     * Convertit un pointeur JSON en libellé de champ lisible.
     *
     * Exemple : /trigger_config/foo devient trigger_config.foo. La racine
     * (pointeur vide) ne produit aucun préfixe.
     */
    private function fieldLabel(string $path): string
    {
        if ($path === '') {
            return '';
        }

        return implode('.', array_map(
            static fn (string $segment): string => str_replace(['~1', '~0'], ['/', '~'], $segment),
            explode('/', ltrim($path, '/')),
        ));
    }

    public function jsonSerialize(): array
    {
        return [
            'valid' => $this->isValid(),
            'errors' => $this->errors,
        ];
    }
}
