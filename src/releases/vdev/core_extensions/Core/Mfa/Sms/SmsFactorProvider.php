<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Mfa\Sms;

/**
 * Adaptateur SMS Factor.
 *
 * Le contrat exact de l'API (URL, corps, code de succès) est isolé ici pour
 * pouvoir être ajusté sans toucher au workflow MFA. Le jeton reste déchiffré
 * uniquement le temps de l'appel.
 */
final class SmsFactorProvider implements SmsProvider
{
    public const ENDPOINT = 'https://api.smsfactor.com/send';

    public function __construct(private readonly SmsHttpClient $client)
    {
    }

    public function send(string $recipient, string $message, array $configuration): bool
    {
        $token = trim((string) ($configuration['token'] ?? ''));
        $sender = trim((string) ($configuration['sender'] ?? ''));
        if ($token === '') {
            throw new \RuntimeException('SMS_FACTOR_TOKEN_MISSING');
        }

        $sms = [
            // SMS Factor attend le numéro sans le « + » dans son API JSON.
            'to' => ltrim($recipient, '+'),
            'text' => $message,
        ];
        if ($sender !== '') {
            $sms['sender'] = $sender;
        }

        $body = json_encode(['sms' => [$sms]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $response = $this->client->request('POST', self::ENDPOINT, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
            'Accept: application/json',
        ], $body);

        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new \RuntimeException('SMS_FACTOR_HTTP_' . $response['status']);
        }

        // Certaines réponses conservent un statut applicatif dans le JSON.
        $decoded = json_decode($response['body'], true);
        if (is_array($decoded) && isset($decoded['status']) && is_int($decoded['status']) && $decoded['status'] < 0) {
            throw new \RuntimeException('SMS_FACTOR_STATUS_' . $decoded['status']);
        }

        return true;
    }
}
