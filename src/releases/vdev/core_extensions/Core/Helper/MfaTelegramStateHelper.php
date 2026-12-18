<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;

/**
 * État de relève des canaux externes de la MFA.
 *
 * Une ligne par fournisseur dans `mfa_provider_state`. Le state est un objet
 * JSON propre au fournisseur ; la ligne n'est pas liée à un compte. Le helper
 * n'ouvre aucune transaction : les transitions de challenge et l'offset sont
 * validés ensemble par le workflow appelant.
 */
final class MfaTelegramStateHelper extends BaseHelper
{
    /** @return array<string,mixed> */
    public function read(string $provider): array
    {
        $row = $this->db->selectOneOrNull(
            'SELECT state FROM mfa_provider_state WHERE provider = %',
            [$provider],
        );
        if ($row === null) {
            return [];
        }

        $state = json_decode((string) ($row->state ?? ''), true);
        if (!is_array($state)) {
            $this->logWarning('État de relève illisible.', [
                'provider' => $provider,
            ], 'MFA_PROVIDER_STATE_INVALID', 'mfa');

            return [];
        }

        return $state;
    }

    /** @param array<string,mixed> $state */
    public function write(string $provider, array $state): void
    {
        $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $this->db->execute(
            'INSERT INTO mfa_provider_state (provider, state) VALUES (%, %) '
            . 'ON DUPLICATE KEY UPDATE state = VALUES(state)',
            [$provider, $json],
        );
    }

    public function reset(string $provider): void
    {
        $this->db->execute('DELETE FROM mfa_provider_state WHERE provider = %', [$provider]);
    }

    public function acquireLock(string $provider): bool
    {
        $row = $this->db->selectOneOrNull(
            'SELECT GET_LOCK(%, 0) AS locked',
            [$this->lockName($provider)],
        );

        return $row !== null && (int) $row->locked === 1;
    }

    public function releaseLock(string $provider): void
    {
        try {
            $this->db->selectOneOrNull(
                'SELECT RELEASE_LOCK(%) AS released',
                [$this->lockName($provider)],
            );
        } catch (\Throwable) {
            // Le verrou tombe avec la connexion ; la libération est un confort.
        }
    }

    private function lockName(string $provider): string
    {
        $database = (string) ($this->app->getConf()->db_dbname ?? '');

        return 'tycms_mfa_' . preg_replace('/[^a-z0-9_]/', '', strtolower($provider))
            . '_' . substr(sha1($database), 0, 20);
    }
}
