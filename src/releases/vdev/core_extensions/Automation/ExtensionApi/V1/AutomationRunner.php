<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1;

/** Exécution d'un scénario transitoire, sans run ni outbox. */
interface AutomationRunner
{
    /**
     * @param array<mixed> $input
     * @return array<string, mixed>
     */
    public function runTransient(int $spaceId, string $triggerId, string $scenarioKey, array $input): array;
}
