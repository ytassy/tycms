<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1;

/** File d'événements d'automatisation drainée après la transaction. */
interface AutomationEventBuffer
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

    public function drain(bool $writesCommitted): void;
}
