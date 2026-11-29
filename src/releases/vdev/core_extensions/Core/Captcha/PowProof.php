<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Captcha;

/**
 * Vérification pure de la preuve de travail.
 *
 * Le calcul porte sur les octets ASCII exacts de `challenge + ":" + nonce`.
 * Le contrôle couvre aussi les bits partiels du dernier octet lorsque la
 * difficulté n'est pas un multiple de huit, pour rester identique au Worker
 * exécuté dans le navigateur.
 */
final class PowProof
{
    private function __construct()
    {
    }

    public static function hasLeadingZeroBits(string $challenge, string $nonce, int $difficulty): bool
    {
        if ($difficulty < 0) {
            return false;
        }

        if ($difficulty === 0) {
            return true;
        }

        $hash = hash('sha256', $challenge . ':' . $nonce, true);
        $bits = 0;

        for ($index = 0, $length = strlen($hash); $index < $length; $index++) {
            $byte = ord($hash[$index]);

            if ($byte === 0) {
                $bits += 8;

                if ($bits >= $difficulty) {
                    return true;
                }

                continue;
            }

            // Nombre de zéros de tête dans cet octet non nul.
            $bits += 8 - strlen(decbin($byte));

            break;
        }

        return $bits >= $difficulty;
    }
}
