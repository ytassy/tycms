<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;

/**
 * Lectures et écritures SQL de la double authentification et de la validation
 * des adresses e-mail. Les décisions métier restent dans `WFMfa`.
 */
class MfaHelper extends BaseHelper
{
    // ---------------------------------------------------------------------
    // Comptes
    // ---------------------------------------------------------------------

    public function findUser(int $userId, bool $lock = false): ?object
    {
        return $this->db->selectOneOrNull(
            'SELECT id, space_id, type, first_name, last_name, email, email_verified, auth_version, blocked, password, params '
                . 'FROM users WHERE id = %' . ($lock ? ' FOR UPDATE' : ''),
            [$userId],
        );
    }

    public function emailExists(string $email, int $exceptUserId): bool
    {
        return $this->db->selectOneOrNull(
            'SELECT id FROM users WHERE email = % AND id != % LIMIT 1',
            [$email, $exceptUserId],
        ) !== null;
    }

    public function setEmailVerified(int $userId, bool $verified): void
    {
        $this->db->execute(
            'UPDATE users SET email_verified = %, updated = current_timestamp() WHERE id = %',
            [$verified ? 1 : 0, $userId],
        );
    }

    public function applyEmailChange(int $userId, string $oldEmail, string $newEmail): bool
    {
        // L'écriture conditionnelle empêche d'appliquer une demande devenue obsolète.
        $changed = $this->db->execute(
            "UPDATE users SET email = %, email_verified = 1, reset_password_token = '', "
                . 'updated = current_timestamp() WHERE id = % AND email = %',
            [$newEmail, $userId, $oldEmail],
        );
        if ($changed < 1) {
            return false;
        }

        // L'ancien moyen e-mail ne vise plus l'adresse courante.
        $this->db->execute('DELETE FROM user_mfa_factors WHERE user_id = % AND type = %', [$userId, 'email']);

        return true;
    }

    // ---------------------------------------------------------------------
    // Moyens vérifiés
    // ---------------------------------------------------------------------

    /** @return list<object> */
    public function findFactors(int $userId): array
    {
        return $this->db->select(
            'SELECT * FROM user_mfa_factors WHERE user_id = % ORDER BY type, created, id',
            [$userId],
        );
    }

    public function findFactor(int $factorId, int $userId, bool $lock = false): ?object
    {
        return $this->db->selectOneOrNull(
            'SELECT * FROM user_mfa_factors WHERE id = % AND user_id = %' . ($lock ? ' FOR UPDATE' : ''),
            [$factorId, $userId],
        );
    }

    public function findEmailFactor(int $userId, bool $lock = false): ?object
    {
        return $this->db->selectOneOrNull(
            'SELECT * FROM user_mfa_factors WHERE user_id = % AND type = % LIMIT 1'
                . ($lock ? ' FOR UPDATE' : ''),
            [$userId, 'email'],
        );
    }

    public function findTelegramFactor(int $userId, bool $lock = false): ?object
    {
        return $this->db->selectOneOrNull(
            'SELECT * FROM user_mfa_factors WHERE user_id = % AND type = % LIMIT 1'
                . ($lock ? ' FOR UPDATE' : ''),
            [$userId, 'telegram'],
        );
    }

    public function hasAnyFactor(int $userId): bool
    {
        return $this->db->selectOneOrNull(
            'SELECT id FROM user_mfa_factors WHERE user_id = % LIMIT 1',
            [$userId],
        ) !== null;
    }

    public function insertFactor(
        int $userId,
        string $type,
        string $label,
        ?string $secretData,
        int $secretKeyVersion = 1,
    ): int {
        $this->db->execute(
            'INSERT INTO user_mfa_factors (user_id, type, label, secret_data, secret_key_version, verified_at) '
                . 'VALUES (%, %, %, %, %, current_timestamp())',
            [$userId, $type, mb_substr($label, 0, 100), $secretData, $secretKeyVersion],
        );

        return $this->db->getLastInsertId();
    }

    public function touchFactor(int $factorId, ?int $timeStep = null): void
    {
        $this->db->execute(
            'UPDATE user_mfa_factors SET last_used_at = current_timestamp(), '
                . 'last_used_step = COALESCE(%, last_used_step), updated = current_timestamp() WHERE id = %',
            [$timeStep, $factorId],
        );
    }

    /**
     * Réserve un pas TOTP en une seule écriture conditionnelle.
     *
     * Deux sessions qui ont lu le même `last_used_step` ne peuvent pas réserver
     * le même pas : la seconde mise à jour ne touche aucune ligne.
     */
    public function claimTotpStep(int $factorId, int $timeStep): bool
    {
        return $this->db->execute(
            'UPDATE user_mfa_factors SET last_used_step = %, last_used_at = current_timestamp(), '
                . 'updated = current_timestamp() WHERE id = % '
                . 'AND (last_used_step IS NULL OR last_used_step < %)',
            [$timeStep, $factorId, $timeStep],
        ) > 0;
    }

    public function deleteFactor(int $factorId, int $userId): bool
    {
        return $this->db->execute(
            'DELETE FROM user_mfa_factors WHERE id = % AND user_id = %',
            [$factorId, $userId],
        ) > 0;
    }

    public function deleteFactorsByType(int $userId, string $type): void
    {
        $this->db->execute('DELETE FROM user_mfa_factors WHERE user_id = % AND type = %', [$userId, $type]);
    }

    public function deleteAllFactors(int $userId): void
    {
        $this->db->execute('DELETE FROM user_mfa_factors WHERE user_id = %', [$userId]);
    }

    // ---------------------------------------------------------------------
    // Codes de secours
    // ---------------------------------------------------------------------

    /** @param list<string> $hashes */
    public function replaceBackupCodes(int $userId, array $hashes): void
    {
        $this->db->execute('DELETE FROM user_mfa_backup_codes WHERE user_id = %', [$userId]);
        foreach ($hashes as $hash) {
            $this->db->execute(
                'INSERT INTO user_mfa_backup_codes (user_id, code_hash) VALUES (%, %)',
                [$userId, $hash],
            );
        }
    }

    /** @return list<object> */
    public function findUnusedBackupCodes(int $userId, bool $lock = false): array
    {
        return $this->db->select(
            'SELECT id, code_hash FROM user_mfa_backup_codes '
                . 'WHERE user_id = % AND used_at IS NULL ORDER BY id' . ($lock ? ' FOR UPDATE' : ''),
            [$userId],
        );
    }

    public function markBackupCodeUsed(int $id): bool
    {
        return $this->db->execute(
            'UPDATE user_mfa_backup_codes SET used_at = current_timestamp() WHERE id = % AND used_at IS NULL',
            [$id],
        ) > 0;
    }

    public function countUnusedBackupCodes(int $userId): int
    {
        $row = $this->db->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM user_mfa_backup_codes WHERE user_id = % AND used_at IS NULL',
            [$userId],
        );

        return (int) ($row->total ?? 0);
    }

    public function deleteBackupCodes(int $userId): void
    {
        $this->db->execute('DELETE FROM user_mfa_backup_codes WHERE user_id = %', [$userId]);
    }

    // ---------------------------------------------------------------------
    // Challenges
    // ---------------------------------------------------------------------

    public function insertChallenge(
        int $userId,
        string $context,
        string $method,
        ?int $factorId,
        string $challengeHash,
        ?string $secretData,
        ?string $codeHash,
        int $ttlSeconds,
        int $secretKeyVersion = 1,
    ): int {
        $this->db->execute(
            'INSERT INTO user_mfa_challenges '
                . '(user_id, context, method, factor_id, challenge_hash, secret_data, secret_key_version, code_hash, expires_at) '
                . 'VALUES (%, %, %, %, %, %, %, %, DATE_ADD(current_timestamp(), INTERVAL % SECOND))',
            [$userId, $context, $method, $factorId, $challengeHash, $secretData, $secretKeyVersion, $codeHash, $ttlSeconds],
        );

        return $this->db->getLastInsertId();
    }

    public function findChallenge(int $challengeId, bool $lock = false): ?object
    {
        $cooldown = max(1, min(3600, (int) ($this->app->getConf()->mfa_send_cooldown_seconds ?? 20)));

        return $this->db->selectOneOrNull(
            'SELECT *, (expires_at > current_timestamp()) AS is_fresh, '
                . '(last_sent IS NOT NULL AND last_sent > DATE_SUB(current_timestamp(), INTERVAL ' . $cooldown . ' SECOND)) AS recently_sent '
                . 'FROM user_mfa_challenges WHERE id = %' . ($lock ? ' FOR UPDATE' : ''),
            [$challengeId],
        );
    }

    public function updateChallengeSecretData(int $challengeId, ?string $secretData, int $secretKeyVersion = 1): void
    {
        $this->db->execute(
            'UPDATE user_mfa_challenges SET secret_data = %, secret_key_version = % '
                . 'WHERE id = % AND consumed_at IS NULL',
            [$secretData, $secretKeyVersion, $challengeId],
        );
    }

    public function approveChallenge(int $challengeId): bool
    {
        return $this->db->execute(
            'UPDATE user_mfa_challenges SET approved_at = current_timestamp() '
                . 'WHERE id = % AND method = % AND context IN (%, %) '
                . 'AND approved_at IS NULL AND consumed_at IS NULL AND failed = 0 '
                . 'AND expires_at > current_timestamp()',
            [$challengeId, 'telegram', 'login', 'stepup'],
        ) > 0;
    }

    public function updateChallengeCode(int $challengeId, string $codeHash, int $ttlSeconds): void
    {
        $this->db->execute(
            'UPDATE user_mfa_challenges SET code_hash = %, sends = sends + 1, last_sent = current_timestamp(), '
                . 'expires_at = DATE_ADD(current_timestamp(), INTERVAL % SECOND) WHERE id = % AND consumed_at IS NULL',
            [$codeHash, $ttlSeconds, $challengeId],
        );
    }

    public function markChallengeSent(int $challengeId, int $ttlSeconds): void
    {
        $this->db->execute(
            'UPDATE user_mfa_challenges SET sends = sends + 1, last_sent = current_timestamp(), '
                . 'expires_at = DATE_ADD(current_timestamp(), INTERVAL % SECOND) WHERE id = % AND consumed_at IS NULL',
            [$ttlSeconds, $challengeId],
        );
    }

    public function incrementChallengeAttempts(int $challengeId): int
    {
        $this->db->execute(
            'UPDATE user_mfa_challenges SET attempts = attempts + 1 WHERE id = %',
            [$challengeId],
        );
        $row = $this->db->selectOneOrNull('SELECT attempts FROM user_mfa_challenges WHERE id = %', [$challengeId]);

        return (int) ($row->attempts ?? 0);
    }

    public function markChallengeFailed(int $challengeId): void
    {
        $this->db->execute(
            'UPDATE user_mfa_challenges SET failed = 1 WHERE id = %',
            [$challengeId],
        );
    }

    public function consumeChallenge(int $challengeId): bool
    {
        return $this->db->execute(
            'UPDATE user_mfa_challenges SET consumed_at = current_timestamp() WHERE id = % AND consumed_at IS NULL',
            [$challengeId],
        ) > 0;
    }

    public function deleteChallenge(int $challengeId): void
    {
        $this->db->execute('DELETE FROM user_mfa_challenges WHERE id = %', [$challengeId]);
    }

    /**
     * Ferme un challenge sans le supprimer : les compteurs d'échecs et d'envois
     * restent comptés jusqu'à la purge, même après annulation ou expiration.
     */
    public function closeChallenge(int $challengeId): void
    {
        $this->db->execute(
            'UPDATE user_mfa_challenges SET consumed_at = COALESCE(consumed_at, current_timestamp()), '
                . 'secret_data = NULL, code_hash = NULL WHERE id = %',
            [$challengeId],
        );
    }

    public function countRecentChallenges(int $userId, string $context, int $seconds): int
    {
        $row = $this->db->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM user_mfa_challenges '
                . 'WHERE user_id = % AND context = % AND created > DATE_SUB(current_timestamp(), INTERVAL % SECOND)',
            [$userId, $context, $seconds],
        );

        return (int) ($row->total ?? 0);
    }

    public function countRecentFailedChallenges(int $userId, int $seconds): int
    {
        $row = $this->db->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM user_mfa_challenges '
                . 'WHERE user_id = % AND failed = 1 AND created > DATE_SUB(current_timestamp(), INTERVAL % SECOND)',
            [$userId, $seconds],
        );

        return (int) ($row->total ?? 0);
    }

    public function sumRecentAttempts(int $userId, int $seconds): int
    {
        $row = $this->db->selectOneOrNull(
            "SELECT COUNT(*) AS total FROM user_mfa_rate_events "
                . "WHERE user_id = % AND kind = 'failure' "
                . 'AND created_at > DATE_SUB(current_timestamp(), INTERVAL % SECOND)',
            [$userId, $seconds],
        );

        return (int) ($row->total ?? 0);
    }

    public function sumRecentSends(int $userId, int $seconds, ?string $method = null, bool $lock = false): int
    {
        $where = "user_id = % AND kind = 'send' "
            . 'AND created_at > DATE_SUB(current_timestamp(), INTERVAL % SECOND)';
        $params = [$userId, $seconds];
        if ($method === 'sms' || $method === 'email') {
            $where .= ' AND method = %';
            $params[] = $method;
        }

        if ($lock) {
            // Lecture verrouillée : sous REPEATABLE READ, elle voit les événements
            // validés après le début de la transaction, contrairement à un COUNT.
            $rows = $this->db->select(
                'SELECT id FROM user_mfa_rate_events WHERE ' . $where . ' FOR UPDATE',
                $params,
            );

            return count($rows);
        }

        $row = $this->db->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM user_mfa_rate_events WHERE ' . $where,
            $params,
        );

        return (int) ($row->total ?? 0);
    }

    /** Fige une ligne de verrou par compte ; la transaction de route la relâche au commit. */
    public function lockRateLimit(int $userId): void
    {
        $this->db->execute('INSERT IGNORE INTO user_mfa_rate_locks (user_id) VALUES (%)', [$userId]);
        $this->db->selectOneOrNull('SELECT user_id FROM user_mfa_rate_locks WHERE user_id = % FOR UPDATE', [$userId]);
    }

    public function insertRateEvent(int $userId, string $kind, string $method): void
    {
        if (!in_array($kind, ['send', 'failure'], true)
            || preg_match('/\A[a-z][a-z0-9_]{1,15}\z/D', $method) !== 1) {
            throw new \InvalidArgumentException('Événement de limitation MFA invalide.');
        }
        $this->db->execute(
            'INSERT INTO user_mfa_rate_events (user_id, kind, method) VALUES (%, %, %)',
            [$userId, $kind, $method],
        );
    }

    public function purgeExpiredRateEvents(): int
    {
        return $this->db->execute(
            'DELETE FROM user_mfa_rate_events WHERE created_at < DATE_SUB(current_timestamp(), INTERVAL 2 DAY)',
        );
    }

    /** Réinitialisation administrative : effacer aussi les compteurs de compte. */
    public function deleteRateEvents(int $userId): void
    {
        $this->db->execute('DELETE FROM user_mfa_rate_events WHERE user_id = %', [$userId]);
        $this->db->execute('DELETE FROM user_mfa_rate_locks WHERE user_id = %', [$userId]);
    }

    public function purgeExpiredChallenges(): int
    {
        return $this->db->execute(
            'DELETE FROM user_mfa_challenges WHERE expires_at < DATE_SUB(current_timestamp(), INTERVAL 1 DAY) '
                . 'OR (consumed_at IS NOT NULL AND consumed_at < DATE_SUB(current_timestamp(), INTERVAL 1 DAY))',
        );
    }

    // ---------------------------------------------------------------------
    // Changement d'adresse
    // ---------------------------------------------------------------------

    public function replaceEmailChange(
        int $userId,
        string $oldEmail,
        string $newEmail,
        string $tokenHash,
        int $ttlSeconds,
    ): void {
        $this->db->execute('DELETE FROM user_email_changes WHERE user_id = %', [$userId]);
        $this->db->execute(
            'INSERT INTO user_email_changes (user_id, old_email, new_email, token_hash, expires_at) '
                . 'VALUES (%, %, %, %, DATE_ADD(current_timestamp(), INTERVAL % SECOND))',
            [$userId, $oldEmail, $newEmail, $tokenHash, $ttlSeconds],
        );
    }

    public function findEmailChangeByToken(string $tokenHash, bool $lock = false): ?object
    {
        return $this->db->selectOneOrNull(
            'SELECT *, (expires_at > current_timestamp()) AS is_fresh '
                . 'FROM user_email_changes WHERE token_hash = %' . ($lock ? ' FOR UPDATE' : ''),
            [$tokenHash],
        );
    }

    public function findEmailChange(int $userId): ?object
    {
        return $this->db->selectOneOrNull(
            'SELECT *, (expires_at > current_timestamp()) AS is_fresh FROM user_email_changes WHERE user_id = %',
            [$userId],
        );
    }

    public function deleteEmailChange(int $userId): void
    {
        $this->db->execute('DELETE FROM user_email_changes WHERE user_id = %', [$userId]);
    }

    public function purgeExpiredEmailChanges(): int
    {
        return $this->db->execute(
            'DELETE FROM user_email_changes WHERE expires_at < current_timestamp()',
        );
    }
}
