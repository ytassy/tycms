<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Captcha;

/**
 * Challenge captcha remis au navigateur.
 *
 * Il ne contient ni secret, ni adresse IP, ni donnée de session : uniquement
 * l'identifiant technique, la chaîne à hacher, la difficulté et l'expiration.
 */
final readonly class CaptchaChallenge
{
    public function __construct(
        public string $id,
        public string $challenge,
        public int $difficulty,
        public int $expiresAt,
    ) {
    }

    /** @return array{id: string, challenge: string, difficulty: int, expires_at: int} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'challenge' => $this->challenge,
            'difficulty' => $this->difficulty,
            'expires_at' => $this->expiresAt,
        ];
    }
}
