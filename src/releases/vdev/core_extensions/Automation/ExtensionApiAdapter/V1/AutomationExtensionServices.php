<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationEventBuffer;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationNotifications;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationRunner;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationScenario;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationScenarios;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationTrigger;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\Services\AutomationServices;
use YTassy\Tycms\CoreExts\Automation\Plugin;

final class AutomationExtensionServices extends BaseApplicationItem implements
    AutomationServices,
    AutomationNotifications,
    AutomationScenarios,
    AutomationRunner
{
    public function trigger(): AutomationTrigger
    {
        return $this->plugin()->getTrigger();
    }

    public function events(): AutomationEventBuffer
    {
        return $this->plugin()->getEventBuffer();
    }

    public function notifications(): AutomationNotifications
    {
        return $this;
    }

    public function scenarios(): AutomationScenarios
    {
        return $this;
    }

    public function runner(): AutomationRunner
    {
        return $this;
    }

    public function sendScenario(int $spaceId, string $title, string $message, ?array $only = null): array
    {
        return $this->plugin()->getNotificationSender()->sendScenario($spaceId, $title, $message, $only);
    }

    public function sendProvider(
        int $spaceId,
        string $provider,
        string $title,
        string $message,
        ?string $target = null,
    ): array {
        return $this->plugin()->getNotificationSender()->sendProvider(
            $spaceId,
            $provider,
            $title,
            $message,
            $target,
        );
    }

    public function find(int $spaceId, string $key): ?AutomationScenario
    {
        $repository = $this->plugin()->getAutomationRepository();
        $scenario = $repository->findScenarioByKey($spaceId, $key);

        if ($scenario === null) {
            return null;
        }

        $trigger = $repository->findTrigger((int) $scenario->id);
        $published = $repository->findPublishedVersion((int) $scenario->id) !== null;

        return new AutomationScenario(
            id: (int) $scenario->id,
            spaceId: (int) $scenario->space_id,
            key: (string) $scenario->key,
            name: (string) $scenario->name,
            status: (string) $scenario->status,
            principalMode: (string) $scenario->principal_mode,
            executionUserId: $this->nullableUserId($scenario->execution_user_id ?? null),
            triggerId: $trigger === null ? null : (string) $trigger->trigger_id,
            triggerEnabled: $trigger !== null && (int) $trigger->enabled === 1,
            hasPublishedVersion: $published,
        );
    }

    public function findPublished(
        int $spaceId,
        string $key,
        string $triggerId,
        bool $requireAuthor = false,
    ): ?AutomationScenario {
        $scenario = $this->find($spaceId, $key);

        if ($scenario === null
            || !$scenario->isActive()
            || !$scenario->hasActiveTrigger($triggerId)
            || !$scenario->hasPublishedVersion) {
            return null;
        }

        if ($requireAuthor && !$scenario->isAuthorReady()) {
            return null;
        }

        return $scenario;
    }

    public function findActiveForTrigger(int $spaceId, string $triggerId): array
    {
        $scenarios = [];

        foreach ($this->plugin()->getAutomationRepository()
            ->findActiveScenariosForTrigger($spaceId, $triggerId) as $row) {
            $scenarios[] = new AutomationScenario(
                id: (int) $row->scenario_id,
                spaceId: (int) $row->space_id,
                key: (string) $row->scenario_key,
                name: (string) $row->scenario_name,
                status: 'active',
                principalMode: (string) $row->principal_mode,
                executionUserId: $this->nullableUserId($row->execution_user_id ?? null),
                triggerId: $triggerId,
                triggerEnabled: true,
                hasPublishedVersion: true,
            );
        }

        return $scenarios;
    }

    public function countRecentEvents(int $spaceId, string $triggerId, int $seconds): int
    {
        return $this->plugin()->getAutomationRepository()
            ->countRecentEvents($spaceId, $triggerId, $seconds);
    }

    public function countRecentDetachedRuns(int $spaceId, string $triggerId, int $seconds): int
    {
        return $this->plugin()->getAutomationRepository()
            ->countRecentDetachedRuns($spaceId, $triggerId, $seconds);
    }

    public function runTransient(int $spaceId, string $triggerId, string $scenarioKey, array $input): array
    {
        return $this->plugin()->getTransientRunner()
            ->execute($spaceId, $triggerId, $scenarioKey, $input);
    }

    private function nullableUserId(mixed $value): ?int
    {
        $id = (int) ($value ?? 0);

        return $id > 0 ? $id : null;
    }

    private function plugin(): Plugin
    {
        $plugin = $this->app->getExtensions()['plg_automation'] ?? null;

        if (!$plugin instanceof Plugin) {
            throw new \LogicException('Le plugin Automation n’est pas chargé.');
        }

        return $plugin;
    }
}
