<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1;

/** Lecture des scénarios publiés et de leur éligibilité aux déclencheurs. */
interface AutomationScenarios
{
    public function find(int $spaceId, string $key): ?AutomationScenario;

    public function findPublished(
        int $spaceId,
        string $key,
        string $triggerId,
        bool $requireAuthor = false,
    ): ?AutomationScenario;

    /**
     * @return list<AutomationScenario>
     */
    public function findActiveForTrigger(int $spaceId, string $triggerId): array;

    public function countRecentEvents(int $spaceId, string $triggerId, int $seconds): int;

    public function countRecentDetachedRuns(int $spaceId, string $triggerId, int $seconds): int;
}
