<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\WF;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseWF;
use YTassy\Tycms\CoreExts\Core\Event\EventActorType;
use YTassy\Tycms\CoreExts\Core\Event\EventAudience;
use YTassy\Tycms\CoreExts\Core\Helper\AccountReturnPath;
use YTassy\Tycms\CoreExts\Core\Helper\TraitAllHelpers;
use YTassy\Tycms\CoreExts\Core\Mfa\BackupCodes;
use YTassy\Tycms\CoreExts\Core\Mfa\PhoneNumber;
use YTassy\Tycms\CoreExts\Core\Mfa\Totp;
use YTassy\Tycms\CoreExts\Core\Models\Space;
use YTassy\Tycms\Logging\LogEventException;
use YTassy\Tycms\Response\ExceptionResponse;

/**
 * Double authentification d'un compte.
 *
 * Le workflow porte la politique, la session intermédiaire, les challenges,
 * l'enrôlement et la réauthentification. Les secrets sont déchiffrés seulement
 * le temps d'une vérification et ne sont jamais sérialisés.
 */
class WFMfa extends BaseWF
{
    use TraitAllHelpers;
    use TraitWF;
    use TraitMfaTelegram;

    public const SESSION_PENDING = 'mfa_pending';
    public const SESSION_ENROLLMENT = 'mfa_enrollment';
    public const SESSION_STEPUP = 'mfa_stepup';
    public const SESSION_REAUTH = 'mfa_reauth';

    public const PENDING_TTL = 900;
    public const OTP_TTL = 600;
    public const TELEGRAM_TTL = 300;
    public const CHALLENGE_MAX_ATTEMPTS = 20;
    public const FAILURE_WINDOW = 900;
    public const MAX_FAILURES = 30;
    public const SEND_WINDOW = 900;
    public const MAX_SENDS = 3;
    public const DAILY_MAX_SENDS = 10;
    public const SEND_COOLDOWN = 20;
    public const REAUTH_TTL = 600;
    public const ENROLLMENT_TTL = 600;
    public const METHODS = ['totp', 'sms', 'email', 'telegram'];

    // ---------------------------------------------------------------------
    // Connexion primaire
    // ---------------------------------------------------------------------

    /**
     * Appelé après un mot de passe ou un SSO valide.
     *
     * @return array{mfa:bool,url:string,email_verification?:bool}
     */
    public function completePrimaryLogin(
        int $userId,
        string $method,
        Space $loginSpace,
        ?string $destination = null,
        ?string $reauthReturnPath = null,
    ): array {
        if ($reauthReturnPath !== null) {
            $destination = $reauthReturnPath;
        }
        $recentAuth = $reauthReturnPath !== null;
        $user = $this->coreMfaHelper->findUser($userId);
        if ($user === null || (int) $user->blocked !== 0 || (string) ($user->type ?? 'user') === 'service') {
            ExceptionResponse::throwWarning('Ce compte ne peut pas se connecter.');
        }

        $principalSpace = $this->coreSpaceHelper->getSpace((int) $user->space_id);
        if ($principalSpace === null) {
            throw new LogEventException('MFA_PRINCIPAL_SPACE_MISSING', 'Espace principal introuvable.', 'mfa', [], 'ERROR');
        }

        // Une adresse non vérifiée bloque l'ouverture de session avant le MFA.
        if ($this->wfEmailVerification->isRequiredForSpace($principalSpace) && !(bool) $user->email_verified) {
            $sent = $this->wfEmailVerification->sendActivation($userId, $principalSpace);
            $this->pendingMessageQueue->warning($sent
                ? 'Validez votre adresse e-mail : un lien d’activation vous a été envoyé.'
                : 'Validez votre adresse e-mail. L’envoi du lien a échoué ; réessayez plus tard.');
            $this->logger->setContext(['user_id' => $userId, 'email_verification' => true]);

            return ['mfa' => false, 'email_verification' => true, 'url' => $this->loginUrl($loginSpace)];
        }

        if ($this->isLocked($userId)) {
            $this->logWarning('Double authentification temporairement bloquée.', [
                'user_id' => $userId,
            ], 'MFA_LOCKED', 'mfa');
            ExceptionResponse::throwWarning(
                'Trop de tentatives de double authentification. Réessayez dans quelques minutes.',
                new LogEventException('MFA_LOCKED', 'Trop de tentatives de double authentification.', 'mfa', [
                    'user_id' => $userId,
                ]),
            );
        }

        $policy = $this->policyFor($user, $principalSpace);
        $requiredForLogin = $policy['required'] && !($method === 'sso' && $policy['sso_exempt']);
        $factors = $this->usableFactors($user, $principalSpace, $policy['methods']);

        if ($factors !== []) {
            $this->beginPending($user, $loginSpace, $principalSpace, $method, 'verify', $destination, $recentAuth);

            return ['mfa' => true, 'url' => '/mfa'];
        }

        if ($requiredForLogin) {
            if ($this->usableMethods($principalSpace, $policy['methods']) === []) {
                ExceptionResponse::throwWarning(
                    'Aucun moyen de double authentification n’est disponible. Contactez un administrateur.',
                    new LogEventException('MFA_NO_METHOD_AVAILABLE', 'Aucun moyen MFA disponible.', 'mfa', [
                        'space_id' => (int) $principalSpace->id,
                    ], 'ERROR'),
                );
            }

            $this->beginPending($user, $loginSpace, $principalSpace, $method, 'enroll', $destination, $recentAuth);

            return ['mfa' => true, 'url' => '/mfa'];
        }

        return $this->completeLogin($userId, $loginSpace, $destination, $recentAuth);
    }

    public function hasPendingLogin(): bool
    {
        $pending = $this->session->get(self::SESSION_PENDING);
        if (!is_array($pending)) {
            return false;
        }

        if (($pending['expires'] ?? 0) < time()) {
            $this->clearPending();

            return false;
        }

        $user = is_int($pending['user_id'] ?? null) ? $this->coreMfaHelper->findUser($pending['user_id']) : null;
        if ($user === null || !$this->pendingAccountMatches($pending, $user)) {
            $this->clearPending();

            return false;
        }

        return true;
    }

    /** @return array<string,mixed> */
    public function pendingState(): array
    {
        $pending = $this->pending();
        // Le verrou sérialise la vérification avec un changement de mot de passe
        // ou un blocage concurrent ; la session en attente doit porter la même
        // version d'autorisation que le compte courant.
        $user = $this->coreMfaHelper->findUser((int) $pending['user_id'], true);
        $space = $this->coreSpaceHelper->getSpace((int) $pending['principal_space_id']);
        if ($user === null || $space === null || !$this->pendingAccountMatches($pending, $user)) {
            $this->clearPending();
            ExceptionResponse::throwWarning('Votre vérification a expiré. Reconnectez-vous.');
        }

        $policy = $this->policyFor($user, $space);
        $factors = $this->usableFactors($user, $space, $policy['methods']);
        if ($pending['mode'] === 'verify' && $factors === []) {
            $this->clearPending();
            ExceptionResponse::throwWarning('Votre moyen de vérification a été supprimé. Reconnectez-vous.');
        }

        $methods = [];
        foreach ($factors as $factor) {
            $methods[] = [
                'type' => (string) $factor->type,
                'factor_id' => (int) $factor->id,
                'label' => $this->factorLabel($factor),
                'destination' => $this->factorDestination($factor, $user),
            ];
        }

        $enrollMethods = $pending['mode'] === 'enroll'
            ? $this->usableMethods($space, $policy['methods'])
            : [];

        return [
            'mode' => (string) $pending['mode'],
            'email' => $this->maskEmail((string) $user->email),
            'methods' => $methods,
            'enroll_methods' => $enrollMethods,
            'default_method' => $methods[0]['type'] ?? ($enrollMethods[0] ?? 'totp'),
            'default_factor_id' => $methods[0]['factor_id'] ?? null,
            'backup_codes_remaining' => $this->coreMfaHelper->countUnusedBackupCodes((int) $user->id),
            'required' => $policy['required'],
            'sso_exempt' => $policy['sso_exempt'],
            'reauth' => (bool) ($pending['reauth'] ?? false),
            'expires_at' => (int) $pending['expires'],
            'login_url' => $this->loginUrl($this->coreSpaceHelper->getSpace((int) $pending['login_space_id']) ?? $space),
        ];
    }

    public function cancelPending(): void
    {
        $this->clearPending();
        $this->clearEnrollment();
        $this->clearStepup();
    }

    /**
     * @return array{url:string,mfa:bool,backup_codes?:list<string>}
     */
    public function verifyLogin(string $method, ?int $factorId, string $code): array
    {
        $pending = $this->pending();
        if (($pending['mode'] ?? '') !== 'verify') {
            ExceptionResponse::throwWarning('La vérification n’est pas disponible.');
        }

        $user = $this->coreMfaHelper->findUser((int) $pending['user_id']);
        $space = $this->coreSpaceHelper->getSpace((int) $pending['principal_space_id']);
        if ($user === null || $space === null || !$this->pendingAccountMatches($pending, $user)) {
            $this->clearPending();
            ExceptionResponse::throwWarning('Votre vérification a expiré. Reconnectez-vous.');
        }

        if ($this->isLocked((int) $user->id)) {
            $this->clearPending();
            $this->logWarning('Double authentification temporairement bloquée.', [
                'user_id' => (int) $user->id,
            ], 'MFA_LOCKED', 'mfa');
            ExceptionResponse::throwWarning('Trop de tentatives. Réessayez dans quelques minutes.');
        }

        $policy = $this->policyFor($user, $space);
        $method = strtolower($method);
        if (!in_array($method, [...self::METHODS, 'backup'], true)) {
            ExceptionResponse::throwWarning('Moyen de vérification invalide.');
        }
        if ($method === 'telegram') {
            ExceptionResponse::throwWarning('Utilisez la demande Telegram pour ce moyen.');
        }

        $factor = null;
        if ($method !== 'backup') {
            $factor = $this->ownedUsableFactor($user, $space, $policy, $factorId, $method);
        }

        $challenge = $this->pendingChallenge($pending, $method, $factorId);
        if (in_array($method, ['sms', 'email'], true) && $challenge === null) {
            ExceptionResponse::throwWarning('Demandez un nouveau code.');
        }
        if ($challenge === null) {
            $pending = $this->createPendingChallenge(
                $pending,
                $method,
                $factorId,
                $method === 'backup' ? self::PENDING_TTL : self::PENDING_TTL,
            );
            $challenge = $this->coreMfaHelper->findChallenge((int) $pending['challenge_id']);
        }
        $this->assertChallengeUsable($challenge, (int) $user->id);

        $totpStep = null;
        $success = match ($method) {
            'totp' => ($totpStep = $this->verifyTotp($factor, $code)) !== null
                && $this->coreMfaHelper->claimTotpStep((int) $factor->id, $totpStep),
            'backup' => $this->verifyBackupCode($user, $code),
            default => $this->verifyOtp($user, $challenge, $code),
        };
        if (!$success) {
            $this->registerFailure($challenge, $user, $method);
            ExceptionResponse::throwWarning('Code invalide ou expiré.');
        }

        // Le challenge est consommé une seule fois, sous la transaction de la route.
        if (!$this->coreMfaHelper->consumeChallenge((int) $challenge->id)) {
            ExceptionResponse::throwWarning('Ce code a déjà été utilisé.');
        }

        if ($method === 'backup') {
            $this->markBackupCode((int) $success);
        } elseif ($method !== 'totp') {
            $this->touchFactor($factor);
            if ($method === 'email') {
                $this->coreMfaHelper->setEmailVerified((int) $user->id, true);
            }
        }

        $this->logger->setContext(['auth_method' => $pending['method'], 'mfa_method' => $method, 'user_id' => (int) $user->id]);
        $this->logInfo('Double authentification réussie.', [
            'user_id' => (int) $user->id, 'method' => $method,
        ], 'MFA_CHALLENGE_SUCCEEDED', 'mfa');

        return $this->completeLogin(
            (int) $user->id,
            $this->coreSpaceHelper->getSpace((int) $pending['login_space_id']) ?? $space,
            (string) $pending['return_path'],
            (bool) ($pending['reauth'] ?? false),
        );
    }

    /** @return array{sent:bool,method:string,destination:string,expires_in:int} */
    public function sendLoginCode(string $method, int $factorId): array
    {
        $pending = $this->pending();
        if (($pending['mode'] ?? '') !== 'verify') {
            ExceptionResponse::throwWarning('La vérification n’est pas disponible.');
        }

        $user = $this->coreMfaHelper->findUser((int) $pending['user_id']);
        $space = $this->coreSpaceHelper->getSpace((int) $pending['principal_space_id']);
        if ($user === null || $space === null) {
            $this->clearPending();
            ExceptionResponse::throwWarning('Votre vérification a expiré. Reconnectez-vous.');
        }

        $policy = $this->policyFor($user, $space);
        $method = strtolower($method);
        if (!in_array($method, ['sms', 'email'], true)) {
            ExceptionResponse::throwWarning('Ce moyen ne demande pas de code envoyé.');
        }

        $factor = $this->ownedUsableFactor($user, $space, $policy, $factorId, $method);
        // Sérialiser aussi la lecture du délai de renvoi avec la réservation.
        $this->coreMfaHelper->lockRateLimit((int) $user->id);

        $challenge = $this->pendingChallenge($pending, $method, $factorId);
        if ($challenge !== null && !$this->challengeUsable($challenge, (int) $user->id)) {
            $this->coreMfaHelper->closeChallenge((int) $challenge->id);
            $pending = $this->forgetPendingChallenge($pending);
            $challenge = null;
        }
        if ($challenge !== null && $this->sentTooSoon($challenge)) {
            ExceptionResponse::throwWarning('Patientez avant de demander un nouveau code.');
        }

        // Réserver seulement après le délai : un clic trop rapide ne consomme pas d'envoi.
        $this->reserveSend((int) $user->id, $method);

        $code = $this->newOtp();
        $codeHash = $this->hashOtp((int) $user->id, $code);
        if ($challenge === null) {
            $pending = $this->createPendingChallenge($pending, $method, $factorId, self::OTP_TTL, $codeHash);
            $challenge = $this->coreMfaHelper->findChallenge((int) $pending['challenge_id']);
            $this->coreMfaHelper->markChallengeSent((int) $challenge->id, self::OTP_TTL);
        } else {
            $this->coreMfaHelper->updateChallengeCode((int) $challenge->id, $codeHash, self::OTP_TTL);
        }

        if (!$this->deliverOtp($method, $user, $space, $factor, $code)) {
            $this->coreMfaHelper->closeChallenge((int) $challenge->id);
            $this->forgetPendingChallenge($pending);
            ExceptionResponse::throwWarning('L’envoi du code a échoué. Réessayez avec un autre moyen.');
        }

        $this->logger->setContext(['user_id' => (int) $user->id, 'method' => $method]);

        return [
            'sent' => true,
            'method' => $method,
            'destination' => $this->factorDestination($factor, $user) ?? '',
            'expires_in' => self::OTP_TTL,
        ];
    }

    // ---------------------------------------------------------------------
    // Enrôlement
    // ---------------------------------------------------------------------

    /** @return array<string,mixed> */
    public function enrollStart(string $method, ?string $phone, string $label, bool $pending): array
    {
        $context = $this->enrollmentContext($pending);
        $user = $context['user'];
        $space = $context['space'];
        if (!$pending) {
            $this->requireRecentReauth((int) $user->id);
        }
        $method = strtolower($method);
        $policy = $this->policyFor($user, $space);
        if (!in_array($method, $policy['methods'], true) || !$this->isMethodUsable($space, $method)) {
            ExceptionResponse::throwWarning('Ce moyen n’est pas autorisé pour votre compte.');
        }

        $this->clearEnrollment();
        $label = $this->normalizeLabel($label, $method, $phone);
        $secretData = null;
        $codeHash = null;
        $enrollmentTtl = $this->enrollmentTtlSeconds();
        $response = ['method' => $method, 'label' => $label, 'expires_in' => $enrollmentTtl];

        if ($method === 'totp') {
            $secret = Totp::generateSecret();
            $secretData = $this->coreCryptHelper->encrypt($secret, 'mfa-enroll:v1');
            $challenge = $this->createEnrollmentChallenge($user, $method, $secretData, null);
            $response['secret'] = $secret;
            $response['uri'] = Totp::provisioningUri($secret, (string) $user->email, 'TyCMS');
        } elseif ($method === 'sms') {
            $phone = PhoneNumber::normalize((string) $phone);
            if ($phone === null) {
                ExceptionResponse::throwWarning('Indiquez le numéro au format international, par exemple +33612345678.');
            }
            $this->reserveSend((int) $user->id, 'sms');
            $code = $this->newOtp();
            $secretData = $this->coreCryptHelper->encrypt($phone, 'mfa-enroll:v1');
            $codeHash = $this->hashOtp((int) $user->id, $code);
            $challenge = $this->createEnrollmentChallenge($user, $method, $secretData, $codeHash);
            $this->coreMfaHelper->markChallengeSent((int) $challenge->id, $enrollmentTtl);
            if (!$this->deliverOtp('sms', $user, $space, (object) ['secret_data' => $secretData], $code, 'mfa-enroll:v1')) {
                $this->coreMfaHelper->closeChallenge((int) $challenge->id);
                $this->clearEnrollment();
                ExceptionResponse::throwWarning('L’envoi du SMS a échoué.');
            }
            $response['destination'] = PhoneNumber::mask($phone);
        } elseif ($method === 'telegram') {
            if ($this->coreMfaHelper->findTelegramFactor((int) $user->id) !== null) {
                ExceptionResponse::throwWarning('Un chat Telegram est déjà associé à ce compte. Retirez-le d’abord.');
            }

            $prepared = $this->coreMfaTelegramService->prepareEnrollmentChallenge(
                $this->coreMfaTelegramSettingsHelper->botId(),
                (int) ($user->auth_version ?? 0),
            );
            $challenge = $this->createEnrollmentChallenge($user, 'telegram', $prepared['secret'], null);
            $start = $this->coreMfaTelegramService->buildStartLink((int) $challenge->id, $prepared['token']);
            if ($start === null) {
                $this->clearEnrollment();
                ExceptionResponse::throwWarning('Le lien d’association Telegram n’a pas pu être préparé.');
            }

            $response['link'] = $start['link'];
            $response['command'] = $start['command'];
            $response['bot_username'] = $start['bot_username'];
        } elseif ($method === 'email') {
            if (!$this->coreMfaMailHelper->emailMfaAvailable((int) $space->id)) {
                ExceptionResponse::throwWarning('Le code par e-mail n’est pas configuré pour cet espace.');
            }
            $this->reserveSend((int) $user->id, 'email');
            $code = $this->newOtp();
            $codeHash = $this->hashOtp((int) $user->id, $code);
            $challenge = $this->createEnrollmentChallenge($user, $method, null, $codeHash);
            $this->coreMfaHelper->markChallengeSent((int) $challenge->id, $enrollmentTtl);
            if (!$this->deliverOtp('email', $user, $space, (object) [], $code)) {
                $this->coreMfaHelper->closeChallenge((int) $challenge->id);
                $this->clearEnrollment();
                ExceptionResponse::throwWarning('L’envoi du code par e-mail a échoué.');
            }
            $response['destination'] = $this->maskEmail((string) $user->email);
        } else {
            ExceptionResponse::throwWarning('Ce moyen de double authentification est invalide.');
        }

        return $response;
    }

    /** @return array<string,mixed> */
    public function enrollConfirm(string $method, string $code, string $label, bool $pending): array
    {
        $enrollment = $this->enrollment();
        if ($enrollment === null || $enrollment['method'] !== strtolower($method)) {
            ExceptionResponse::throwWarning('La configuration a expiré. Recommencez.');
        }

        $context = $this->enrollmentContext((bool) $enrollment['pending']);
        $user = $context['user'];
        $space = $context['space'];
        if (!(bool) $enrollment['pending']) {
            $this->requireRecentReauth((int) $user->id);
        }
        if ((int) $user->id !== (int) $enrollment['user_id']) {
            $this->clearEnrollment();
            ExceptionResponse::throwWarning('La configuration a expiré. Recommencez.');
        }

        $challenge = $this->coreMfaHelper->findChallenge((int) $enrollment['challenge_id']);
        $this->assertChallengeUsable($challenge, (int) $user->id);
        if (!$this->challengeTokenMatches($challenge, (string) $enrollment['challenge_token'])) {
            $this->clearEnrollment();
            ExceptionResponse::throwWarning('La configuration a expiré. Recommencez.');
        }

        $method = strtolower($method);
        $policy = $this->policyFor($user, $space);
        if (!in_array($method, $policy['methods'], true) || !$this->isMethodUsable($space, $method)) {
            ExceptionResponse::throwWarning('Ce moyen n’est pas autorisé pour votre compte.');
        }

        $label = $this->normalizeLabel($label !== '' ? $label : (string) $enrollment['label'], $method, null);

        if ($method === 'telegram') {
            $factorId = $this->confirmTelegramEnrollment($user, $challenge, $label);
        } else {
            $success = match ($method) {
                'totp' => $this->verifyEnrollmentTotp($challenge, $code),
                'sms' => $this->verifyOtp($user, $challenge, $code),
                'email' => $this->verifyOtp($user, $challenge, $code),
                default => false,
            };
            if (!$success) {
                $this->registerFailure($challenge, $user, $method);
                ExceptionResponse::throwWarning('Code invalide ou expiré.');
            }

            if ($method === 'totp') {
                $secret = $this->coreCryptHelper->decrypt((string) $challenge->secret_data, 'mfa-enroll:v1');
                $factorId = $this->coreMfaHelper->insertFactor(
                    (int) $user->id,
                    'totp',
                    $label,
                    $this->coreCryptHelper->encrypt($secret, 'mfa-totp:v1'),
                );
            } elseif ($method === 'sms') {
                $phone = $this->coreCryptHelper->decrypt((string) $challenge->secret_data, 'mfa-enroll:v1');
                $factorId = $this->coreMfaHelper->insertFactor(
                    (int) $user->id,
                    'sms',
                    $label,
                    $this->coreCryptHelper->encrypt($phone, 'mfa-sms:v1'),
                );
            } elseif ($method === 'email') {
                $this->coreMfaHelper->deleteFactorsByType((int) $user->id, 'email');
                $factorId = $this->coreMfaHelper->insertFactor((int) $user->id, 'email', $label, null);
                $this->coreMfaHelper->setEmailVerified((int) $user->id, true);
                $this->coreEmailVerificationHelper->deleteEmailVerification((int) $user->id);
            } else {
                ExceptionResponse::throwWarning('Ce moyen de double authentification est invalide.');
            }
        }

        if (!$this->coreMfaHelper->consumeChallenge((int) $challenge->id)) {
            $this->coreMfaHelper->deleteFactor((int) $factorId, (int) $user->id);
            ExceptionResponse::throwWarning('Cette configuration a déjà été utilisée. Recommencez.');
        }
        $this->coreMfaHelper->closeChallenge((int) $challenge->id);
        $this->logger->setContext(['user_id' => (int) $user->id, 'method' => $method, 'factor_id' => $factorId]);
        $this->logInfo('Moyen de double authentification activé.', [
            'user_id' => (int) $user->id, 'method' => $method,
        ], 'MFA_FACTOR_ENABLED', 'mfa');

        $this->coreEventEmitter->emit(
            type: 'core.user.mfa.enabled',
            spaceId: (int) $user->space_id,
            data: [
                'user' => [
                    'id' => (int) $user->id,
                    'name' => trim((string) $user->first_name . ' ' . (string) $user->last_name),
                ],
                'method' => $method,
            ],
            audience: EventAudience::users([(int) $user->id]),
            actorId: (int) $user->id,
            actorType: EventActorType::USER,
            subjectType: 'user',
            subjectId: (int) $user->id,
        );

        $this->clearEnrollment();

        if ((bool) $enrollment['pending']) {
            $backupCodes = [];
            if ($this->coreMfaHelper->countUnusedBackupCodes((int) $user->id) === 0) {
                $backupCodes = $this->regenerateBackupCodes((int) $user->id, false)['codes'];
            }
            $pendingState = $this->session->get(self::SESSION_PENDING);
            $loginSpace = is_array($pendingState)
                ? $this->coreSpaceHelper->getSpace((int) $pendingState['login_space_id'])
                : null;
            $result = $this->completeLogin(
                (int) $user->id,
                $loginSpace ?? $space,
                is_array($pendingState) ? (string) $pendingState['return_path'] : null,
                is_array($pendingState) && (bool) ($pendingState['reauth'] ?? false),
            );

            return ['url' => $result['url'], 'backup_codes' => $backupCodes];
        }

        return $this->accountState((int) $user->id);
    }

    // ---------------------------------------------------------------------
    // Gestion du compte
    // ---------------------------------------------------------------------

    /** @return array<string,mixed> */
    public function accountState(int $userId): array
    {
        $user = $this->coreMfaHelper->findUser($userId);
        if ($user === null || (int) $user->blocked !== 0) {
            ExceptionResponse::throwWarning('Connectez-vous pour gérer votre double authentification.');
        }

        $space = $this->coreSpaceHelper->getSpace((int) $user->space_id);
        if ($space === null) {
            throw new LogEventException('MFA_PRINCIPAL_SPACE_MISSING', 'Espace principal introuvable.', 'mfa', [], 'ERROR');
        }

        $policy = $this->policyFor($user, $space);
        $factors = $this->coreMfaHelper->findFactors((int) $user->id);
        $usable = $this->usableFactors($user, $space, $policy['methods']);
        $usableIds = array_fill_keys(array_map(static fn (object $factor): int => (int) $factor->id, $usable), true);

        $presentedFactors = [];
        foreach ($factors as $factor) {
            $isUsable = isset($usableIds[(int) $factor->id]);
            $presentedFactors[] = [
                'id' => (int) $factor->id,
                'type' => (string) $factor->type,
                'label' => $this->factorLabel($factor),
                'destination' => $this->factorDestination($factor, $user),
                'usable' => $isUsable,
                'removable' => !$policy['required'] || !$isUsable || count($usable) > 1,
                'last_used_at' => $factor->last_used_at,
                'created' => $factor->created,
            ];
        }

        $emailChange = $this->coreMfaHelper->findEmailChange((int) $user->id);

        return [
            'required' => $policy['required'],
            'sso_exempt' => $policy['sso_exempt'],
            'methods' => $policy['methods'],
            'available_methods' => $this->usableMethods($space, $policy['methods']),
            'email_verified' => (bool) $user->email_verified,
            'email' => $this->maskEmail((string) $user->email),
            'factors' => $presentedFactors,
            'backup_codes_remaining' => $this->coreMfaHelper->countUnusedBackupCodes((int) $user->id),
            'email_change_pending' => $emailChange === null ? null : [
                'new_email' => (string) $emailChange->new_email,
                'expires_at' => $emailChange->expires_at,
            ],
            'reauth' => $this->reauthStatus((int) $user->id),
        ];
    }

    public function removeFactor(int $userId, int $factorId): array
    {
        $user = $this->coreMfaHelper->findUser($userId);
        $factor = $this->coreMfaHelper->findFactor($factorId, $userId);
        if ($user === null || $factor === null) {
            ExceptionResponse::throwWarning('Ce moyen est introuvable.');
        }
        $this->requireRecentReauth($userId);

        $space = $this->coreSpaceHelper->getSpace((int) $user->space_id);
        if ($space === null) {
            ExceptionResponse::throwWarning('Espace principal introuvable.');
        }

        $policy = $this->policyFor($user, $space);
        $usable = $this->usableFactors($user, $space, $policy['methods']);
        $factorIsUsable = in_array((int) $factor->id, array_map(
            static fn (object $item): int => (int) $item->id,
            $usable,
        ), true);
        if ($policy['required'] && $factorIsUsable && count($usable) <= 1) {
            ExceptionResponse::throwWarning('Vous devez conserver au moins un moyen de double authentification.');
        }

        $this->coreMfaHelper->deleteFactor((int) $factor->id, $userId);
        if (!$this->coreMfaHelper->hasAnyFactor($userId)) {
            $this->coreMfaHelper->deleteBackupCodes($userId);
        }

        $this->logInfo('Moyen de double authentification supprimé.', [
            'user_id' => $userId, 'method' => (string) $factor->type,
        ], 'MFA_FACTOR_DISABLED', 'mfa');

        $this->coreEventEmitter->emit(
            type: 'core.user.mfa.disabled',
            spaceId: (int) $user->space_id,
            data: [
                'user' => [
                    'id' => $userId,
                    'name' => trim((string) $user->first_name . ' ' . (string) $user->last_name),
                ],
                'method' => (string) $factor->type,
            ],
            audience: EventAudience::users([$userId]),
            actorId: $userId,
            actorType: EventActorType::USER,
            subjectType: 'user',
            subjectId: $userId,
        );

        return $this->accountState($userId);
    }

    /** @return array{codes:list<string>,remaining:int} */
    public function regenerateBackupCodes(int $userId): array
    {
        if (!$this->coreMfaHelper->hasAnyFactor($userId)) {
            ExceptionResponse::throwWarning('Activez d’abord un moyen de double authentification.');
        }
        $codes = BackupCodes::generate();
        $hashes = array_map(
            fn (string $code): string => BackupCodes::hash($code, $userId, $this->pepper()),
            $codes,
        );
        $this->coreMfaHelper->replaceBackupCodes($userId, $hashes);
        $this->logInfo('Codes de secours régénérés.', ['user_id' => $userId], 'MFA_BACKUP_CODES_REGENERATED', 'mfa');

        return ['codes' => $codes, 'remaining' => count($codes)];
    }

    public function resetForUser(int $userId): void
    {
        $this->coreMfaHelper->deleteAllFactors($userId);
        $this->coreMfaHelper->deleteBackupCodes($userId);
        $this->db->execute('DELETE FROM user_mfa_challenges WHERE user_id = %', [$userId]);
        $this->coreMfaHelper->deleteRateEvents($userId);
        $this->coreMfaHelper->deleteEmailChange($userId);
        $this->coreUserHelper->bumpAuthVersion($userId);
        $this->sessionManager->deleteUserSessions($userId);
        $this->logInfo('Double authentification réinitialisée par un administrateur.', [
            'user_id' => $userId,
        ], 'MFA_RESET', 'mfa');
    }

    // ---------------------------------------------------------------------
    // Reconnexion de réauthentification
    // ---------------------------------------------------------------------

    /** Jeton signé et éphémère qui ramène l'utilisateur sur la page initiatrice. */
    public function createReauthIntent(int $userId, string $returnPath): string
    {
        $returnPath = AccountReturnPath::validate($returnPath);

        return $this->coreCryptHelper->encrypt(json_encode([
            'purpose' => 'reauth-login',
            'user_id' => $userId,
            'return_path' => $returnPath,
            'expires' => time() + 300,
        ], JSON_THROW_ON_ERROR), 'reauth-login:v1');
    }

    /** Valide le jeton de reconnexion et renvoie la destination locale, ou null. */
    public function consumeReauthIntent(?string $token, int $userId): ?string
    {
        if (!is_string($token) || $token === '' || strlen($token) > 4096) {
            return null;
        }
        try {
            $data = json_decode($this->coreCryptHelper->decrypt($token, 'reauth-login:v1'), true, 16, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
        if (!is_array($data) || ($data['purpose'] ?? null) !== 'reauth-login'
            || ($data['user_id'] ?? null) !== $userId || (int) ($data['expires'] ?? 0) < time()) {
            return null;
        }
        try {
            return AccountReturnPath::validate((string) ($data['return_path'] ?? ''));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    // ---------------------------------------------------------------------
    // Réauthentification
    // ---------------------------------------------------------------------

    /** @return array{recent:bool,methods:list<string>,factors:list<array>,sso_providers:list<array>} */
    public function reauthStatus(int $userId): array
    {
        $user = $this->coreMfaHelper->findUser($userId);
        if ($user === null) {
            return ['recent' => false, 'methods' => [], 'factors' => [], 'sso_providers' => []];
        }

        $space = $this->coreSpaceHelper->getSpace((int) $user->space_id);
        $policy = $space === null
            ? ['methods' => self::METHODS, 'required' => false, 'sso_exempt' => false]
            : $this->policyFor($user, $space);
        $factors = $space === null ? [] : $this->usableFactors($user, $space, $policy['methods']);

        $methods = [];
        $presentedFactors = [];
        if ($factors !== []) {
            $methods[] = 'mfa';
            foreach ($factors as $factor) {
                $presentedFactors[] = [
                    'id' => (int) $factor->id,
                    'type' => (string) $factor->type,
                    'label' => $this->factorLabel($factor),
                    'destination' => $this->factorDestination($factor, $user),
                ];
            }
        } elseif ($this->hasLocalPassword($user)) {
            $methods[] = 'password';
        }

        $providers = [];
        foreach ($this->coreMyAccountHelper->getLinks($userId) as $link) {
            $providers[] = ['id' => (int) $link->provider_id, 'name' => (string) $link->name];
        }
        if ($providers !== []) {
            $methods[] = 'sso';
        }

        $backupRemaining = $this->coreMfaHelper->countUnusedBackupCodes($userId);
        if ($backupRemaining > 0) {
            $methods[] = 'backup';
        }

        return [
            'recent' => $this->hasRecentReauth($userId),
            'methods' => $methods,
            'factors' => $presentedFactors,
            'sso_providers' => $providers,
            'backup_codes_remaining' => $backupRemaining,
        ];
    }

    /** @return array<string,mixed> */
    public function reauth(int $userId, string $method, ?string $password, ?int $factorId, ?string $code): array
    {
        if ($this->hasRecentReauth($userId)) {
            return $this->accountState($userId);
        }

        $user = $this->coreMfaHelper->findUser($userId);
        if ($user === null || (int) $user->blocked !== 0) {
            ExceptionResponse::throwWarning('Connectez-vous pour confirmer votre identité.');
        }
        if ($this->isLocked($userId)) {
            ExceptionResponse::throwWarning('Trop de tentatives. Réessayez dans quelques minutes.');
        }

        $space = $this->coreSpaceHelper->getSpace((int) $user->space_id);
        $policy = $space === null
            ? ['methods' => self::METHODS, 'required' => false, 'sso_exempt' => false]
            : $this->policyFor($user, $space);
        $factors = $space === null ? [] : $this->usableFactors($user, $space, $policy['methods']);
        $method = strtolower($method);

        if ($method === 'password') {
            if ($factors !== []) {
                ExceptionResponse::throwWarning('Utilisez un code de double authentification.');
            }
            if (!$this->hasLocalPassword($user) || $password === null
                || !password_verify($password, (string) $user->password)) {
                ExceptionResponse::throwWarning('Le mot de passe actuel est incorrect.');
            }
            $this->markReauth($userId);

            return $this->accountState($userId);
        }

        if ($method === 'backup') {
            if ($this->coreMfaHelper->countUnusedBackupCodes($userId) === 0) {
                ExceptionResponse::throwWarning('Aucun code de secours disponible.');
            }
            $challenge = $this->ensureStepupChallenge($user, 'backup', null);
            $this->assertChallengeUsable($challenge, $userId);
            $usedCodeId = $this->verifyBackupCode($user, (string) $code);
            if ($usedCodeId === false) {
                $this->registerFailure($challenge, $user, 'backup');
                ExceptionResponse::throwWarning('Code de secours invalide.');
            }
            $this->markBackupCode($usedCodeId);
            $this->coreMfaHelper->consumeChallenge((int) $challenge->id);
            $this->clearStepup();
            $this->markReauth($userId);

            return $this->accountState($userId);
        }

        if ($method !== 'mfa') {
            ExceptionResponse::throwWarning('Moyen de confirmation invalide.');
        }

        $factor = $this->ownedUsableFactor($user, $space, $policy, $factorId, null);
        $type = (string) $factor->type;
        if ($type === 'telegram') {
            ExceptionResponse::throwWarning('Utilisez la confirmation Telegram pour ce moyen.');
        }
        if ($type === 'totp') {
            $challenge = $this->ensureStepupChallenge($user, 'totp', (int) $factor->id);
            $this->assertChallengeUsable($challenge, $userId);
            $step = $this->verifyTotp($factor, (string) $code);
            if ($step === null || !$this->coreMfaHelper->claimTotpStep((int) $factor->id, $step)) {
                $this->registerFailure($challenge, $user, 'totp');
                ExceptionResponse::throwWarning('Code invalide ou expiré.');
            }
            $this->coreMfaHelper->consumeChallenge((int) $challenge->id);
            $this->clearStepup();
            $this->markReauth($userId);

            return $this->accountState($userId);
        }

        if (in_array($type, ['sms', 'email'], true)) {
            $stepup = $this->stepupChallenge();
            if ($stepup === null || (int) $stepup['factor_id'] !== (int) $factor->id) {
                ExceptionResponse::throwWarning('Demandez un nouveau code.');
            }
            $challenge = $this->coreMfaHelper->findChallenge((int) $stepup['challenge_id']);
            $this->assertChallengeUsable($challenge, $userId);
            if (!$this->verifyOtp($user, $challenge, (string) $code)) {
                $this->registerFailure($challenge, $user, $type);
                ExceptionResponse::throwWarning('Code invalide ou expiré.');
            }
            $this->coreMfaHelper->consumeChallenge((int) $challenge->id);
            $this->touchFactor($factor);
            $this->clearStepup();
            $this->markReauth($userId);

            return $this->accountState($userId);
        }

        ExceptionResponse::throwWarning('Code invalide ou expiré.');
    }

    /** @return array{sent:bool,destination:string,expires_in:int} */
    public function reauthSend(int $userId, int $factorId): array
    {
        $user = $this->coreMfaHelper->findUser($userId);
        if ($user === null || (int) $user->blocked !== 0) {
            ExceptionResponse::throwWarning('Connectez-vous pour confirmer votre identité.');
        }
        if ($this->isLocked($userId)) {
            ExceptionResponse::throwWarning('Trop de tentatives. Réessayez dans quelques minutes.');
        }

        $space = $this->coreSpaceHelper->getSpace((int) $user->space_id);
        if ($space === null) {
            ExceptionResponse::throwWarning('Espace principal introuvable.');
        }

        $policy = $this->policyFor($user, $space);
        $factor = $this->ownedUsableFactor($user, $space, $policy, $factorId, null);
        if (!in_array((string) $factor->type, ['sms', 'email'], true)) {
            ExceptionResponse::throwWarning('Ce moyen ne demande pas de code envoyé.');
        }

        $this->reserveSend($userId, (string) $factor->type);
        $this->clearStepup();
        $code = $this->newOtp();
        $challenge = $this->createStepupChallenge($user, (string) $factor->type, (int) $factor->id, $this->hashOtp($userId, $code));
        $this->coreMfaHelper->markChallengeSent((int) $challenge->id, self::OTP_TTL);
        if (!$this->deliverOtp((string) $factor->type, $user, $space, $factor, $code)) {
            $this->coreMfaHelper->closeChallenge((int) $challenge->id);
            $this->clearStepup();
            ExceptionResponse::throwWarning('L’envoi du code a échoué.');
        }

        return [
            'sent' => true,
            'destination' => $this->factorDestination($factor, $user) ?? '',
            'expires_in' => self::OTP_TTL,
        ];
    }

    public function hasRecentReauth(int $userId): bool
    {
        $reauth = $this->session->get(self::SESSION_REAUTH);
        return is_array($reauth) && ($reauth['user_id'] ?? null) === $userId
            && ($reauth['expires'] ?? 0) >= time();
    }

    public function markReauth(int $userId): void
    {
        $this->session->set(self::SESSION_REAUTH, [
            'user_id' => $userId,
            'expires' => time() + $this->reauthTtlSeconds(),
        ]);
    }

    public function requireRecentReauth(int $userId): void
    {
        if (!$this->hasRecentReauth($userId)) {
            ExceptionResponse::throwWarning('Confirmez votre identité avant cette modification.');
        }
    }

    // ---------------------------------------------------------------------
    // Session et challenges
    // ---------------------------------------------------------------------

    /** @return array<string,mixed> */
    private function pending(): array
    {
        $pending = $this->session->get(self::SESSION_PENDING);
        if (!is_array($pending) || !is_int($pending['user_id'] ?? null) || ($pending['expires'] ?? 0) < time()) {
            $this->clearPending();
            ExceptionResponse::throwWarning('Votre vérification a expiré. Reconnectez-vous.');
        }

        $user = $this->coreMfaHelper->findUser((int) $pending['user_id']);
        if ($user === null || !$this->pendingAccountMatches($pending, $user)) {
            $this->clearPending();
            $this->clearEnrollment();
            ExceptionResponse::throwWarning('Votre vérification a expiré. Reconnectez-vous.');
        }

        return $pending;
    }

    /**
     * Le compte de la session intermédiaire doit être toujours actif et à la
     * même version d'autorisation que lors de l'ouverture du parcours.
     */
    private function pendingAccountMatches(array $pending, object $user): bool
    {
        return (int) ($user->blocked ?? 0) === 0
            && (string) ($user->type ?? 'user') !== 'service'
            && array_key_exists('auth_version', $pending)
            && (int) ($user->auth_version ?? 0) === (int) $pending['auth_version'];
    }

    private function beginPending(
        object $user,
        Space $loginSpace,
        Space $principalSpace,
        string $method,
        string $mode,
        ?string $destination,
        bool $recentAuth = false,
    ): void {
        $destination ??= $this->coreSpaceSwitchHelper->destination($loginSpace, 'user');
        $this->clearPending();
        $this->clearEnrollment();
        $this->clearStepup();

        // La session est renouvelée avant de ne conserver qu'un état intermédiaire.
        $this->session->rotateId();
        $this->session->setSpaceId((int) $loginSpace->id);
        $this->session->setUser(null);
        $this->session->set(self::SESSION_PENDING, [
            'user_id' => (int) $user->id,
            'auth_version' => (int) ($user->auth_version ?? 0),
            'login_space_id' => (int) $loginSpace->id,
            'principal_space_id' => (int) $principalSpace->id,
            'method' => $method,
            'mode' => $mode,
            'return_path' => $destination,
            'reauth' => $recentAuth,
            'created' => time(),
            'expires' => time() + self::PENDING_TTL,
            'challenge_id' => null,
            'challenge_token' => null,
            'challenge_method' => null,
            'challenge_factor_id' => null,
        ]);
    }

    /** @return array{mfa:bool,url:string} */
    private function completeLogin(int $userId, Space $loginSpace, ?string $destination, bool $recentAuth = false): array
    {
        // Dernier rempart : un compte bloqué ne doit jamais obtenir de session,
        // même si une opération concurrente a passé ses contrôles plus tôt.
        $user = $this->coreMfaHelper->findUser($userId, true);
        if ($user === null || (int) $user->blocked !== 0 || (string) ($user->type ?? 'user') === 'service') {
            $this->clearPending();
            $this->clearEnrollment();
            $this->clearStepup();
            ExceptionResponse::throwWarning('Ce compte ne peut pas se connecter.');
        }

        if ($this->isLocked($userId)) {
            $this->clearPending();
            $this->clearEnrollment();
            $this->clearStepup();
            $this->logWarning('Double authentification temporairement bloquée.', [
                'user_id' => $userId,
            ], 'MFA_LOCKED', 'mfa');
            ExceptionResponse::throwWarning('Trop de tentatives. Réessayez dans quelques minutes.');
        }

        $destination ??= $this->coreSpaceSwitchHelper->destination($loginSpace, 'user');
        $this->clearPending();
        $this->clearEnrollment();
        $this->clearStepup();
        $this->session->remove(self::SESSION_REAUTH);
        $this->session->rotateId();
        $this->session->setSpaceId((int) $loginSpace->id);
        $this->session->setUser($userId);
        if ($recentAuth) {
            $this->markReauth($userId);
        }
        $this->logger->setContext(['auth_method' => 'mfa', 'user_id' => $userId]);

        return ['mfa' => false, 'url' => $destination];
    }

    private function clearPending(): void
    {
        $pending = $this->session->get(self::SESSION_PENDING);
        if (is_array($pending) && is_int($pending['challenge_id'] ?? null)) {
            // Conserver la ligne et ses compteurs jusqu'à la purge.
            $this->coreMfaHelper->closeChallenge($pending['challenge_id']);
        }
        $this->session->remove(self::SESSION_PENDING);
    }

    /** @return array<string,mixed> */
    private function pendingChallenge(array $pending, string $method, ?int $factorId): ?object
    {
        $challengeId = $pending['challenge_id'] ?? null;
        $token = $pending['challenge_token'] ?? null;
        if (!is_int($challengeId) || !is_string($token)
            || ($pending['challenge_method'] ?? null) !== $method
            || (int) ($pending['challenge_factor_id'] ?? 0) !== (int) $factorId) {
            return null;
        }

        $challenge = $this->coreMfaHelper->findChallenge($challengeId);
        if ($challenge === null || !$this->challengeTokenMatches($challenge, $token)) {
            return null;
        }

        return $challenge;
    }

    /** @return array<string,mixed> */
    private function createPendingChallenge(
        array $pending,
        string $method,
        ?int $factorId,
        int $ttl,
        ?string $codeHash = null,
        ?string $secretData = null,
    ): array {
        $token = $this->newToken();
        $challengeId = $this->coreMfaHelper->insertChallenge(
            (int) $pending['user_id'],
            'login',
            $method,
            $factorId,
            $this->hashToken($token),
            $secretData,
            $codeHash,
            $ttl,
        );
        $pending['challenge_id'] = $challengeId;
        $pending['challenge_token'] = $token;
        $pending['challenge_method'] = $method;
        $pending['challenge_factor_id'] = $factorId;
        $this->session->set(self::SESSION_PENDING, $pending);

        return $pending;
    }

    /** @return array<string,mixed> */
    private function forgetPendingChallenge(array $pending): array
    {
        $pending['challenge_id'] = null;
        $pending['challenge_token'] = null;
        $pending['challenge_method'] = null;
        $pending['challenge_factor_id'] = null;
        $this->session->set(self::SESSION_PENDING, $pending);

        return $pending;
    }

    /** @return array<string,mixed> */
    private function enrollmentContext(bool $pending): array
    {
        $pendingState = null;
        if ($pending) {
            $pendingState = $this->pending();
            // L'enrôlement n'est ouvert que si le serveur a créé la session
            // intermédiaire en mode enroll ; verify ne peut pas ajouter un moyen.
            if (($pendingState['mode'] ?? '') !== 'enroll') {
                ExceptionResponse::throwWarning('L’enrôlement n’est pas disponible dans cette session.');
            }
            $user = $this->coreMfaHelper->findUser((int) $pendingState['user_id'], true);
            $space = $this->coreSpaceHelper->getSpace((int) $pendingState['principal_space_id']);
        } else {
            $userId = $this->session->getUserId();
            $user = $userId === null ? null : $this->coreMfaHelper->findUser($userId);
            $space = $user === null ? null : $this->coreSpaceHelper->getSpace((int) $user->space_id);
        }

        if ($user === null || $space === null || (int) $user->blocked !== 0
            || (string) ($user->type ?? 'user') === 'service'
            || ($pendingState !== null && !$this->pendingAccountMatches($pendingState, $user))) {
            ExceptionResponse::throwWarning('Connectez-vous pour configurer la double authentification.');
        }

        if ($this->isLocked((int) $user->id)) {
            $this->logWarning('Double authentification temporairement bloquée.', [
                'user_id' => (int) $user->id,
            ], 'MFA_LOCKED', 'mfa');
            ExceptionResponse::throwWarning('Trop de tentatives. Réessayez dans quelques minutes.');
        }

        return ['user' => $user, 'space' => $space];
    }

    private function createEnrollmentChallenge(object $user, string $method, ?string $secretData, ?string $codeHash): object
    {
        $token = $this->newToken();
        $challengeId = $this->coreMfaHelper->insertChallenge(
            (int) $user->id,
            'enroll',
            $method,
            null,
            $this->hashToken($token),
            $secretData,
            $codeHash,
            $this->enrollmentTtlSeconds(),
        );
        $this->session->set(self::SESSION_ENROLLMENT, [
            'user_id' => (int) $user->id,
            'challenge_id' => $challengeId,
            'challenge_token' => $token,
            'method' => $method,
            'label' => '',
            'pending' => $this->session->get(self::SESSION_PENDING) !== null,
            'expires' => time() + $this->enrollmentTtlSeconds(),
        ]);

        return $this->coreMfaHelper->findChallenge($challengeId);
    }

    /** @return array<string,mixed>|null */
    private function enrollment(): ?array
    {
        $enrollment = $this->session->get(self::SESSION_ENROLLMENT);
        if (!is_array($enrollment) || ($enrollment['expires'] ?? 0) < time()) {
            $this->clearEnrollment();

            return null;
        }

        return $enrollment;
    }

    private function clearEnrollment(): void
    {
        // Le challenge reste jusqu'à la purge : il porte le compteur d'échecs
        // et d'envois. Le secret en attente est effacé à la fermeture.
        $enrollment = $this->session->get(self::SESSION_ENROLLMENT);
        if (is_array($enrollment) && is_int($enrollment['challenge_id'] ?? null)) {
            $this->coreMfaHelper->closeChallenge($enrollment['challenge_id']);
        }
        $this->session->remove(self::SESSION_ENROLLMENT);
    }

    private function createStepupChallenge(
        object $user,
        string $method,
        ?int $factorId,
        string $codeHash,
        ?string $secretData = null,
        ?int $ttl = null,
    ): object
    {
        $ttl ??= self::OTP_TTL;
        $token = $this->newToken();
        $challengeId = $this->coreMfaHelper->insertChallenge(
            (int) $user->id,
            'stepup',
            $method,
            $factorId,
            $this->hashToken($token),
            $secretData,
            $codeHash,
            $ttl,
        );
        $this->session->set(self::SESSION_STEPUP, [
            'user_id' => (int) $user->id,
            'challenge_id' => $challengeId,
            'challenge_token' => $token,
            'method' => $method,
            'factor_id' => $factorId,
            'expires' => time() + $ttl,
        ]);

        return $this->coreMfaHelper->findChallenge($challengeId);
    }

    private function ensureStepupChallenge(object $user, string $method, ?int $factorId): object
    {
        $stepup = $this->stepupChallenge();
        if ($stepup !== null && ($stepup['method'] ?? null) === $method
            && (int) ($stepup['factor_id'] ?? 0) === (int) $factorId) {
            $challenge = $this->coreMfaHelper->findChallenge((int) $stepup['challenge_id']);
            if ($challenge !== null && $this->challengeUsable($challenge, (int) $user->id)) {
                return $challenge;
            }
        }

        $this->clearStepup();

        return $this->createStepupChallenge($user, $method, $factorId, '');
    }

    /** @return array<string,mixed>|null */
    private function stepupChallenge(): ?array
    {
        $stepup = $this->session->get(self::SESSION_STEPUP);
        if (!is_array($stepup) || ($stepup['expires'] ?? 0) < time()) {
            $this->clearStepup();

            return null;
        }

        $challenge = $this->coreMfaHelper->findChallenge((int) $stepup['challenge_id']);
        if ($challenge === null || !$this->challengeTokenMatches($challenge, (string) $stepup['challenge_token'])) {
            $this->clearStepup();

            return null;
        }

        return $stepup;
    }

    private function clearStepup(): void
    {
        $stepup = $this->session->get(self::SESSION_STEPUP);
        if (is_array($stepup) && is_int($stepup['challenge_id'] ?? null)) {
            $this->coreMfaHelper->closeChallenge($stepup['challenge_id']);
        }
        $this->session->remove(self::SESSION_STEPUP);
    }

    private function challengeTokenMatches(object $challenge, string $token): bool
    {
        return is_string($challenge->challenge_hash ?? null)
            && hash_equals($challenge->challenge_hash, $this->hashToken($token));
    }

    private function assertChallengeUsable(?object $challenge, int $userId): void
    {
        if ($challenge === null || (int) ($challenge->user_id ?? 0) !== $userId
            || ($challenge->consumed_at ?? null) !== null
            || (int) ($challenge->is_fresh ?? 0) !== 1
            || (int) ($challenge->attempts ?? 0) >= $this->challengeMaxAttempts()) {
            ExceptionResponse::throwWarning('Code invalide ou expiré.');
        }
    }

    private function challengeUsable(object $challenge, int $userId): bool
    {
        return (int) ($challenge->user_id ?? 0) === $userId
            && ($challenge->consumed_at ?? null) === null
            && (int) ($challenge->is_fresh ?? 0) === 1
            && (int) ($challenge->attempts ?? 0) < $this->challengeMaxAttempts();
    }

    private function sentTooSoon(object $challenge): bool
    {
        return (int) ($challenge->recently_sent ?? 0) === 1;
    }

    private function mfaConfig(string $name, int $default, int $min, int $max): int
    {
        $value = $this->app->getConf()->{$name} ?? $default;

        return max($min, min($max, (int) $value));
    }

    private function challengeMaxAttempts(): int
    {
        return $this->mfaConfig('mfa_challenge_max_attempts', self::CHALLENGE_MAX_ATTEMPTS, 1, 100);
    }

    private function accountMaxFailures(): int
    {
        return $this->mfaConfig('mfa_account_max_failures', self::MAX_FAILURES, 1, 1000);
    }

    private function failureWindowSeconds(): int
    {
        return $this->mfaConfig('mfa_failure_window_seconds', self::FAILURE_WINDOW, 60, 86400);
    }

    private function reauthTtlSeconds(): int
    {
        return $this->mfaConfig('mfa_reauth_ttl_seconds', self::REAUTH_TTL, 60, 3600);
    }

    private function enrollmentTtlSeconds(): int
    {
        return $this->mfaConfig('mfa_enrollment_ttl_seconds', self::ENROLLMENT_TTL, 60, 3600);
    }

    private function reserveSend(int $userId, string $method): void
    {
        $this->coreMfaHelper->lockRateLimit($userId);
        $window = $this->mfaConfig('mfa_send_window_seconds', self::SEND_WINDOW, 60, 86400);
        $channelMax = match ($method) {
            'sms' => $this->mfaConfig('mfa_sms_send_window_max', 5, 1, 1000),
            'telegram' => $this->mfaConfig('mfa_telegram_send_window_max', 5, 1, 1000),
            default => $this->mfaConfig('mfa_email_send_window_max', 20, 1, 1000),
        };
        $dailyMax = $this->mfaConfig('mfa_daily_send_max', 50, 1, 10000);

        if ($this->coreMfaHelper->sumRecentSends($userId, $window, $method, true) >= $channelMax
            || $this->coreMfaHelper->sumRecentSends($userId, 86400, null, true) >= $dailyMax) {
            $this->logWarning('Plafond d’envoi de codes MFA atteint.', [
                'user_id' => $userId,
            ], 'MFA_SEND_LIMIT', 'mfa');
            ExceptionResponse::throwWarning(
                'Trop de demandes de code. Réessayez plus tard.',
                new LogEventException('MFA_SEND_LIMIT', 'Trop de demandes de code.', 'mfa', [
                    'user_id' => $userId,
                ]),
            );
        }

        // Réservation comptée immédiatement, sous le verrou du compte.
        $this->coreMfaHelper->insertRateEvent($userId, 'send', $method);
    }

    private function registerFailure(object $challenge, object $user, string $method): void
    {
        $attempts = $this->coreMfaHelper->incrementChallengeAttempts((int) $challenge->id);
        if ($attempts >= $this->challengeMaxAttempts()) {
            $this->coreMfaHelper->markChallengeFailed((int) $challenge->id);
            // Conserver la ligne : elle porte les tentatives qui bloquent le MFA.
            $this->clearPending();
            $this->clearStepup();
        }

        $this->coreMfaHelper->insertRateEvent((int) $user->id, 'failure', $method);
        if ($this->coreMfaHelper->sumRecentAttempts((int) $user->id, $this->failureWindowSeconds()) >= $this->accountMaxFailures()) {
            $this->clearPending();
            $this->clearStepup();
        }

        $this->logWarning('Échec de vérification MFA.', [
            'user_id' => (int) $user->id,
            'method' => $method,
            'attempts' => $attempts,
        ], 'MFA_CHALLENGE_FAILED', 'mfa');
    }

    private function isLocked(int $userId): bool
    {
        return $this->coreMfaHelper->sumRecentAttempts($userId, $this->failureWindowSeconds()) >= $this->accountMaxFailures();
    }

    // ---------------------------------------------------------------------
    // Vérification des moyens
    // ---------------------------------------------------------------------

    private function ownedUsableFactor(
        object $user,
        Space $space,
        array $policy,
        ?int $factorId,
        ?string $expectedType,
    ): object {
        if ($factorId === null) {
            ExceptionResponse::throwWarning('Choisissez un moyen de vérification.');
        }

        $factor = $this->coreMfaHelper->findFactor($factorId, (int) $user->id);
        if ($factor === null || !in_array((string) $factor->type, $policy['methods'], true)
            || !$this->isMethodUsable($space, (string) $factor->type)
            || !$this->factorUsable($factor)
            || ($expectedType !== null && (string) $factor->type !== $expectedType)) {
            ExceptionResponse::throwWarning('Ce moyen de vérification est indisponible.');
        }

        return $factor;
    }

    private function verifyTotp(object $factor, string $code): ?int
    {
        $secret = $this->factorSecret($factor, 'mfa-totp:v1');

        return Totp::verify($secret, $code);
    }

    private function verifyEnrollmentTotp(object $challenge, string $code): bool
    {
        $secret = $this->coreCryptHelper->decrypt((string) $challenge->secret_data, 'mfa-enroll:v1');

        return Totp::verify($secret, $code) !== null;
    }

    private function verifyOtp(object $user, object $challenge, string $code): bool
    {
        if (!is_string($challenge->code_hash ?? null) || $challenge->code_hash === '') {
            return false;
        }

        return hash_equals((string) $challenge->code_hash, $this->hashOtp((int) $user->id, $code));
    }

    /** @return int|false Identifiant du code de secours consommé, ou false. */
    private function verifyBackupCode(object $user, string $code): int|false
    {
        $normalized = BackupCodes::normalize($code);
        if ($normalized === '') {
            return false;
        }

        $provided = BackupCodes::hash($normalized, (int) $user->id, $this->pepper());
        foreach ($this->coreMfaHelper->findUnusedBackupCodes((int) $user->id, true) as $row) {
            if (BackupCodes::equals((string) $row->code_hash, $provided)) {
                return (int) $row->id;
            }
        }

        return false;
    }

    private function markBackupCode(int $codeId): void
    {
        $this->coreMfaHelper->markBackupCodeUsed($codeId);
    }

    private function touchFactor(object $factor, ?int $step = null): void
    {
        $this->coreMfaHelper->touchFactor((int) $factor->id, $step);
    }

    // ---------------------------------------------------------------------
    // Envoi et secrets
    // ---------------------------------------------------------------------

    protected function deliverOtp(string $method, object $user, Space $space, object $factor, string $code, string $secretPurpose = 'mfa-sms:v1'): bool
    {
        if ($method === 'sms') {
            $phone = $this->factorSecret($factor, $secretPurpose);

            return $this->coreSmsSender->send(
                (int) $space->id,
                $phone,
                'Votre code de connexion TyCMS : ' . $code . '. Valable 10 minutes.',
            );
        }

        return $this->coreMfaMailHelper->sendMfaCode(
            (int) $space->id,
            (string) $user->email,
            $code,
            10,
            null,
        );
    }

    private function factorSecret(object $factor, string $purpose): string
    {
        $encrypted = (string) ($factor->secret_data ?? '');
        if ($encrypted === '') {
            throw new LogEventException('MFA_FACTOR_SECRET_MISSING', 'Secret du moyen MFA absent.', 'mfa', [], 'ERROR');
        }

        try {
            return $this->coreCryptHelper->decrypt($encrypted, $purpose);
        } catch (\Throwable $error) {
            throw new LogEventException('MFA_FACTOR_SECRET_INVALID', 'Secret du moyen MFA illisible.', 'mfa', [
                'factor_id' => (int) ($factor->id ?? 0),
            ], 'ERROR', $error);
        }
    }

    private function factorDestination(object $factor, object $user): ?string
    {
        if ((string) $factor->type === 'sms') {
            try {
                return PhoneNumber::mask($this->factorSecret($factor, 'mfa-sms:v1'));
            } catch (\Throwable) {
                return 'Numéro indisponible';
            }
        }
        if ((string) $factor->type === 'email') {
            return $this->maskEmail((string) $user->email);
        }
        if ((string) $factor->type === 'telegram') {
            $identity = $this->coreMfaTelegramService->factorIdentity($factor);
            if ($identity === null) {
                return 'Telegram indisponible';
            }

            $username = trim((string) ($identity['username'] ?? ''));
            if ($username !== '') {
                return '@' . $username;
            }

            $name = trim((string) ($identity['name'] ?? ''));

            return $name !== '' ? $name : 'Telegram';
        }

        return null;
    }

    private function factorLabel(object $factor): string
    {
        $label = trim((string) ($factor->label ?? ''));
        if ($label !== '') {
            return $label;
        }

        return match ((string) $factor->type) {
            'totp' => 'Application d’authentification',
            'sms' => 'SMS',
            'telegram' => 'Telegram',
            default => 'E-mail',
        };
    }

    private function normalizeLabel(string $label, string $method, ?string $phone): string
    {
        $label = trim($label);
        if ($label === '') {
            $label = match ($method) {
                'totp' => 'Application d’authentification',
                'sms' => $phone === null ? 'SMS' : 'SMS ' . PhoneNumber::mask($phone),
                'telegram' => 'Telegram',
                default => 'E-mail',
            };
        }

        return mb_substr($label, 0, 100);
    }

    private function newOtp(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function hashOtp(int $userId, string $code): string
    {
        return hash_hmac('sha256', $userId . ':' . $code, $this->pepper(), true);
    }

    private function newToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    private function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private function pepper(): string
    {
        $secret = (string) $this->app->getConf()->secret;
        if ($secret === '') {
            throw new LogEventException('MFA_SECRET_MISSING', 'Le secret de l’installation est absent.', 'mfa', [], 'ERROR');
        }

        return $secret;
    }

    // ---------------------------------------------------------------------
    // Politique et disponibilité
    // ---------------------------------------------------------------------

    /** @return array{required:bool,sso_exempt:bool,methods:list<string>,email_validation:bool} */
    private function policyFor(object $user, Space $space): array
    {
        $params = $this->spaceParams($space);

        return [
            'required' => $this->boolParam($params['mfa_required'] ?? false),
            'sso_exempt' => $this->boolParam($params['mfa_sso_exempt'] ?? false),
            'methods' => $this->normalizeMethods($params['mfa_methods'] ?? ['totp']),
            'email_validation' => $this->boolParam($params['email_validation_enabled'] ?? false),
        ];
    }

    /** @return list<object> */
    private function usableFactors(object $user, Space $space, array $methods): array
    {
        $factors = [];
        foreach ($this->coreMfaHelper->findFactors((int) $user->id) as $factor) {
            if (!in_array((string) $factor->type, $methods, true)
                || !$this->isMethodUsable($space, (string) $factor->type)
                || !$this->factorUsable($factor)) {
                continue;
            }
            $factors[] = $factor;
        }

        $order = ['totp' => 0, 'sms' => 1, 'email' => 2, 'telegram' => 3];
        usort($factors, static function (object $left, object $right) use ($order): int {
            return [$order[(string) $left->type] ?? 9, (int) $left->id]
                <=> [$order[(string) $right->type] ?? 9, (int) $right->id];
        });

        return $factors;
    }

    /** Un facteur Telegram n'est utilisable qu'avec le bot qui l'a associé. */
    private function factorUsable(object $factor): bool
    {
        if ((string) $factor->type !== 'telegram') {
            return true;
        }

        $identity = $this->coreMfaTelegramService->factorIdentity($factor);
        $botId = (int) ($identity['bot_id'] ?? 0);

        return $identity !== null && $botId > 0
            && $botId === $this->coreMfaTelegramSettingsHelper->botId();
    }

    /** @return list<string> */
    private function usableMethods(Space $space, array $methods): array
    {
        return array_values(array_filter($methods, fn (string $method): bool => $this->isMethodUsable($space, $method)));
    }

    private function isMethodUsable(Space $space, string $method): bool
    {
        return match ($method) {
            'totp' => true,
            'sms' => $this->coreSmsSender->available((int) $space->id),
            'email' => $this->coreMfaMailHelper->emailMfaAvailable((int) $space->id),
            'telegram' => $this->coreMfaTelegramSettingsHelper->available(),
            default => false,
        };
    }

    /** @return list<string> */
    private function normalizeMethods(mixed $methods): array
    {
        if (is_string($methods)) {
            $decoded = json_decode($methods, true);
            $methods = is_array($decoded) ? $decoded : [$methods];
        }
        if (!is_array($methods)) {
            $methods = ['totp'];
        }

        $normalized = array_values(array_unique(array_intersect(
            array_map(static fn (mixed $method): string => strtolower((string) $method), $methods),
            self::METHODS,
        )));

        return $normalized;
    }

    private function hasLocalPassword(object $user): bool
    {
        if (!is_string($user->password ?? null) || password_get_info($user->password)['algo'] === null) {
            return false;
        }

        $raw = $user->params ?? [];
        $params = is_string($raw) ? json_decode($raw, true) : (array) $raw;
        $params = is_array($params) ? $params : [];
        if (isset($params['local_password_enabled'])) {
            return $this->boolParam($params['local_password_enabled']);
        }

        // Comptes historiques : sans marqueur, un mot de passe et aucun lien SSO suffisent.
        return $this->coreMyAccountHelper->getLinks((int) $user->id) === [];
    }

    /** @return array<string,mixed> */
    private function spaceParams(Space $space): array
    {
        $params = $space->params;

        return is_object($params) ? (array) $params : (is_array($params) ? $params : []);
    }

    private function boolParam(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1';
    }

    private function loginUrl(Space $space): string
    {
        return $this->coreAuthenticationHelper->pageUrl($space, 'login') ?? '/login-fb';
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2 || $parts[0] === '') {
            return '•••';
        }

        return mb_substr($parts[0], 0, 1) . '•••@' . $parts[1];
    }
}
