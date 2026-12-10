<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification\Transport;

/**
 * Envoi vers un webhook entrant Slack.
 *
 * Seul l'hôte officiel est accepté : une URL fournie par un compte ne peut pas
 * viser un service interne (SSRF). Le texte est borné à la longueur du canal.
 */
final class SlackChannel implements NotificationChannel
{
    private const MAX_TEXT_LENGTH = 4000;

    public function __construct(private readonly string $webhookUrl)
    {
        $parts = parse_url($webhookUrl);

        if (!is_array($parts)
            || ($parts['scheme'] ?? '') !== 'https'
            || ($parts['host'] ?? '') !== 'hooks.slack.com'
            || filter_var($webhookUrl, FILTER_VALIDATE_URL) === false) {
            throw new \InvalidArgumentException('URL de webhook Slack invalide.');
        }
    }

    public function send(string $title, string $message): void
    {
        CurlNotificationTransport::postJson($this->webhookUrl, [
            'text' => mb_substr($title . "\n" . $message, 0, self::MAX_TEXT_LENGTH, 'UTF-8'),
        ]);
    }
}
