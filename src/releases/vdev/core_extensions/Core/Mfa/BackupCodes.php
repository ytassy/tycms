<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Mfa;

/**
 * Codes de secours à usage unique.
 *
 * Dix caractères tirés d'un alphabet sans ambiguïté donnent 50 bits, ce qui
 * rend une recherche exhaustive hors de portée. Le stockage est un HMAC-SHA-256
 * lié au compte et à `Configuration.secret` ; le code clair n'est jamais écrit.
 */
final class BackupCodes
{
    public const COUNT = 10;
    public const LENGTH = 10;
    public const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /** @return list<string> Codes au format XXXXX-XXXXX. */
    public static function generate(int $count = self::COUNT): array
    {
        $codes = [];
        $max = strlen(self::ALPHABET) - 1;
        for ($index = 0; $index < $count; $index++) {
            $code = '';
            for ($position = 0; $position < self::LENGTH; $position++) {
                $code .= self::ALPHABET[random_int(0, $max)];
            }
            $codes[] = substr($code, 0, 5) . '-' . substr($code, 5);
        }

        return $codes;
    }

    /** Normalise une saisie utilisateur, ou renvoie une chaîne vide si elle est invalide. */
    public static function normalize(string $code): string
    {
        $code = strtoupper(preg_replace('/[\s\-]+/', '', $code) ?? '');
        if (strlen($code) !== self::LENGTH) {
            return '';
        }

        for ($index = 0; $index < self::LENGTH; $index++) {
            if (strpos(self::ALPHABET, $code[$index]) === false) {
                return '';
            }
        }

        return $code;
    }

    /** Empreinte binaire stockée en base. */
    public static function hash(string $code, int $userId, string $pepper): string
    {
        $normalized = self::normalize($code);
        if ($normalized === '' || $pepper === '') {
            return '';
        }

        return hash_hmac('sha256', $userId . ':' . $normalized, $pepper, true);
    }

    public static function equals(string $storedHash, string $providedHash): bool
    {
        return $storedHash !== '' && $providedHash !== '' && hash_equals($storedHash, $providedHash);
    }

    /** Format d'affichage pour l'utilisateur, sans exposer le stockage. */
    public static function display(string $normalized): string
    {
        return strlen($normalized) === self::LENGTH
            ? substr($normalized, 0, 5) . '-' . substr($normalized, 5)
            : '';
    }
}
