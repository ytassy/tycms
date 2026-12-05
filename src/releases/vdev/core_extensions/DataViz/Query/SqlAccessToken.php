<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Query;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;

/**
 * Jeton de sécurité serveur qui autorise l’éditeur SQL libre.
 *
 * Il est distinct de la permission de Space : la permission est accordée à un
 * rôle, le jeton est une capacité du propriétaire du serveur. Le secret vit
 * dans `configuration.php` et n’est jamais stocké côté navigateur, journalisé
 * ni renvoyé.
 *
 * Une validation réussie mémorise un déverrouillage dans la session serveur
 * (cookie HttpOnly) pendant une heure. Le jeton lui-même n’y figure pas : seule
 * une empreinte de la valeur configurée permet d’invalider le déverrouillage
 * si le secret change.
 */
final class SqlAccessToken extends BaseHelper
{
    private const SESSION_KEY = 'plg_dataviz.sql_access';
    private const UNLOCK_SECONDS = 3600;

    public function isConfigured(): bool
    {
        return trim((string) ($this->app->getConf()->dataviz_sql_token ?? '')) !== '';
    }

    public function isValid(?string $provided): bool
    {
        $expected = $this->expectedToken();
        $provided = trim((string) $provided);

        if ($expected === '' || $provided === '') {
            return false;
        }

        return hash_equals($expected, $provided);
    }

    /** Vrai si la session a validé le jeton il y a moins d’une heure. */
    public function isUnlocked(): bool
    {
        if (!$this->isConfigured()) {
            return false;
        }

        $userId = $this->session->getUserId();

        if ($userId === null || $userId <= 0) {
            return false;
        }

        $data = $this->session->get(self::SESSION_KEY);

        if (!is_array($data)) {
            return false;
        }

        $unlockedAt = (int) ($data['unlocked_at'] ?? 0);
        $storedUserId = (int) ($data['user_id'] ?? 0);
        $storedHash = (string) ($data['token_hash'] ?? '');

        return $storedUserId === $userId
            && $storedHash !== ''
            && hash_equals($this->tokenHash(), $storedHash)
            && $unlockedAt > 0
            && $unlockedAt + self::UNLOCK_SECONDS > time();
    }

    /** Valide le jeton puis mémorise le déverrouillage dans la session. */
    public function unlock(?string $provided): bool
    {
        if (!$this->isValid($provided)) {
            return false;
        }

        $userId = $this->session->getUserId();

        if ($userId === null || $userId <= 0) {
            return false;
        }

        $this->session->set(self::SESSION_KEY, [
            'unlocked_at' => time(),
            'user_id' => $userId,
            'token_hash' => $this->tokenHash(),
        ]);

        return true;
    }

    private function expectedToken(): string
    {
        return trim((string) ($this->app->getConf()->dataviz_sql_token ?? ''));
    }

    private function tokenHash(): string
    {
        return hash('sha256', $this->expectedToken());
    }
}
