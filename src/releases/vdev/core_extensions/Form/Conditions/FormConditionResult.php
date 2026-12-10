<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Conditions;

/**
 * Résultat déterministe de l'exécution des règles.
 *
 * `visibility` contient la visibilité effective des pages, sections et
 * éléments, ancêtres compris. `controlledValues` ne contient que les questions
 * ciblées par une action de valeur active, avec leur valeur brute.
 */
final readonly class FormConditionResult
{
    /**
     * @param array<string, bool> $visibility
     * @param array<string, mixed> $controlledValues
     */
    public function __construct(
        public array $visibility,
        public array $controlledValues,
    ) {
    }

    public function isVisible(string $nodeId): bool
    {
        return $this->visibility[$nodeId] ?? true;
    }

    public function isControlled(string $nodeId): bool
    {
        return array_key_exists($nodeId, $this->controlledValues);
    }

    public function controlledValue(string $nodeId): mixed
    {
        return $this->controlledValues[$nodeId] ?? null;
    }
}
