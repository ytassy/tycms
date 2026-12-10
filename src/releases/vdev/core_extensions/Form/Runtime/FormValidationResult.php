<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Runtime;

/**
 * Résultat d'une validation de contenu.
 *
 * Les erreurs bloquent l'enregistrement ou la publication ; les avertissements
 * signalent une limite acceptable en brouillon. Le code est stable et le chemin
 * désigne le nœud fautif : aucun message traduit n'est fabriqué ici.
 */
final class FormValidationResult
{
    /** @var list<array{path: string, code: string, params: array<string, mixed>}> */
    private array $errors = [];

    /** @var list<array{path: string, code: string, params: array<string, mixed>}> */
    private array $warnings = [];

    /** @param array<string, mixed> $params */
    public function addError(string $path, string $code, array $params = []): void
    {
        $this->errors[] = ['path' => $path, 'code' => $code, 'params' => $params];
    }

    /** @param array<string, mixed> $params */
    public function addWarning(string $path, string $code, array $params = []): void
    {
        $this->warnings[] = ['path' => $path, 'code' => $code, 'params' => $params];
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /** @return list<array{path: string, code: string, params: array<string, mixed>}> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** @return list<array{path: string, code: string, params: array<string, mixed>}> */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /** @return list<string> */
    public function errorCodes(): array
    {
        return array_values(array_unique(array_column($this->errors, 'code')));
    }

    /** @return array{valid: bool, errors: list<array<string, mixed>>, warnings: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return [
            'valid' => $this->isValid(),
            'errors' => $this->errors,
            'warnings' => $this->warnings,
        ];
    }
}
