<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification\Transport;

/**
 * Envoi vers un serveur ntfy.
 *
 * Le canal publie sur l'URL de topic fournie par l'utilisateur, qui peut être
 * `https://ntfy.sh/...` ou un serveur auto-hébergé. La destination est donc
 * libre : `WebhookUrlGuard` vérifie HTTPS et l'adresse publique, et le transport
 * épingle la résolution DNS.
 *
 * Le titre part dans l'en-tête `Title`, le texte dans le corps, et le lien
 * interne dans `Click` quand il existe. Un jeton d'accès optionnel est envoyé en
 * `Authorization: Bearer`. Un titre ramené sur une ligne empêche toute injection
 * d'en-tête.
 */
final class NtfyChannel implements NotificationChannel
{
    /** Limite par défaut d'un message ntfy. */
    private const MAX_TEXT_LENGTH = 4096;

    /** Un titre ntfy tient largement sous cette borne. */
    private const MAX_TITLE_LENGTH = 256;

    public function __construct(
        private readonly string $topicUrl,
        private readonly string $accessToken = '',
    ) {
        if ($accessToken !== '' && preg_match('/\A[\x21-\x7e]{1,512}\z/', $accessToken) !== 1) {
            throw new \InvalidArgumentException('Jeton d’accès ntfy invalide.');
        }

        WebhookUrlGuard::assertValid($topicUrl);
    }

    public function send(string $title, string $message): void
    {
        $this->sendWithClick($title, $message, null);
    }

    /** Envoi avec le lien interne de la notification, s'il existe. */
    public function sendWithClick(string $title, string $message, ?string $clickUrl): void
    {
        $headers = ['Title' => $this->singleLine($title)];

        if ($clickUrl !== null && $clickUrl !== '') {
            $headers['Click'] = $clickUrl;
        }

        if ($this->accessToken !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->accessToken;
        }

        CurlNotificationTransport::request(
            method: 'POST',
            url: $this->topicUrl,
            body: mb_substr($title . "\n" . $message, 0, self::MAX_TEXT_LENGTH, 'UTF-8'),
            headers: $headers,
            contentType: 'text/plain; charset=utf-8',
            publicTarget: true,
        );
    }

    /** Un en-tête HTTP ne peut pas contenir de retour chariot. */
    private function singleLine(string $title): string
    {
        $title = trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $title));

        return mb_substr($title === '' ? 'Notification' : $title, 0, self::MAX_TITLE_LENGTH, 'UTF-8');
    }
}
