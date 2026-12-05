<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Dashboard;

use JsonException;

/**
 * Jeton signé qui atteste qu’un dashboard a été rendu dans une page autorisée.
 *
 * Il ne transporte aucun droit : le rôle du dashboard est revérifié à chaque
 * appel. Il empêche simplement de requêter un dashboard arbitraire par son
 * identifiant en dehors d’une page qui l’a réellement affiché.
 */
final class DashboardPublicToken
{
    private const TTL_SECONDS = 3600;

    public function __construct(private readonly string $secret)
    {
    }

    public function issue(int $dashboardId, int $spaceId, int $pageId): string
    {
        $payload = $this->encode([
            'v' => 1,
            'd' => $dashboardId,
            's' => $spaceId,
            'p' => $pageId,
            'exp' => time() + self::TTL_SECONDS,
        ]);

        return $payload . '.' . $this->signature($payload);
    }

    /**
     * @return array{dashboard_id: int, space_id: int, page_id: int}|null
     */
    public function verify(string $token): ?array
    {
        if ($this->secret === '') {
            return null;
        }

        $parts = explode('.', $token);

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        [$payload, $signature] = $parts;

        if (!hash_equals($this->signature($payload), $signature)) {
            return null;
        }

        try {
            $decoded = json_decode($this->decode($payload), true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($decoded)
            || ($decoded['v'] ?? null) !== 1
            || !isset($decoded['d'], $decoded['s'], $decoded['p'], $decoded['exp'])
            || !is_int($decoded['d'])
            || !is_int($decoded['s'])
            || !is_int($decoded['p'])
            || !is_int($decoded['exp'])
            || $decoded['exp'] < time()) {
            return null;
        }

        return [
            'dashboard_id' => $decoded['d'],
            'space_id' => $decoded['s'],
            'page_id' => $decoded['p'],
        ];
    }

    /** @param array<string, int> $payload */
    private function encode(array $payload): string
    {
        return $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function decode(string $payload): string
    {
        $normalized = strtr($payload, '-_', '+/');
        $normalized .= str_repeat('=', (4 - strlen($normalized) % 4) % 4);
        $decoded = base64_decode($normalized, true);

        return $decoded === false ? '' : $decoded;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function signature(string $payload): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, $this->secret, true)), '+/', '-_'), '=');
    }
}
