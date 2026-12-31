<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Captcha;

/**
 * Contrat public d'un fournisseur de captcha.
 *
 * Un fournisseur crée un challenge pour un usage et un contexte techniques,
 * puis vérifie et consomme la preuve en une seule opération. Les détails
 * cryptographiques et la persistance restent internes au fournisseur.
 */
interface ICaptchaProvider
{
    /**
     * Crée un challenge pour un usage et un contexte donnés.
     *
     * @param array<string, scalar|null> $context Contexte technique non sensible.
     *
     * @throws CaptchaException quand la création est refusée
     */
    public function createChallenge(string $purpose, array $context): CaptchaChallenge;

    /**
     * Vérifie la preuve, puis consomme le challenge si elle est valide.
     *
     * @param array<string, scalar|null> $context Même contexte qu'à la création.
     */
    public function verifyAndConsume(
        string $challengeId,
        string $nonce,
        string $purpose,
        array $context,
    ): CaptchaVerificationResult;
}
