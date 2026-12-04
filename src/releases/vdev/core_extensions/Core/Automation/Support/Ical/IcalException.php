<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Support\Ical;

/**
 * Échec de lecture d'un flux iCal.
 *
 * Le code stable suffit au scénario et au journal : ni l'URL, ni le contenu du
 * flux, ni la réponse distante ne sont conservés sur l'exception.
 */
final class IcalException extends \RuntimeException
{
    public function __construct(
        public readonly string $failureCode,
        public readonly int $httpStatus = 0,
        public readonly int $curlErrno = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct('Calendrier iCal indisponible.', 0, $previous);
    }
}
