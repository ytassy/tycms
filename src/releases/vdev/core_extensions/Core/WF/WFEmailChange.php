<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\WF;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventActorType;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventAudience;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseWF;
use YTassy\Tycms\CoreExts\Core\Helper\TraitAllHelpers;
use YTassy\Tycms\CoreExts\Core\Models\Space;
use YTassy\Tycms\Response\ExceptionResponse;

/**
 * Changement d'adresse e-mail en deux temps.
 *
 * L'ancienne adresse reste l'adresse de récupération tant que le lien envoyé à
 * la nouvelle adresse n'a pas été validé. La demande exige une réauthentification
 * récente ; l'application est atomique et efface les liens de récupération.
 */
class WFEmailChange extends BaseWF
{
    use TraitAllHelpers;
    use TraitWF;

    public const TTL = 3600;

    /** @return array{new_email:string,expires_at:string} */
    public function request(int $userId, string $newEmail, ?string $locale = null): array
    {
        $user = $this->coreMfaHelper->findUser($userId, true);
        if ($user === null || (int) $user->blocked !== 0 || (string) ($user->type ?? 'user') === 'service') {
            ExceptionResponse::throwWarning('Connectez-vous pour modifier votre adresse e-mail.');
        }

        $this->wfMfa->requireRecentReauth($userId);

        $newEmail = mb_strtolower(trim($newEmail));
        if ($newEmail === '' || strlen($newEmail) > 100
            || filter_var($newEmail, FILTER_VALIDATE_EMAIL) === false) {
            ExceptionResponse::throwWarning('Cette adresse e-mail est invalide.');
        }
        if ($newEmail === (string) $user->email) {
            ExceptionResponse::throwWarning('Cette adresse est déjà celle de votre compte.');
        }
        if ($this->coreMfaHelper->emailExists($newEmail, $userId)) {
            ExceptionResponse::throwWarning('Cette adresse e-mail est déjà utilisée.');
        }

        $space = $this->coreSpaceHelper->getSpace((int) $user->space_id);
        if ($space === null || !$this->coreMfaMailHelper->securityChannelAvailable((int) $space->id)) {
            ExceptionResponse::throwWarning('La confirmation par e-mail n’est pas configurée pour l’espace principal. Activez le canal « Sécurité des comptes ».');
        }

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', 'email-change:v1:' . $token, true);
        $this->coreMfaHelper->replaceEmailChange(
            $userId,
            (string) $user->email,
            $newEmail,
            $tokenHash,
            self::TTL,
        );

        $url = $this->coreMfaMailHelper->securityUrl((int) $space->id, '/confirm-email/' . $token);
        if ($url === '' || !$this->coreMfaMailHelper->sendEmailChangeConfirmation(
            (int) $space->id,
            $newEmail,
            $url,
            $locale,
        )) {
            $this->coreMfaHelper->deleteEmailChange($userId);
            ExceptionResponse::throwWarning('L’envoi de l’e-mail de confirmation a échoué.');
        }

        $pending = $this->coreMfaHelper->findEmailChange($userId);
        $this->logInfo('Changement d’adresse e-mail demandé.', [
            'user_id' => $userId,
            'space_id' => (int) $space->id,
        ], 'EMAIL_CHANGE_REQUESTED', 'mail');

        return [
            'new_email' => $newEmail,
            'expires_at' => (string) ($pending->expires_at ?? ''),
        ];
    }

    /** @return array{new_email:string,expires_at:string}|null */
    public function pending(int $userId): ?array
    {
        $row = $this->coreMfaHelper->findEmailChange($userId);
        if ($row === null) {
            return null;
        }

        return ['new_email' => (string) $row->new_email, 'expires_at' => (string) $row->expires_at];
    }

    public function cancel(int $userId): void
    {
        $this->coreMfaHelper->deleteEmailChange($userId);
    }

    public function isValidToken(string $token): bool
    {
        if (strlen($token) !== 64 || preg_match('/\A[0-9a-f]{64}\z/D', $token) !== 1) {
            return false;
        }

        $row = $this->coreMfaHelper->findEmailChangeByToken(hash('sha256', 'email-change:v1:' . $token, true));

        return $row !== null && (int) ($row->is_fresh ?? 0) === 1;
    }

    /** @return array{email:string} */
    public function confirm(string $token): array
    {
        if (strlen($token) !== 64 || preg_match('/\A[0-9a-f]{64}\z/D', $token) !== 1) {
            ExceptionResponse::throwWarning('Ce lien de confirmation est invalide.');
        }

        $tokenHash = hash('sha256', 'email-change:v1:' . $token, true);
        $row = $this->coreMfaHelper->findEmailChangeByToken($tokenHash, true);
        if ($row === null || (int) ($row->is_fresh ?? 0) !== 1) {
            ExceptionResponse::throwWarning('Ce lien de confirmation a expiré.');
        }

        $user = $this->coreMfaHelper->findUser((int) $row->user_id, true);
        if ($user === null || (int) $user->blocked !== 0
            || (string) $user->email !== (string) $row->old_email) {
            $this->coreMfaHelper->deleteEmailChange((int) $row->user_id);
            ExceptionResponse::throwWarning('Cette demande n’est plus valable.');
        }

        if ($this->coreMfaHelper->emailExists((string) $row->new_email, (int) $user->id)) {
            ExceptionResponse::throwWarning('Cette adresse e-mail est déjà utilisée.');
        }

        if (!$this->coreMfaHelper->applyEmailChange((int) $user->id, (string) $row->old_email, (string) $row->new_email)) {
            ExceptionResponse::throwWarning('Cette demande n’est plus valable.');
        }

        $this->coreMfaHelper->deleteEmailChange((int) $user->id);
        $this->coreEmailVerificationHelper->deleteEmailVerification((int) $user->id);

        $spaceId = (int) $user->space_id;
        $space = $this->coreSpaceHelper->getSpace($spaceId);
        if ($space !== null) {
            $this->notifyOldAddress($space, (string) $row->old_email, (string) $row->new_email);
        }

        $this->coreEventEmitter->emit(
            type: 'core.user.email.changed',
            spaceId: $spaceId,
            data: [
                'user' => ['id' => (int) $user->id, 'name' => trim((string) $user->first_name . ' ' . (string) $user->last_name)],
                // Ne pas recopier les adresses complètes dans le journal d'événements.
                'fields' => ['email'],
            ],
            audience: EventAudience::users([(int) $user->id]),
            actorId: null,
            actorType: EventActorType::ANONYMOUS,
            subjectType: 'user',
            subjectId: (int) $user->id,
        );

        $this->logInfo('Adresse e-mail modifiée après confirmation.', [
            'user_id' => (int) $user->id,
            'space_id' => $spaceId,
        ], 'EMAIL_CHANGE_CONFIRMED', 'mail');

        return ['email' => (string) $row->new_email];
    }

    private function notifyOldAddress(Space $space, string $oldEmail, string $newEmail): void
    {
        $body = sprintf(
            'L’adresse e-mail de votre compte a été modifiée de %s vers %s. '
                . 'Si vous n’êtes pas à l’origine de cette modification, contactez un administrateur.',
            $oldEmail,
            $newEmail,
        );
        if (!$this->coreMfaMailHelper->sendSecurityNotice(
            (int) $space->id,
            $oldEmail,
            'Adresse e-mail modifiée',
            $body,
            null,
        )) {
            $this->logWarning('L’avis de changement d’adresse n’a pas pu être envoyé à l’ancienne adresse.', [
                'space_id' => (int) $space->id,
            ], 'EMAIL_CHANGE_NOTICE_FAILED', 'mail');
        }
    }
}
