<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Captcha;

/**
 * Résultat stable d'une vérification de captcha.
 *
 * Le code est destiné à l'interface et aux logs techniques ; il ne contient
 * jamais de détail sur la preuve attendue.
 */
final readonly class CaptchaVerificationResult
{
    public function __construct(
        public bool $valid,
        public string $errorCode = '',
    ) {
    }

    public static function success(): self
    {
        return new self(true);
    }

    public static function failure(string $errorCode): self
    {
        return new self(false, $errorCode);
    }
}
