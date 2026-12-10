<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Support\Ical;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Http\PublicUrlException;
use YTassy\Tycms\CoreExts\Core\Helper\Http\PublicUrlGuard;

/**
 * Téléchargement borné d'un flux iCal public.
 *
 * L'URL vient d'un scénario : elle est traitée comme une entrée non fiable.
 * `PublicUrlGuard` impose une destination publique et épingle l'adresse
 * résolue ; la requête ne suit aucune redirection et n'accepte que HTTP/HTTPS.
 * Le flux lui-même est borné et sa taille est vérifiée pendant la lecture.
 */
final class IcalFetcher extends BaseHelper
{
    /** Un flux public annuel tient très largement sous cette borne. */
    private const MAX_RESPONSE_BYTES = 5_000_000;

    private const CONNECT_TIMEOUT_SECONDS = 5;

    private const TIMEOUT_SECONDS = 10;

    private const USER_AGENT = 'Tycms-Ical/1.0';

    /** `webcal://` est l'alias historique d'un abonnement HTTPS. */
    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);

        if (str_starts_with(strtolower($url), 'webcal://')) {
            return 'https://' . substr($url, strlen('webcal://'));
        }

        return $url;
    }

    /**
     * Récupère le corps d'un flux iCal.
     *
     * @throws IcalException
     */
    public function fetch(string $url): string
    {
        $url = self::normalizeUrl($url);

        try {
            $target = PublicUrlGuard::resolve($url, ['http', 'https']);
        } catch (PublicUrlException $exception) {
            throw new IcalException($exception->failureCode, previous: $exception);
        }

        $body = '';
        $received = 0;
        $tooLarge = false;

        $options = [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => self::USER_AGENT,
            // Accepter la compression négociée : un agenda public annuel
            // dépasse vite quelques mégaoctets en clair.
            CURLOPT_ENCODING => '',
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$received, &$tooLarge): int {
                $received += strlen($chunk);

                if ($received > self::MAX_RESPONSE_BYTES) {
                    $tooLarge = true;

                    return 0;
                }

                // Avec un callback d'écriture, curl_exec() renvoie un booléen :
                // le corps doit être accumulé ici.
                $body .= $chunk;

                return strlen($chunk);
            },
        ];

        // Un nom d'hôte est épinglé sur l'adresse publique déjà vérifiée, pour
        // qu'un DNS changeant ne puisse pas viser le réseau interne entre la
        // vérification et la connexion.
        if (filter_var($target['host'], FILTER_VALIDATE_IP) === false) {
            $address = str_contains($target['address'], ':')
                ? '[' . $target['address'] . ']'
                : $target['address'];

            $options[CURLOPT_RESOLVE] = [
                $target['host'] . ':' . $target['port'] . ':' . $address,
            ];
        }

        $handle = curl_init($url);

        if ($handle === false) {
            throw new IcalException('http_error');
        }

        curl_setopt_array($handle, $options);
        $result = curl_exec($handle);
        $errno = curl_errno($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        unset($handle);

        // Le callback a interrompu la lecture : la taille est la cause réelle.
        if ($tooLarge) {
            throw new IcalException('too_large', $status);
        }

        if ($errno !== 0 || $result === false) {
            throw new IcalException('http_error', $status, $errno);
        }

        if ($status !== 200) {
            throw new IcalException('http_error', $status);
        }

        if (trim($body) === '') {
            throw new IcalException('invalid_feed', $status);
        }

        return $body;
    }
}
