<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1;

/** Émission d'événements et déclenchement synchrone de scénarios. */
interface AutomationTrigger
{
    /**
     * @param array<mixed> $payload
     */
    public function emit(
        int $spaceId,
        string $triggerId,
        array $payload,
        string $principalType = AutomationPrincipalType::USER,
        ?int $principalId = null,
        ?string $targetScenarioKey = null,
    ): ?string;

    /**
     * @return list<array<string, mixed>>
     */
    public function drainEvent(string $eventId): array;

    /**
     * @param array<mixed> $payload
     */
    public function triggerNow(
        int $spaceId,
        string $triggerId,
        array $payload,
        ?int $actorId = null,
        ?string $scenarioKey = null,
        ?string $dedupKey = null,
    ): AutomationTriggerResult;
}
