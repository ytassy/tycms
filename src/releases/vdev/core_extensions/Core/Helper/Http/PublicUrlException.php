<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Http;

/**
 * Refus d'une destination HTTP libre.
 *
 * Seul un code stable est conservé : ni l'URL, ni le nom d'hôte, ni la réponse
 * distante ne doivent finir dans un journal ou un message d'interface.
 */
final class PublicUrlException extends \RuntimeException
{
    public function __construct(public readonly string $failureCode = 'invalid_config')
    {
        parent::__construct('Destination HTTP refusée.');
    }
}
