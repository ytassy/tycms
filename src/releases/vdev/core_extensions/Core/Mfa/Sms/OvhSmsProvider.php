<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Mfa\Sms;

/**
 * Adaptateur OVH SMS.
 *
 * OVH signe chaque requête avec l'heure de son serveur. Le corps envoyé et le
 * corps signé sont la même chaîne, sans réencodage intermédiaire.
 */
final class OvhSmsProvider implements SmsProvider
{
    private const ENDPOINTS = [
        'eu' => 'https://eu.api.ovh.com/1.0',
        'ca' => 'https://ca.api.ovh.com/1.0',
        'us' => 'https://api.us.ovhcloud.com/1.0',
    ];

    public function __construct(private readonly SmsHttpClient $client)
    {
    }

    public function send(string $recipient, string $message, array $configuration): bool
    {
        $base = self::ENDPOINTS[(string) ($configuration['endpoint'] ?? 'eu')] ?? self::ENDPOINTS['eu'];
        $applicationKey = trim((string) ($configuration['application_key'] ?? ''));
        $applicationSecret = trim((string) ($configuration['application_secret'] ?? ''));
        $consumerKey = trim((string) ($configuration['consumer_key'] ?? ''));
        $service = trim((string) ($configuration['service'] ?? ''));
        $sender = trim((string) ($configuration['sender'] ?? ''));
        if ($applicationKey === '' || $applicationSecret === '' || $consumerKey === '' || $service === '') {
            throw new SmsProviderException('SMS_OVH_CONFIG_MISSING');
        }

        $time = $this->serverTime($base);
        $url = $base . '/sms/' . rawurlencode($service) . '/jobs';
        $payload = [
            'message' => $message,
            'receivers' => [$recipient],
        ];
        if ($sender !== '') {
            $payload['sender'] = $sender;
        }
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $signature = '$1$' . sha1(
            $applicationSecret . '+' . $consumerKey . '+POST+' . $url . '+' . $body . '+' . $time
        );

        $response = $this->client->request('POST', $url, [
            'X-Ovh-Application: ' . $applicationKey,
            'X-Ovh-Consumer: ' . $consumerKey,
            'X-Ovh-Timestamp: ' . $time,
            'X-Ovh-Signature: ' . $signature,
            'Content-Type: application/json',
            'Accept: application/json',
        ], $body);

        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new SmsProviderException(
                'SMS_OVH_HTTP_' . $response['status'],
                (int) $response['status'],
            );
        }

        return true;
    }

    private function serverTime(string $base): int
    {
        $response = $this->client->request('GET', $base . '/auth/time');
        if ($response['status'] !== 200 || preg_match('/\A[0-9]{9,11}\z/D', trim($response['body'])) !== 1) {
            throw new SmsProviderException('SMS_OVH_TIME_INVALID', (int) $response['status']);
        }

        return (int) trim($response['body']);
    }
}
