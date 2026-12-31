<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Captcha;

/**
 * Refus contrôlé d'un fournisseur de captcha.
 *
 * Le code reste stable et générique ; le message public ne détaille jamais la
 * difficulté ni la raison exacte du refus.
 */
final class CaptchaException extends \RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message = '',
    ) {
        parent::__construct($message !== '' ? $message : $errorCode);
    }
}
