<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Mfa\Telegram;

/**
 * Client HTTPS de l'API Bot Telegram.
 *
 * L'hôte est fixe et le protocole est HTTPS uniquement. Aucune redirection
 * n'est suivie, les délais sont courts et la réponse est bornée. Le jeton fait
 * partie de l'URL mais n'est jamais journalisé.
 */
final class HttpTelegramBotClient extends TelegramBotClient
{
    private const MAX_RESPONSE_BYTES = 1_048_576;
    private const TOKEN_PATTERN = '/\A\d{1,20}:[A-Za-z0-9_-]{20,200}\z/D';
    private const METHOD_PATTERN = '/\A[A-Za-z][A-Za-z0-9]{0,31}\z/D';

    public function call(string $token, string $method, array $payload = [], int $timeout = 5): array
    {
        if (preg_match(self::TOKEN_PATTERN, $token) !== 1 || preg_match(self::METHOD_PATTERN, $method) !== 1) {
            return $this->failure('invalid_request');
        }

        $body = $payload === []
            ? '{}'
            : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $response = '';
        $tooLarge = false;

        $handle = curl_init('https://api.telegram.org/bot' . $token . '/' . $method);
        if ($handle === false) {
            return $this->failure('network');
        }

        curl_setopt_array($handle, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => max(1, $timeout),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_WRITEFUNCTION => static function ($curl, string $data) use (&$response, &$tooLarge): int {
                $response .= $data;
                if (strlen($response) > self::MAX_RESPONSE_BYTES) {
                    $tooLarge = true;

                    return 0;
                }

                return strlen($data);
            },
        ]);

        curl_exec($handle);
        $errno = curl_errno($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        unset($handle);

        if ($errno !== 0) {
            return $this->failure($tooLarge ? 'response_too_large' : 'network');
        }

        $data = json_decode($response, true);
        if (!is_array($data)) {
            return [
                'ok' => false,
                'result' => null,
                'error_code' => $status >= 400 ? $status : 0,
                'description' => 'invalid_response',
            ];
        }

        $ok = ($data['ok'] ?? false) === true && $status >= 200 && $status < 300;

        return [
            'ok' => $ok,
            'result' => $data['result'] ?? null,
            'error_code' => (int) ($data['error_code'] ?? ($ok ? 0 : $status)),
            'description' => (string) ($data['description'] ?? ''),
        ];
    }

    /** @return array{ok:bool,result:mixed,error_code:int,description:string} */
    private function failure(string $description): array
    {
        return [
            'ok' => false,
            'result' => null,
            'error_code' => 0,
            'description' => $description,
        ];
    }
}
