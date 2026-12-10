<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification\Transport;

/** Contrat minimal d'un canal qui envoie un titre et un message. */
interface NotificationChannel
{
    public function send(string $title, string $message): void;
}
