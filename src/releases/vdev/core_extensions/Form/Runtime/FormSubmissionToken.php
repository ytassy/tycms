<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Runtime;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeException;

/**
 * Jeton public de soumission, signé et expirant.
 *
 * Il ne contient ni réponse ni donnée personnelle : un identifiant aléatoire,
 * le formulaire et la version, le contexte d'hôte et une empreinte de session.
 * Le hash du jeton n'est stocké qu'après une soumission réussie.
 */
final class FormSubmissionToken
{
    public const VERSION = 1;
    public const DEFAULT_TTL = 7_200;

    public function __construct(private readonly string $secret)
    {
        if ($secret === '') {
            throw new \InvalidArgumentException('Le secret de signature est obligatoire.');
        }
    }

    /**
     * @param array{form_id: int, version_id: int, owner_extension: string, owner_type: string, owner_id: string, session_fingerprint: string} $claims
     */
    public function issue(array $claims, int $ttl = self::DEFAULT_TTL): string
    {
        $payload = [
            'v' => self::VERSION,
            'id' => bin2hex(random_bytes(16)),
            'form_id' => (int) $claims['form_id'],
            'version_id' => (int) $claims['version_id'],
            'owner_extension' => (string) $claims['owner_extension'],
            'owner_type' => (string) $claims['owner_type'],
            'owner_id' => (string) $claims['owner_id'],
            'session_fingerprint' => (string) $claims['session_fingerprint'],
            'exp' => time() + max(1, $ttl),
        ];

        $encoded = self::encode(json_encode($payload, JSON_THROW_ON_ERROR));
        $signature = self::encode(hash_hmac('sha256', $encoded, $this->key(), true));

        return $encoded . '.' . $signature;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws FormRuntimeException
     */
    public function verify(string $token): array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new FormRuntimeException('invalid_token');
        }

        [$encoded, $signature] = $parts;
        $expected = self::encode(hash_hmac('sha256', $encoded, $this->key(), true));

        if (!hash_equals($expected, $signature)) {
            throw new FormRuntimeException('invalid_token');
        }

        $decoded = json_decode(self::decode($encoded), true);

        if (!is_array($decoded) || ($decoded['v'] ?? null) !== self::VERSION) {
            throw new FormRuntimeException('invalid_token');
        }

        // Un jeton expiré est refusé avant toute lecture métier.
        if (!is_int($decoded['exp'] ?? null) || $decoded['exp'] <= time()) {
            throw new FormRuntimeException('expired_token');
        }

        return $decoded;
    }

    /** Empreinte stockée et comparée pour empêcher le rejeu. */
    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Empreinte de session, sans révéler l'identifiant de session. */
    public function sessionFingerprint(string $sessionSecret): string
    {
        return hash_hmac('sha256', 'form-session:' . $sessionSecret, $this->key());
    }

    private function key(): string
    {
        return hash_hmac('sha256', 'form-submission-token', $this->secret, true);
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /** @throws FormRuntimeException */
    private static function decode(string $value): string
    {
        $padded = strtr($value, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
        $decoded = base64_decode($padded, true);

        if ($decoded === false) {
            throw new FormRuntimeException('invalid_token');
        }

        return $decoded;
    }
}
