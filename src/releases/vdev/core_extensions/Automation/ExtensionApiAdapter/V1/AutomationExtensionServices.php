<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationEventBuffer;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationNotifications;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationTrigger;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\Services\AutomationServices;
use YTassy\Tycms\CoreExts\Automation\Plugin;

final class AutomationExtensionServices extends BaseApplicationItem implements AutomationServices, AutomationNotifications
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

    private function plugin(): Plugin
    {
        $plugin = $this->app->getExtensions()['plg_automation'] ?? null;

        if (!$plugin instanceof Plugin) {
            throw new \LogicException('Le plugin Automation n’est pas chargé.');
        }

        return $plugin;
    }
}
