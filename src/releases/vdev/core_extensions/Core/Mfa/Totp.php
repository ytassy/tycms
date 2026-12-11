<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Mfa;

/**
 * Implémentation TOTP (RFC 6238) compatible avec les applications
 * d'authentification courantes : SHA-1, 6 chiffres, période de 30 secondes.
 *
 * Le secret reste en Base32, sans padding, comme dans l'URI otpauth. Aucun
 * service externe n'est appelé et aucune dépendance Composer n'est requise.
 */
final class Totp
{
    public const DIGITS = 6;
    public const PERIOD = 30;
    public const WINDOW = 1;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Secret aléatoire de 20 octets (160 bits), encodé en Base32. */
    public static function generateSecret(int $bytes = 20): string
    {
        if ($bytes < 10 || $bytes > 64) {
            throw new \InvalidArgumentException('La taille du secret TOTP est invalide.');
        }

        return self::base32Encode(random_bytes($bytes));
    }

    /** Code à un pas de temps donné, pour les tests et la vérification. */
    public static function code(string $secret, int $timeSlice, int $digits = self::DIGITS): string
    {
        if ($digits < 6 || $digits > 8) {
            throw new \InvalidArgumentException('Le nombre de chiffres TOTP est invalide.');
        }

        $key = self::base32Decode($secret);
        if ($key === '') {
            throw new \InvalidArgumentException('Le secret TOTP est invalide.');
        }

        $hash = hash_hmac('sha1', pack('J', $timeSlice), $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $binary = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);
        $modulo = 10 ** $digits;

        return str_pad((string) ($binary % $modulo), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Vérifie un code dans la fenêtre autorisée et renvoie le pas de temps
     * réellement consommé, ou null si le code est invalide.
     */
    public static function verify(string $secret, string $code, int $window = self::WINDOW, ?int $now = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code);
        if (!is_string($code) || preg_match('/^\d{6}$/D', $code) !== 1) {
            return null;
        }

        $currentSlice = intdiv($now ?? time(), self::PERIOD);
        for ($offset = -$window; $offset <= $window; $offset++) {
            $candidateSlice = $currentSlice + $offset;
            if (hash_equals(self::code($secret, $candidateSlice), $code)) {
                return $candidateSlice;
            }
        }

        return null;
    }

    /** URI de provisionnement lue par les applications d'authentification. */
    public static function provisioningUri(string $secret, string $account, string $issuer = 'TyCMS'): string
    {
        $issuer = trim($issuer) !== '' ? trim($issuer) : 'TyCMS';
        $account = trim($account) !== '' ? trim($account) : 'compte';

        return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account)
            . '?secret=' . rawurlencode($secret)
            . '&issuer=' . rawurlencode($issuer)
            . '&algorithm=SHA1&digits=' . self::DIGITS . '&period=' . self::PERIOD;
    }

    public static function base32Encode(string $data): string
    {
        if ($data === '') {
            return '';
        }

        $bits = '';
        for ($index = 0, $length = strlen($data); $index < $length; $index++) {
            $bits .= str_pad(decbin(ord($data[$index])), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            $encoded .= self::ALPHABET[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }

        return $encoded;
    }

    public static function base32Decode(string $encoded): string
    {
        // Accepter les secrets collés avec des espaces, des tirets ou en minuscules.
        $encoded = strtoupper(preg_replace('/[\s\-=]+/', '', $encoded) ?? '');
        if ($encoded === '' || preg_match('/\A[A-Z2-7]+\z/D', $encoded) !== 1) {
            return '';
        }

        $bits = '';
        for ($index = 0, $length = strlen($encoded); $index < $length; $index++) {
            $value = strpos(self::ALPHABET, $encoded[$index]);
            if ($value === false) {
                return '';
            }
            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }

        $decoded = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) < 8) {
                break;
            }
            $decoded .= chr(bindec($chunk));
        }

        return $decoded;
    }
}
