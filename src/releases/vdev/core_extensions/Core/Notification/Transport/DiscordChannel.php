<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification\Transport;

/**
 * Envoi vers un webhook entrant Discord.
 *
 * L'hôte et le préfixe de chemin officiels sont exigés, sans redirection ni
 * URL de service interne. Le texte est borné à la longueur du canal.
 */
final class DiscordChannel implements NotificationChannel
{
    private const MAX_TEXT_LENGTH = 2000;

    public function __construct(private readonly string $webhookUrl)
    {
        $parts = parse_url($webhookUrl);
        $host = is_array($parts) ? ($parts['host'] ?? '') : '';
        $path = is_array($parts) ? ($parts['path'] ?? '') : '';

        if (!is_array($parts)
            || ($parts['scheme'] ?? '') !== 'https'
            || !in_array($host, ['discord.com', 'discordapp.com'], true)
            || !str_starts_with($path, '/api/webhooks/')
            || filter_var($webhookUrl, FILTER_VALIDATE_URL) === false) {
            throw new \InvalidArgumentException('URL de webhook Discord invalide.');
        }
    }

    public function send(string $title, string $message): void
    {
        CurlNotificationTransport::postJson($this->webhookUrl, [
            'content' => mb_substr($title . "\n" . $message, 0, self::MAX_TEXT_LENGTH, 'UTF-8'),
        ]);
    }
}
