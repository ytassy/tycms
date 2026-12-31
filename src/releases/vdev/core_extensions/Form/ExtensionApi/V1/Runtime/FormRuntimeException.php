<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime;

/**
 * Indisponibilité contrôlée d'un formulaire public.
 *
 * Le code est stable et destiné au diagnostic administratif ; le message
 * public reste générique et ne détaille jamais la cause technique.
 */
final class FormRuntimeException extends \RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message = '',
    ) {
        parent::__construct($message !== '' ? $message : $errorCode);
    }
}
