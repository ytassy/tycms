<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Privacy;

/**
 * Anonymisation de l'adresse IP avant stockage.
 *
 * L'IP complète reste disponible en mémoire pour une éventuelle
 * géolocalisation pendant la requête. Seule la valeur retournée est écrite.
 * Aucun en-tête de proxy n'est lu ici : l'adresse doit venir de REMOTE_ADDR,
 * sinon un client pourrait choisir sa propre IP.
 */
final class IpAnonymizer
{
    /**
     * IPv4 : dernier octet à zéro.
     * IPv6 : 80 derniers bits à zéro, soit un préfixe /48.
     */
    public function anonymize(string $ip, bool $anonymize): ?string
    {
        $ip = trim($ip);
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        if (!$anonymize) {
            return $ip;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $parts = explode('.', $ip);
            $parts[3] = '0';

            return implode('.', $parts);
        }

        $packed = inet_pton($ip);
        if ($packed === false || strlen($packed) !== 16) {
            return null;
        }

        // Conserver les 6 premiers octets (48 bits) et remettre les 10 autres à zéro.
        $masked = substr($packed, 0, 6) . str_repeat("\0", 10);
        $result = inet_ntop($masked);

        return is_string($result) ? $result : null;
    }
}
