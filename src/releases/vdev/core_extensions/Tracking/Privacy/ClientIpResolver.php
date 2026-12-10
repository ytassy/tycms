<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Privacy;

use YTassy\Tycms\Request\Request;

/**
 * Résolution de l'adresse IP réellement utilisée par le client.
 *
 * Trois modes explicites :
 * - remote : REMOTE_ADDR seul, sûr par défaut ;
 * - cloudflare : CF-Connecting-IP, à réserver à un site réellement derrière
 *   Cloudflare et dont l'origine est restreinte aux adresses Cloudflare ;
 * - x_forwarded_for : X-Forwarded-For uniquement si l'adresse directe figure
 *   dans la liste des proxys de confiance. La chaîne est lue de droite à
 *   gauche et les proxys connus sont sautés.
 *
 * Aucun mode ne devine le proxy : une configuration absente ou invalide
 * retombe sur REMOTE_ADDR.
 */
final class ClientIpResolver
{
    /**
     * @param array<string, mixed> $config Configuration normalisée du Space.
     */
    public function resolve(Request $request, array $config): ?string
    {
        $remote = $this->validIp($request->server['REMOTE_ADDR'] ?? '');
        $mode = (string) ($config['ip_source'] ?? 'remote');

        if ($mode === 'cloudflare') {
            $candidate = $request->header('CF-Connecting-IP');
            $ip = is_string($candidate) ? $this->validIp($candidate) : null;

            return $ip ?? $remote;
        }

        if ($mode === 'x_forwarded_for') {
            $trusted = $config['trusted_proxies'] ?? [];
            if (!is_array($trusted) || $remote === null || !$this->isTrusted($remote, $trusted)) {
                return $remote;
            }

            $candidate = $request->header('X-Forwarded-For');
            if (!is_string($candidate) || trim($candidate) === '') {
                return $remote;
            }

            // Le client est le premier élément non fiable en partant de la
            // droite. Un client ne peut pas se faire passer pour un proxy
            // seulement en préfixant l'en-tête.
            $chain = array_reverse(array_map('trim', explode(',', $candidate)));
            foreach ($chain as $address) {
                $ip = $this->validIp($address);
                if ($ip === null || $this->isTrusted($ip, $trusted)) {
                    continue;
                }

                return $ip;
            }

            return $remote;
        }

        return $remote;
    }

    private function validIp(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '' || filter_var($value, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $packed = inet_pton($value);
        if ($packed === false) {
            return null;
        }

        $normalized = inet_ntop($packed);

        return is_string($normalized) ? $normalized : null;
    }

    /** @param list<string> $proxies */
    private function isTrusted(string $ip, array $proxies): bool
    {
        $packed = inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        foreach ($proxies as $entry) {
            if (!is_string($entry) || $entry === '') {
                continue;
            }

            $parts = explode('/', $entry, 2);
            $network = inet_pton($parts[0]);
            if ($network === false || strlen($network) !== strlen($packed)) {
                continue;
            }

            if (!isset($parts[1])) {
                if ($packed === $network) {
                    return true;
                }

                continue;
            }

            $prefix = (int) $parts[1];
            if ($prefix < 1 || $prefix > strlen($packed) * 8) {
                continue;
            }

            $bytes = intdiv($prefix, 8);
            $bits = $prefix % 8;

            if ($bytes > 0 && substr($packed, 0, $bytes) !== substr($network, 0, $bytes)) {
                continue;
            }

            if ($bits === 0) {
                return true;
            }

            $mask = (0xFF << (8 - $bits)) & 0xFF;
            if ((ord($packed[$bytes]) & $mask) === (ord($network[$bytes]) & $mask)) {
                return true;
            }
        }

        return false;
    }
}
