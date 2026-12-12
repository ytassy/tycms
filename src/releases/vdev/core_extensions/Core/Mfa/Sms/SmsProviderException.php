<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Mfa\Sms;

use RuntimeException;

/**
 * Échec d'un fournisseur SMS.
 *
 * `reason` est le code stable journalisé ; `httpStatus` et `providerStatus`
 * sont des diagnostics numériques bornés par le journal. Aucun numéro, code,
 * jeton ni corps de réponse distante n'est conservé sur l'exception.
 */
final class SmsProviderException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly int $httpStatus = 0,
        public readonly ?int $providerStatus = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($reason, 0, $previous);
    }
}
