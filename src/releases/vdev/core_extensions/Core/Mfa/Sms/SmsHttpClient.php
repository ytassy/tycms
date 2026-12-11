<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Mfa\Sms;

/**
 * Transport HTTP minimal des fournisseurs SMS.
 *
 * Aucune SDK n'est nécessaire sur un hébergement mutualisé. Les redirections
 * sont refusées et HTTPS est imposé : un fournisseur SMS ne doit jamais être
 * joint en clair.
 */
class SmsHttpClient
{
    /** @return array{status:int,body:string} */
    public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 8): array
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new \RuntimeException('SMS_HTTP_HTTPS_REQUIRED');
        }

        $handle = curl_init($url);
        if ($handle === false) {
            throw new \RuntimeException('SMS_HTTP_INIT_FAILED');
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($handle, $options);

        $response = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $failed = $response === false || curl_errno($handle) !== 0;
        curl_close($handle);

        if ($failed) {
            // Ne pas conserver le message cURL : il peut contenir l'hôte ou l'URL.
            throw new \RuntimeException('SMS_HTTP_TRANSPORT_FAILED');
        }

        return ['status' => $status, 'body' => (string) $response];
    }
}
