<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification\Transport;

/**
 * Garde de destination pour les canaux à URL libre (ntfy, webhook générique).
 *
 * Slack, Discord et Telegram construisent eux-mêmes leur hôte : aucun compte ne
 * peut choisir une destination. ntfy auto-hébergé et un webhook générique, en
 * revanche, acceptent une URL fournie par l'utilisateur. Sans contrôle, le
 * worker pourrait être détourné vers le réseau interne de l'hébergement (SSRF) :
 * métadonnées cloud, base MariaDB, panneau d'administration local.
 *
 * La garde impose donc :
 *
 * - HTTPS uniquement, sans identifiant dans l'URL ni fragment ;
 * - une adresse cible **publique** : toute adresse privée, réservée ou de
 *   bouclage est refusée, y compris lorsqu'elle vient d'une résolution DNS ;
 * - une résolution épinglée au moment de l'envoi (`CURLOPT_RESOLVE`), pour
 *   qu'un DNS changeant ne puisse pas viser le réseau interne entre la
 *   vérification et la connexion.
 *
 * Les erreurs remontent en `NotificationException` avec un code stable : le
 * handler de livraison n'écrit que ce code, jamais l'URL ni la réponse.
 */
final class WebhookUrlGuard
{
    /** Borne d'une URL de destination : très au-dessus des cas réels. */
    public const MAX_URL_LENGTH = 1024;

    /** Portée par le port par défaut d'un service HTTPS. */
    private const DEFAULT_PORT = 443;

    /**
     * Valide la forme d'une URL, sans résolution DNS.
     *
     * Une adresse IP littérale est contrôlée immédiatement : elle ne doit pas
     * désigner une interface interne. Un nom d'hôte n'est résolu qu'au moment
     * de l'envoi, par `resolve()`.
     *
     * @throws NotificationException
     */
    public static function assertValid(string $url): void
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? trim((string) ($parts['host'] ?? ''), '[]') : '';

        if (!is_array($parts)
            || strlen($url) > self::MAX_URL_LENGTH
            || ($parts['scheme'] ?? '') !== 'https'
            || $host === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])
            || preg_match('/[\x00-\x20\x7f]/', $url) === 1
            || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new NotificationException(failureCode: 'invalid_config');
        }

        if (isset($parts['port']) && ((int) $parts['port'] < 1 || (int) $parts['port'] > 65535)) {
            throw new NotificationException(failureCode: 'invalid_config');
        }

        // Une IP littérale est utilisable tout de suite ; elle doit être
        // publique, sinon le refus est immédiat et sans DNS.
        if (filter_var($host, FILTER_VALIDATE_IP) !== false && !self::isPublicAddress($host)) {
            throw new NotificationException(failureCode: 'address_refused');
        }
    }

    /**
     * Résout l'hôte, exige une adresse publique et retourne la cible épinglée.
     *
     * @return array{url:string, host:string, port:int, address:string}
     *
     * @throws NotificationException
     */
    public static function resolve(string $url): array
    {
        self::assertValid($url);

        $parts = parse_url($url);
        $host = is_array($parts) ? trim((string) ($parts['host'] ?? ''), '[]') : '';
        $port = is_array($parts) && isset($parts['port']) ? (int) $parts['port'] : self::DEFAULT_PORT;

        return [
            'url' => $url,
            'host' => $host,
            'port' => $port,
            'address' => self::resolveAddress($host),
        ];
    }

    /**
     * Première adresse publique de l'hôte, IPv4 préférée.
     *
     * Toutes les adresses retournées par le DNS doivent être publiques : une
     * réponse mixte permettrait de viser le réseau interne selon le moment où
     * la connexion est ouverte. L'appel épinglant ensuite l'adresse retenue,
     * le DNS ne peut plus changer la cible.
     *
     * @throws NotificationException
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
            throw new NotificationException(failureCode: 'dns_failed');
        }

        foreach ($addresses as $address) {
            if (!self::isPublicAddress($address)) {
                throw new NotificationException(failureCode: 'address_refused');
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
