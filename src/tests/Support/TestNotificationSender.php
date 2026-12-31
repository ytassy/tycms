<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Support;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Notification\INotificationSender;

/** Canal d'envoi inerte, utilisé pour valider les déclarations de canaux. */
final class TestNotificationSender implements INotificationSender
{
    public function send(string $title, string $message, array $config, array $secrets): void
    {
    }
}
