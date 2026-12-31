<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Notification;

/** Enregistrement public d'un type de canal de notification. */
interface NotificationChannelCatalog
{
    public function register(NotificationChannelDefinition $channel): void;
}
