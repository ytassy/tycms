<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification\Transport;

use YTassy\Tycms\CoreExts\Core\Helper\Http\PublicUrlException;
use YTassy\Tycms\CoreExts\Core\Helper\Http\PublicUrlGuard;

/**
 * Garde de destination des canaux de notification à URL libre.
 *
 * Les canaux de notification n'acceptent que HTTPS. La vérification d'adresse
 * publique et l'épinglage DNS sont partagés avec les autres appels HTTP sortants
 * dans `PublicUrlGuard` ; cette classe conserve le contrat historique des
 * notifications, notamment `NotificationException` et ses codes stables.
 */
final class WebhookUrlGuard
{
    /** Borne d'une URL de destination : très au-dessus des cas réels. */
    public const MAX_URL_LENGTH = PublicUrlGuard::MAX_URL_LENGTH;

    /**
     * Valide la forme d'une URL HTTPS, sans résolution DNS.
     *
     * @throws NotificationException
     */
    public static function assertValid(string $url): void
    {
        try {
            PublicUrlGuard::assertValid($url, ['https']);
        } catch (PublicUrlException $exception) {
            throw new NotificationException(failureCode: $exception->failureCode);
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
        try {
            $target = PublicUrlGuard::resolve($url, ['https']);
        } catch (PublicUrlException $exception) {
            throw new NotificationException(failureCode: $exception->failureCode);
        }

        return [
            'url' => $target['url'],
            'host' => $target['host'],
            'port' => $target['port'],
            'address' => $target['address'],
        ];
    }
}
