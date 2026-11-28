<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification\Transport;

/**
 * Échec d'un envoi externe.
 *
 * Le code HTTP et l'errno cURL suffisent au diagnostic : ni le corps de la
 * réponse, ni l'URL du webhook, ni le secret ne sont conservés sur l'exception.
 */
final class NotificationException extends \RuntimeException
{
    public function __construct(
        public readonly int $httpStatus = 0,
        public readonly int $curlErrno = 0,
    ) {
        parent::__construct('Notification échouée.');
    }
}
