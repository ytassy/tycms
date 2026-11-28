<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification\Transport;

/**
 * Envoi Telegram par l'API officielle.
 *
 * L'hôte est fixe : le jeton ne peut pas détourner l'appel vers un autre
 * service. Le texte est borné à la longueur acceptée par Telegram.
 */
final class TelegramChannel implements NotificationChannel
{
    private const MAX_TEXT_LENGTH = 4096;

    public function __construct(
        private readonly string $token,
        private readonly string $chatId,
    ) {
        if ($token === '' || $chatId === '') {
            throw new \InvalidArgumentException('Configuration Telegram incomplète.');
        }
    }

    public function send(string $title, string $message): void
    {
        $text = mb_substr($title . "\n" . $message, 0, self::MAX_TEXT_LENGTH, 'UTF-8');

        CurlNotificationTransport::postForm(
            'https://api.telegram.org/bot' . $this->token . '/sendMessage',
            [
                'chat_id' => $this->chatId,
                'text' => $text,
                'disable_web_page_preview' => true,
            ],
        );
    }
}
