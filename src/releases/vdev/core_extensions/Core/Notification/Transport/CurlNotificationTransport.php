<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification\Transport;

/**
 * Transport HTTP minimal des canaux de notification.
 *
 * Les canaux à hôte fixe (Slack, Discord, Telegram) construisent eux-mêmes
 * leur destination. ntfy et le webhook générique acceptent une URL fournie par
 * l'utilisateur : ils passent `publicTarget: true`, ce qui fait résoudre l'hôte
 * par `WebhookUrlGuard` et épingle l'adresse retenue dans `CURLOPT_RESOLVE`.
 *
 * Aucune redirection n'est suivie, les délais sont courts et la réponse est
 * bornée, pour qu'un webhook lent ou hostile ne bloque pas le worker. Seul
 * HTTPS est autorisé : le message peut contenir des données du site.
 */
final class CurlNotificationTransport
{
    /** Une réponse de webhook utile tient très largement sous cette borne. */
    private const MAX_RESPONSE_BYTES = 65536;

    /** Méthodes acceptées par le transport. */
    private const METHODS = ['GET', 'POST'];

    /** Un nom d'en-tête HTTP simple, construit par le code du canal. */
    private const HEADER_NAME_PATTERN = '/\A[A-Za-z][A-Za-z0-9-]{0,63}\z/';

    /** @param array<string, mixed> $payload @param array<string, string> $headers */
    public static function postJson(string $url, array $payload, array $headers = []): void
    {
        $body = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        self::request('POST', $url, $body, $headers, 'application/json');
    }

    /** @param array<string, mixed> $payload @param array<string, string> $headers */
    public static function postForm(string $url, array $payload, array $headers = []): void
    {
        self::request(
            'POST',
            $url,
            http_build_query($payload),
            $headers,
            'application/x-www-form-urlencoded',
        );
    }

    /** @param array<string, string> $headers */
    public static function get(string $url, array $headers = []): void
    {
        self::request('GET', $url, null, $headers, null);
    }

    /**
     * Requête HTTP bornée.
     *
     * @param array<string, string> $headers
     * @param bool $publicTarget Résout et épingle une destination publique.
     *
     * @throws NotificationException
     */
    public static function request(
        string $method,
        string $url,
        ?string $body = null,
        array $headers = [],
        ?string $contentType = null,
        bool $publicTarget = false,
    ): void {
        $method = strtoupper($method);

        if (!in_array($method, self::METHODS, true)) {
            throw new NotificationException(failureCode: 'invalid_config');
        }

        $received = 0;

        $options = [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION => static function ($curl, string $data) use (&$received): int {
                $received += strlen($data);

                return $received > self::MAX_RESPONSE_BYTES ? 0 : strlen($data);
            },
        ];

        // Destination libre : la garde vérifie la forme et l'adresse publique,
        // puis l'appel est épinglé sur l'adresse retenue.
        if ($publicTarget) {
            $target = WebhookUrlGuard::resolve($url);

            // Une IP littérale n'a pas besoin d'être résolue.
            if (filter_var($target['host'], FILTER_VALIDATE_IP) === false) {
                $address = str_contains($target['address'], ':')
                    ? '[' . $target['address'] . ']'
                    : $target['address'];

                $options[CURLOPT_RESOLVE] = [
                    $target['host'] . ':' . $target['port'] . ':' . $address,
                ];
            }
        }

        $bodyLength = null;

        if ($method === 'GET') {
            $options[CURLOPT_HTTPGET] = true;
        } else {
            $body ??= '';
            $bodyLength = strlen($body);
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        $headerLines = self::headerLines($headers, $contentType, $bodyLength);

        if ($headerLines !== []) {
            $options[CURLOPT_HTTPHEADER] = $headerLines;
        }

        $handle = curl_init($url);

        if ($handle === false) {
            throw new NotificationException();
        }

        curl_setopt_array($handle, $options);
        $result = curl_exec($handle);
        $errno = curl_errno($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        unset($handle);

        if ($errno !== 0 || $result === false) {
            throw new NotificationException($status, $errno);
        }

        if ($status < 200 || $status >= 300) {
            throw new NotificationException($status);
        }
    }

    /**
     * En-têtes HTTP, sans retour chariot possible.
     *
     * Les valeurs viennent d'un titre d'événement ou d'un jeton : un saut de
     * ligne y ouvrirait une injection d'en-tête. Une valeur douteuse est
     * refusée plutôt que corrigée en silence.
     *
     * @param array<string, string> $headers
     * @return list<string>
     *
     * @throws NotificationException
     */
    private static function headerLines(array $headers, ?string $contentType, ?int $bodyLength): array
    {
        if ($contentType !== null) {
            $headers['Content-Type'] = $contentType;
        }

        if ($bodyLength !== null && !isset($headers['Content-Length'])) {
            $headers['Content-Length'] = (string) $bodyLength;
        }

        $lines = [];

        foreach ($headers as $name => $value) {
            if (preg_match(self::HEADER_NAME_PATTERN, (string) $name) !== 1
                || preg_match('/[\r\n]/', (string) $value) === 1
                || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', (string) $value) === 1) {
                throw new NotificationException(failureCode: 'invalid_config');
            }

            $lines[] = $name . ': ' . $value;
        }

        return $lines;
    }
}
