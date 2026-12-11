<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;

/**
 * Jetons d'activation d'une adresse e-mail.
 *
 * Le jeton clair n'est envoyé que par e-mail ; la base ne conserve que son
 * empreinte. Une nouvelle demande remplace l'ancienne.
 */
class EmailVerificationHelper extends BaseHelper
{
    public function findUser(int $userId, bool $lock = false): ?object
    {
        return $this->db->selectOneOrNull(
            'SELECT id, space_id, type, first_name, last_name, email, email_verified, blocked '
                . 'FROM users WHERE id = %' . ($lock ? ' FOR UPDATE' : ''),
            [$userId],
        );
    }

    public function replaceEmailVerification(
        int $userId,
        string $email,
        string $tokenHash,
        int $ttlSeconds,
    ): void {
        $this->db->execute('DELETE FROM user_email_verifications WHERE user_id = %', [$userId]);
        $this->db->execute(
            'INSERT INTO user_email_verifications (user_id, email, token_hash, expires_at, last_sent) '
                . 'VALUES (%, %, %, DATE_ADD(current_timestamp(), INTERVAL % SECOND), current_timestamp())',
            [$userId, $email, $tokenHash, $ttlSeconds],
        );
    }

    public function findEmailVerificationByToken(string $tokenHash, bool $lock = false): ?object
    {
        return $this->db->selectOneOrNull(
            'SELECT *, (expires_at > current_timestamp()) AS is_fresh '
                . 'FROM user_email_verifications WHERE token_hash = %' . ($lock ? ' FOR UPDATE' : ''),
            [$tokenHash],
        );
    }

    public function findEmailVerification(int $userId): ?object
    {
        return $this->db->selectOneOrNull(
            'SELECT *, (expires_at > current_timestamp()) AS is_fresh, '
                . '(last_sent > DATE_SUB(current_timestamp(), INTERVAL 60 SECOND)) AS recently_sent '
                . 'FROM user_email_verifications WHERE user_id = %',
            [$userId],
        );
    }

    public function deleteEmailVerification(int $userId): void
    {
        $this->db->execute('DELETE FROM user_email_verifications WHERE user_id = %', [$userId]);
    }

    public function purgeExpiredEmailVerifications(): int
    {
        return $this->db->execute(
            'DELETE FROM user_email_verifications WHERE expires_at < current_timestamp()',
        );
    }
}
