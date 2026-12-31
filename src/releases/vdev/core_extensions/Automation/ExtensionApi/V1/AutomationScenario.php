<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1;

/** Vue publique d'un scénario, avec son déclencheur et sa publication. */
final readonly class AutomationScenario
{
    public function __construct(
        public int $id,
        public int $spaceId,
        public string $key,
        public string $name,
        public string $status,
        public string $principalMode,
        public ?int $executionUserId,
        public ?string $triggerId,
        public bool $triggerEnabled,
        public bool $hasPublishedVersion,
    ) {
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isAuthorReady(): bool
    {
        return $this->principalMode === AutomationPrincipalMode::AUTHOR
            && ($this->executionUserId ?? 0) > 0;
    }

    public function hasActiveTrigger(string $triggerId): bool
    {
        return $this->triggerId === $triggerId && $this->triggerEnabled;
    }
}
