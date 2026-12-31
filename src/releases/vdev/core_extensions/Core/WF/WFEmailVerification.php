<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\WF;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseWF;
use YTassy\Tycms\CoreExts\Core\Helper\TraitAllHelpers;
use YTassy\Tycms\CoreExts\Core\Models\Space;

/**
 * Validation d'une adresse e-mail par lien.
 *
 * Le lien est émis par le canal SMTP réservé à ROOT et n'ouvre aucune session :
 * il prouve seulement l'adresse. La connexion reste ensuite soumise au mot de
 * passe/SSO et au MFA.
 */
class WFEmailVerification extends BaseWF
{
    use TraitAllHelpers;
    use TraitWF;

    public const TTL = 86400;
    public const RESEND_DELAY = 60;

    public function isRequiredForSpace(Space $space): bool
    {
        $params = is_object($space->params) ? (array) $space->params : $space->params;

        return is_array($params)
            && in_array($params['email_validation_enabled'] ?? false, [true, 1, '1'], true);
    }

    public function requiresVerification(object $user, Space $space): bool
    {
        return $this->isRequiredForSpace($space) && !(bool) ($user->email_verified ?? false);
    }

    /**
     * Envoie un nouveau lien si nécessaire. Renvoie true si un message a été
     * envoyé ou si un envoi récent est encore valable.
     */
    public function sendActivation(int $userId, Space $space): bool
    {
        $user = $this->coreEmailVerificationHelper->findUser($userId);
        if ($user === null || (int) $user->blocked !== 0 || (string) ($user->type ?? 'user') === 'service'
            || !$this->requiresVerification($user, $space)) {
            return false;
        }

        $existing = $this->coreEmailVerificationHelper->findEmailVerification($userId);
        if ($existing !== null && $existing->email === $user->email
            && (int) ($existing->recently_sent ?? 0) === 1
            && (int) ($existing->is_fresh ?? 0) === 1) {
            // Ne pas inonder la boîte : le lien précédent reste valable.
            return true;
        }

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', 'email-verify:v1:' . $token, true);
        $this->coreEmailVerificationHelper->replaceEmailVerification(
            $userId,
            (string) $user->email,
            $tokenHash,
            self::TTL,
        );

        $url = $this->coreMfaMailHelper->securityUrl((int) $space->id, '/verify-email/' . $token);
        if ($url === '') {
            $this->coreEmailVerificationHelper->deleteEmailVerification($userId);
            $this->logWarning('Le canal de sécurité des comptes n’est pas configuré.', [
                'space_id' => (int) $space->id,
            ], 'EMAIL_VERIFICATION_CHANNEL_MISSING', 'mail');

            return false;
        }

        $sent = $this->coreMfaMailHelper->sendEmailVerification(
            (int) $space->id,
            (string) $user->email,
            $url,
            null,
        );
        if (!$sent) {
            $this->coreEmailVerificationHelper->deleteEmailVerification($userId);
            $this->logWarning('L’envoi du lien de validation d’adresse a échoué.', [
                'space_id' => (int) $space->id,
                'user_id' => $userId,
            ], 'EMAIL_VERIFICATION_MAIL_FAILED', 'mail');

            return false;
        }

        $this->logInfo('Lien de validation d’adresse envoyé.', [
            'user_id' => $userId,
            'space_id' => (int) $space->id,
        ], 'EMAIL_VERIFICATION_SENT', 'mail');

        return true;
    }

    public function isValidToken(string $token): bool
    {
        $row = $this->verificationFromToken($token);

        return $row !== null;
    }

    public function confirm(string $token): bool
    {
        $row = $this->verificationFromToken($token);
        if ($row === null) {
            return false;
        }

        $user = $this->coreEmailVerificationHelper->findUser((int) $row->user_id, true);
        if ($user === null || (int) $user->blocked !== 0
            || (string) $user->email !== (string) $row->email) {
            $this->coreEmailVerificationHelper->deleteEmailVerification((int) $row->user_id);

            return false;
        }

        $this->coreEmailVerificationHelper->deleteEmailVerification((int) $row->user_id);
        $this->db->execute(
            'UPDATE users SET email_verified = 1, updated = current_timestamp() WHERE id = %',
            [(int) $user->id],
        );
        $this->logInfo('Adresse e-mail validée.', [
            'user_id' => (int) $user->id,
            'space_id' => (int) $user->space_id,
        ], 'EMAIL_VERIFIED', 'mail');

        return true;
    }

    public function clearForUser(int $userId): void
    {
        $this->coreEmailVerificationHelper->deleteEmailVerification($userId);
    }

    /** @return object|null */
    private function verificationFromToken(string $token): ?object
    {
        if (strlen($token) !== 64 || preg_match('/\A[0-9a-f]{64}\z/D', $token) !== 1) {
            return null;
        }

        $hash = hash('sha256', 'email-verify:v1:' . $token, true);
        $row = $this->coreEmailVerificationHelper->findEmailVerificationByToken($hash, true);
        if ($row === null || (int) ($row->is_fresh ?? 0) !== 1) {
            return null;
        }

        return $row;
    }
}
