<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Language\Action;

use YTassy\Tycms\CoreExts\Automation\Language\Registry\FunctionEffect;

/** Définition d’action portée par une version du langage. */
final readonly class AutomationActionDefinition
{
    /**
     * @param list<AutomationParameterDefinition> $parameters
     * @param list<string> $requiredPermissions
     * @param array<string, mixed>|null $returnSchema
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $handlerClass,
        public string $description = '',
        public array $parameters = [],
        public string $returnType = 'mixed',
        public string $effect = FunctionEffect::WRITE,
        public array $requiredPermissions = [],
        public string $targetSpace = 'scenario',
        public int $timeoutSeconds = 10,
        public int $maxOutputBytes = 65536,
        public ?array $returnSchema = null,
    ) {
    }
}
