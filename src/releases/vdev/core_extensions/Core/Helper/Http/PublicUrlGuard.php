<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Http;

/**
 * Garde de destination des appels HTTP sortants vers une URL fournie.
 *
 * Un scénario, un canal de notification ou un import peuvent viser une URL
 * libre. Sans contrôle, le serveur pourrait être détourné vers le réseau interne
 * de l'hébergement (métadonnées cloud, base MariaDB, panneau local) : c'est une
 * surface SSRF.
 *
 * La garde impose donc :
 *
 * - un schéma explicitement autorisé par l'appelant (`https` par défaut) ;
 * - une URL sans identifiant ni fragment, de longueur bornée ;
 * - une adresse cible **publique** : toute adresse privée, réservée ou de
 *   bouclage est refusée, y compris lorsqu'elle vient d'une résolution DNS ;
 * - une résolution épinglée au moment de l'envoi (`CURLOPT_RESOLVE`), pour
 *   qu'un DNS changeant ne puisse pas viser le réseau interne entre la
 *   vérification et la connexion.
 *
 * Les erreurs remontent en `PublicUrlException` avec un code stable :
 * `invalid_config`, `address_refused` ou `dns_failed`.
 */
final class PublicUrlGuard
{
    /** Borne d'une URL de destination : très au-dessus des cas réels. */
    public const MAX_URL_LENGTH = 1024;

    /** Port par défaut de chaque schéma accepté. */
    private const DEFAULT_PORTS = ['http' => 80, 'https' => 443];

    /**
     * Valide la forme d'une URL, sans résolution DNS.
     *
     * Une adresse IP littérale est contrôlée immédiatement : elle ne doit pas
     * désigner une interface interne. Un nom d'hôte n'est résolu qu'au moment
     * de l'appel, par `resolve()`.
     *
     * @param list<string> $schemes
     *
     * @throws PublicUrlException
     */
    public static function assertValid(string $url, array $schemes = ['https']): void
    {
        self::parse($url, $schemes);
    }

    /**
     * Résout l'hôte, exige une adresse publique et retourne la cible épinglée.
     *
     * @param list<string> $schemes
     *
     * @return array{url:string, scheme:string, host:string, port:int, address:string}
     *
     * @throws PublicUrlException
     */
    public static function resolve(string $url, array $schemes = ['https']): array
    {
        $parts = self::parse($url, $schemes);

        return [
            'url' => $url,
            'scheme' => $parts['scheme'],
            'host' => $parts['host'],
            'port' => $parts['port'],
            'address' => self::resolveAddress($parts['host']),
        ];
    }

    /**
     * @param list<string> $schemes
     *
     * @return array{scheme:string, host:string, port:int}
     *
     * @throws PublicUrlException
     */
    private static function parse(string $url, array $schemes): array
    {
        $parts = parse_url($url);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? trim((string) ($parts['host'] ?? ''), '[]') : '';

        if (!is_array($parts)
            || strlen($url) > self::MAX_URL_LENGTH
            || !in_array($scheme, $schemes, true)
            || $host === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])
            || preg_match('/[\x00-\x20\x7f]/', $url) === 1
            || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new PublicUrlException('invalid_config');
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : (self::DEFAULT_PORTS[$scheme] ?? 0);

        if ($port < 1 || $port > 65535) {
            throw new PublicUrlException('invalid_config');
        }

        // Une IP littérale est utilisable tout de suite ; elle doit être
        // publique, sinon le refus est immédiat et sans DNS.
        if (filter_var($host, FILTER_VALIDATE_IP) !== false && !self::isPublicAddress($host)) {
            throw new PublicUrlException('address_refused');
        }

        return ['scheme' => $scheme, 'host' => $host, 'port' => $port];
    }

    /**
     * Première adresse publique de l'hôte, IPv4 préférée.
     *
     * Toutes les adresses retournées par le DNS doivent être publiques : une
     * réponse mixte permettrait de viser le réseau interne selon le moment où
     * la connexion est ouverte. L'appel épinglant ensuite l'adresse retenue,
     * le DNS ne peut plus changer la cible.
     *
     * @throws PublicUrlException
     */
    private static function resolveAddress(string $host): string
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $host;
        }

        $addresses = [];

        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
            if (isset($record['ip']) && is_string($record['ip'])) {
                $addresses[] = $record['ip'];
            }

            if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                $addresses[] = $record['ipv6'];
            }
        }

        // `gethostbynamel` complète les cas où seul l'IPv4 est exposé.
        foreach (@gethostbynamel($host) ?: [] as $address) {
            $addresses[] = $address;
        }

        $addresses = array_values(array_unique($addresses));

        if ($addresses === []) {
            throw new PublicUrlException('dns_failed');
        }

        foreach ($addresses as $address) {
            if (!self::isPublicAddress($address)) {
                throw new PublicUrlException('address_refused');
            }
        }

        // Un hôte double pile ne doit pas échouer si l'IPv6 n'est pas joignable.
        usort($addresses, static function (string $first, string $second): int {
            $firstIsV4 = filter_var($first, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
            $secondIsV4 = filter_var($second, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;

            return $secondIsV4 <=> $firstIsV4;
        });

        return $addresses[0];
    }

    /** Adresse publique : ni privée, ni réservée, ni de bouclage. */
    private static function isPublicAddress(string $address): bool
    {
        return filter_var(
            $address,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false;
    }
}
