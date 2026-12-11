<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Mfa;

/** Normalisation et masquage d'un numéro destiné aux SMS. */
final class PhoneNumber
{
    /** Accepte uniquement le format international explicite. */
    public static function normalize(string $phone): ?string
    {
        $phone = preg_replace('/[\s\.\-\(\)]+/', '', trim($phone)) ?? '';
        if ($phone === '' || strlen($phone) > 16 || preg_match('/\A\+[1-9][0-9]{7,14}\z/D', $phone) !== 1) {
            return null;
        }

        return $phone;
    }

    /** Masque tout sauf l'indicatif et les deux derniers chiffres. */
    public static function mask(string $phone): string
    {
        if (strlen($phone) < 5) {
            return '•••';
        }

        $prefix = substr($phone, 0, 3);
        $suffix = substr($phone, -2);

        return $prefix . str_repeat('•', max(2, strlen($phone) - 5)) . $suffix;
    }
}
