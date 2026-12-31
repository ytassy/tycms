<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1;

/** Envoi de notifications configurées pour l'automatisation. */
interface AutomationNotifications
{
    /**
     * @param list<string>|null $only
     * @return array{sent: list<string>, failed: array<string, string>, skipped: bool}
     */
    public function sendScenario(int $spaceId, string $title, string $message, ?array $only = null): array;

    /**
     * @return array{sent: list<string>, failed: array<string, string>, skipped: bool}
     */
    public function sendProvider(
        int $spaceId,
        string $provider,
        string $title,
        string $message,
        ?string $target = null,
    ): array;
}
