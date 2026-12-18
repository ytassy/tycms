<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\WF;

use YTassy\Tycms\CoreExts\Core\Mfa\Telegram\MfaTelegramService;
use YTassy\Tycms\CoreExts\Core\Models\Space;
use YTassy\Tycms\Response\ExceptionResponse;

/**
 * Parcours Telegram du workflow MFA.
 *
 * Le trait porte les opérations Telegram (connexion, enrôlement, confirmation de
 * sécurité, relève) pour garder WFMfa lisible. Les méthodes utilisent les
 * services, la session et les helpers fournis par le workflow hôte.
 */
trait TraitMfaTelegram
{
    /** @return array<string,mixed> */
    public function startTelegramLogin(int $factorId): array
    {
        $pending = $this->pending();
        if (($pending['mode'] ?? '') !== 'verify') {
            ExceptionResponse::throwWarning('La vérification n’est pas disponible.');
        }

        [$user, $space] = $this->pendingTelegramContext($pending);
        if ($this->isLocked((int) $user->id)) {
            ExceptionResponse::throwWarning('Trop de tentatives. Réessayez dans quelques minutes.');
        }

        $policy = $this->policyFor($user, $space);
        $factor = $this->ownedUsableFactor($user, $space, $policy, $factorId, 'telegram');

        // Une demande encore active est réutilisée : un double clic ne doit pas
        // envoyer un second message ni invalider le numéro déjà affiché.
        if (is_int($pending['challenge_id'] ?? null)) {
            $existing = $this->pendingChallenge($pending, 'telegram', $factorId);
            if ($existing !== null) {
                $status = $this->coreMfaTelegramService->challengeStatus($existing);
                $target = $this->coreMfaTelegramService->challengeTarget($existing);
                if ($status === 'pending' && $target !== null) {
                    return [
                        'target' => $target,
                        'expires_in' => $this->challengeExpiresIn($existing),
                        'factor_id' => $factorId,
                        'destination' => $this->factorDestination($factor, $user) ?? '',
                    ];
                }
                if ($status === 'approved') {
                    ExceptionResponse::throwWarning('Cette demande a déjà été validée. Terminez la connexion.');
                }
            }

            $this->coreMfaHelper->closeChallenge((int) $pending['challenge_id']);
            $pending = $this->forgetPendingChallenge($pending);
        }

        $this->reserveSend((int) $user->id, 'telegram');
        $prepared = $this->coreMfaTelegramService->prepareNumberChallenge(
            $this->coreMfaTelegramSettingsHelper->botId(),
            (int) ($user->auth_version ?? 0),
        );
        $pending = $this->createPendingChallenge(
            $pending,
            'telegram',
            $factorId,
            self::TELEGRAM_TTL,
            null,
            $prepared['secret'],
        );

        $response = $this->coreMfaTelegramService->sendNumberChallenge(
            $factor,
            (int) $pending['challenge_id'],
            $prepared['token'],
            $prepared['options'],
            $this->telegramNumberText($user, $space, 'login', self::TELEGRAM_TTL),
        );
        if (($response['ok'] ?? false) !== true) {
            $this->coreMfaHelper->closeChallenge((int) $pending['challenge_id']);
            $this->forgetPendingChallenge($pending);
            $this->logWarning('Envoi de la demande Telegram impossible.', [
                'user_id' => (int) $user->id,
                'error_code' => (int) ($response['error_code'] ?? 0),
            ], 'MFA_TELEGRAM_SEND_FAILED', 'mfa');
            ExceptionResponse::throwWarning('L’envoi de la demande Telegram a échoué. Réessayez avec un autre moyen.');
        }

        $this->coreMfaHelper->markChallengeSent((int) $pending['challenge_id'], self::TELEGRAM_TTL);
        $this->logger->setContext(['user_id' => (int) $user->id, 'method' => 'telegram']);

        return [
            'target' => $prepared['target'],
            'expires_in' => self::TELEGRAM_TTL,
            'factor_id' => $factorId,
            'destination' => $this->factorDestination($factor, $user) ?? '',
        ];
    }

    /** @return array<string,mixed> */
    public function telegramPendingPoll(): array
    {
        $pending = $this->pending();
        $mode = (string) ($pending['mode'] ?? '');

        if ($mode === 'verify') {
            [$user, $space] = $this->pendingTelegramContext($pending);
            $policy = $this->policyFor($user, $space);
            if (!in_array('telegram', $policy['methods'], true) || !$this->isMethodUsable($space, 'telegram')) {
                ExceptionResponse::throwWarning('Ce moyen n’est pas disponible.');
            }

            $factor = $this->coreMfaHelper->findTelegramFactor((int) $user->id);
            if ($factor === null) {
                ExceptionResponse::throwWarning('Ce moyen n’est pas disponible.');
            }

            $challenge = $this->pendingChallenge($pending, 'telegram', (int) $factor->id);
            if ($challenge === null) {
                return ['status' => 'idle'];
            }

            $this->pollTelegramUpdates();
            $challenge = $this->coreMfaHelper->findChallenge((int) $challenge->id);

            return $this->telegramChallengeResponse($challenge);
        }

        if ($mode === 'enroll') {
            $enrollment = $this->enrollment();
            if ($enrollment === null || ($enrollment['method'] ?? '') !== 'telegram') {
                return ['status' => 'idle'];
            }

            $challenge = $this->coreMfaHelper->findChallenge((int) ($enrollment['challenge_id'] ?? 0));
            if ($challenge === null) {
                return ['status' => 'expired'];
            }

            $this->pollTelegramUpdates();

            return $this->telegramEnrollmentResponse($enrollment);
        }

        ExceptionResponse::throwWarning('La vérification n’est pas disponible.');
    }

    /** @return array{url:string,mfa:bool} */
    public function completeTelegramLogin(): array
    {
        $pending = $this->pending();
        if (($pending['mode'] ?? '') !== 'verify') {
            ExceptionResponse::throwWarning('La vérification n’est pas disponible.');
        }

        [$user, $space] = $this->pendingTelegramContext($pending, true);
        if ($this->isLocked((int) $user->id)) {
            $this->clearPending();
            $this->logWarning('Double authentification temporairement bloquée.', [
                'user_id' => (int) $user->id,
            ], 'MFA_LOCKED', 'mfa');
            ExceptionResponse::throwWarning('Trop de tentatives. Réessayez dans quelques minutes.');
        }

        $policy = $this->policyFor($user, $space);
        $factorId = is_int($pending['challenge_factor_id'] ?? null) ? (int) $pending['challenge_factor_id'] : null;
        if ($factorId === null) {
            ExceptionResponse::throwWarning('Demande expirée. Recommencez.');
        }
        $factor = $this->ownedUsableFactor($user, $space, $policy, $factorId, 'telegram');
        $challenge = $this->pendingChallenge($pending, 'telegram', $factorId);
        if ($challenge === null) {
            ExceptionResponse::throwWarning('Demande expirée. Recommencez.');
        }
        $this->assertChallengeUsable($challenge, (int) $user->id);

        $status = $this->coreMfaTelegramService->challengeStatus($challenge);
        if ($status !== 'approved') {
            $message = match ($status) {
                'pending' => 'La demande n’a pas encore été validée.',
                'rejected' => 'Connexion refusée ou demande annulée.',
                'consumed' => 'Cette demande a déjà été utilisée.',
                default => 'Demande expirée. Recommencez.',
            };
            ExceptionResponse::throwWarning($message);
        }

        $identity = $this->coreMfaTelegramService->factorIdentity($factor);
        if ($identity === null
            || !$this->coreMfaTelegramSettingsHelper->available()
            || (int) ($identity['bot_id'] ?? 0) !== $this->coreMfaTelegramSettingsHelper->botId()) {
            $this->coreMfaHelper->closeChallenge((int) $challenge->id);
            $this->forgetPendingChallenge($pending);
            ExceptionResponse::throwWarning('Ce moyen n’est pas disponible. Choisissez un autre moyen.');
        }

        if (!$this->coreMfaHelper->consumeChallenge((int) $challenge->id)) {
            ExceptionResponse::throwWarning('Cette demande a déjà été utilisée.');
        }
        $this->touchFactor($factor);
        $this->logger->setContext([
            'auth_method' => $pending['method'],
            'mfa_method' => 'telegram',
            'user_id' => (int) $user->id,
        ]);
        $this->logInfo('Double authentification réussie.', [
            'user_id' => (int) $user->id,
            'method' => 'telegram',
        ], 'MFA_CHALLENGE_SUCCEEDED', 'mfa');

        return $this->completeLogin(
            (int) $user->id,
            $this->coreSpaceHelper->getSpace((int) $pending['login_space_id']) ?? $space,
            (string) $pending['return_path'],
            (bool) ($pending['reauth'] ?? false),
        );
    }

    /** @return array<string,mixed> */
    public function startTelegramReauth(int $userId, int $factorId): array
    {
        $user = $this->coreMfaHelper->findUser($userId, true);
        if ($user === null || (int) ($user->blocked ?? 0) !== 0
            || (string) ($user->type ?? 'user') === 'service') {
            ExceptionResponse::throwWarning('Connectez-vous pour confirmer votre identité.');
        }

        $space = $this->coreSpaceHelper->getSpace((int) $user->space_id);
        if ($space === null) {
            ExceptionResponse::throwWarning('Espace principal introuvable.');
        }
        $policy = $this->policyFor($user, $space);
        $factor = $this->ownedUsableFactor($user, $space, $policy, $factorId, 'telegram');

        $stepup = $this->stepupChallenge();
        if ($stepup !== null) {
            if (($stepup['method'] ?? '') === 'telegram' && (int) ($stepup['factor_id'] ?? 0) === $factorId) {
                $existing = $this->coreMfaHelper->findChallenge((int) ($stepup['challenge_id'] ?? 0));
                if ($existing !== null) {
                    $status = $this->coreMfaTelegramService->challengeStatus($existing);
                    $target = $this->coreMfaTelegramService->challengeTarget($existing);
                    if ($status === 'pending' && $target !== null) {
                        return [
                            'target' => $target,
                            'expires_in' => $this->challengeExpiresIn($existing),
                            'factor_id' => $factorId,
                            'destination' => $this->factorDestination($factor, $user) ?? '',
                        ];
                    }
                    if ($status === 'approved') {
                        ExceptionResponse::throwWarning('Cette confirmation a déjà été validée. Terminez la confirmation.');
                    }
                }
            }
            $this->clearStepup();
        }

        $this->reserveSend($userId, 'telegram');
        $prepared = $this->coreMfaTelegramService->prepareNumberChallenge(
            $this->coreMfaTelegramSettingsHelper->botId(),
            (int) ($user->auth_version ?? 0),
        );
        $challenge = $this->createStepupChallenge(
            $user,
            'telegram',
            $factorId,
            '',
            $prepared['secret'],
            self::TELEGRAM_TTL,
        );

        $response = $this->coreMfaTelegramService->sendNumberChallenge(
            $factor,
            (int) $challenge->id,
            $prepared['token'],
            $prepared['options'],
            $this->telegramNumberText($user, $space, 'stepup', self::TELEGRAM_TTL),
        );
        if (($response['ok'] ?? false) !== true) {
            $this->clearStepup();
            $this->logWarning('Envoi de la confirmation Telegram impossible.', [
                'user_id' => $userId,
                'error_code' => (int) ($response['error_code'] ?? 0),
            ], 'MFA_TELEGRAM_SEND_FAILED', 'mfa');
            ExceptionResponse::throwWarning('L’envoi de la confirmation Telegram a échoué.');
        }

        $this->coreMfaHelper->markChallengeSent((int) $challenge->id, self::TELEGRAM_TTL);

        return [
            'target' => $prepared['target'],
            'expires_in' => self::TELEGRAM_TTL,
            'factor_id' => $factorId,
            'destination' => $this->factorDestination($factor, $user) ?? '',
        ];
    }

    /** @return array<string,mixed> */
    public function telegramReauthPoll(int $userId): array
    {
        $user = $this->coreMfaHelper->findUser($userId);
        if ($user === null || (int) ($user->blocked ?? 0) !== 0
            || (string) ($user->type ?? 'user') === 'service') {
            ExceptionResponse::throwWarning('Connectez-vous pour confirmer votre identité.');
        }

        $space = $this->coreSpaceHelper->getSpace((int) $user->space_id);
        if ($space === null) {
            ExceptionResponse::throwWarning('Espace principal introuvable.');
        }
        $policy = $this->policyFor($user, $space);
        if (!in_array('telegram', $policy['methods'], true) || !$this->isMethodUsable($space, 'telegram')
            || $this->coreMfaHelper->findTelegramFactor($userId) === null) {
            ExceptionResponse::throwWarning('Ce moyen n’est pas disponible.');
        }

        $stepup = $this->stepupChallenge();
        if ($stepup === null || ($stepup['method'] ?? '') !== 'telegram') {
            return ['status' => 'idle'];
        }

        $challenge = $this->coreMfaHelper->findChallenge((int) ($stepup['challenge_id'] ?? 0));
        if ($challenge === null) {
            return ['status' => 'expired'];
        }

        $this->pollTelegramUpdates();
        $challenge = $this->coreMfaHelper->findChallenge((int) $challenge->id);

        return $this->telegramChallengeResponse($challenge);
    }

    /** @return array<string,mixed> */
    public function completeTelegramReauth(int $userId): array
    {
        $user = $this->coreMfaHelper->findUser($userId, true);
        if ($user === null || (int) ($user->blocked ?? 0) !== 0
            || (string) ($user->type ?? 'user') === 'service') {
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
        $stepup = $this->stepupChallenge();
        if ($stepup === null || ($stepup['method'] ?? '') !== 'telegram') {
            ExceptionResponse::throwWarning('Aucune confirmation Telegram en attente.');
        }

        $factor = $this->ownedUsableFactor($user, $space, $policy, (int) $stepup['factor_id'], 'telegram');
        $challenge = $this->coreMfaHelper->findChallenge((int) $stepup['challenge_id']);
        if ($challenge === null) {
            ExceptionResponse::throwWarning('Aucune confirmation Telegram en attente.');
        }
        $this->assertChallengeUsable($challenge, $userId);

        $status = $this->coreMfaTelegramService->challengeStatus($challenge);
        if ($status !== 'approved') {
            $message = match ($status) {
                'pending' => 'La demande n’a pas encore été validée.',
                'rejected' => 'Confirmation refusée ou demande annulée.',
                'consumed' => 'Cette confirmation a déjà été utilisée.',
                default => 'Demande expirée. Recommencez.',
            };
            ExceptionResponse::throwWarning($message);
        }

        $secret = $this->coreMfaTelegramService->readChallengeSecret($challenge);
        if ($secret === null || (int) ($secret['auth_version'] ?? 0) !== (int) ($user->auth_version ?? 0)) {
            $this->clearStepup();
            ExceptionResponse::throwWarning('Demande expirée. Recommencez.');
        }

        if (!$this->coreMfaHelper->consumeChallenge((int) $challenge->id)) {
            ExceptionResponse::throwWarning('Cette confirmation a déjà été utilisée.');
        }
        $this->touchFactor($factor);
        $this->clearStepup();
        $this->markReauth($userId);
        $this->logInfo('Confirmation Telegram réussie.', [
            'user_id' => $userId,
            'method' => 'telegram',
        ], 'MFA_REAUTH_SUCCEEDED', 'mfa');

        return $this->accountState($userId);
    }

    /** @return array<string,mixed> */
    public function telegramAccountEnrollmentPoll(int $userId): array
    {
        $user = $this->coreMfaHelper->findUser($userId);
        if ($user === null || (int) ($user->blocked ?? 0) !== 0
            || (string) ($user->type ?? 'user') === 'service') {
            ExceptionResponse::throwWarning('Connectez-vous pour configurer la double authentification.');
        }

        $space = $this->coreSpaceHelper->getSpace((int) $user->space_id);
        if ($space === null) {
            ExceptionResponse::throwWarning('Espace principal introuvable.');
        }
        $policy = $this->policyFor($user, $space);
        if (!in_array('telegram', $policy['methods'], true) || !$this->isMethodUsable($space, 'telegram')) {
            ExceptionResponse::throwWarning('Ce moyen n’est pas autorisé pour votre compte.');
        }

        $enrollment = $this->enrollment();
        if ($enrollment === null || ($enrollment['method'] ?? '') !== 'telegram'
            || (int) ($enrollment['user_id'] ?? 0) !== $userId) {
            return ['status' => 'idle'];
        }

        $challenge = $this->coreMfaHelper->findChallenge((int) ($enrollment['challenge_id'] ?? 0));
        if ($challenge === null
            || !$this->challengeTokenMatches($challenge, (string) ($enrollment['challenge_token'] ?? ''))) {
            $this->clearEnrollment();

            return ['status' => 'expired'];
        }

        $this->pollTelegramUpdates();

        return $this->telegramEnrollmentResponse($enrollment);
    }

    /** @return array{0:object,1:Space} */
    private function pendingTelegramContext(array $pending, bool $lock = false): array
    {
        $user = $this->coreMfaHelper->findUser((int) $pending['user_id'], $lock);
        $space = $this->coreSpaceHelper->getSpace((int) $pending['principal_space_id']);
        if ($user === null || $space === null || !$this->pendingAccountMatches($pending, $user)) {
            $this->clearPending();
            $this->clearEnrollment();
            ExceptionResponse::throwWarning('Votre vérification a expiré. Reconnectez-vous.');
        }

        return [$user, $space];
    }

    private function challengeExpiresIn(object $challenge): int
    {
        $expires = strtotime((string) ($challenge->expires_at ?? '') . ' UTC');

        return $expires === false ? 0 : max(0, $expires - time());
    }

    /** @return array<string,mixed> */
    private function telegramChallengeResponse(?object $challenge): array
    {
        if ($challenge === null) {
            return ['status' => 'idle'];
        }

        $status = $this->coreMfaTelegramService->challengeStatus($challenge);
        $expiresIn = $this->challengeExpiresIn($challenge);

        if ($status === 'pending') {
            $target = $this->coreMfaTelegramService->challengeTarget($challenge);
            if ($target === null) {
                return ['status' => 'expired'];
            }

            return [
                'status' => 'pending',
                'target' => $target,
                'expires_in' => $expiresIn,
            ];
        }
        if ($status === 'approved') {
            return ['status' => 'approved', 'expires_in' => $expiresIn];
        }
        if ($status === 'rejected') {
            return ['status' => 'rejected', 'message' => 'Connexion refusée ou demande annulée.'];
        }
        if ($status === 'consumed') {
            return ['status' => 'consumed'];
        }

        return ['status' => 'expired'];
    }

    /** @param array<string,mixed> $enrollment
     *  @return array<string,mixed>
     */
    private function telegramEnrollmentResponse(array $enrollment): array
    {
        $challenge = $this->coreMfaHelper->findChallenge((int) ($enrollment['challenge_id'] ?? 0));
        if ($challenge === null || (string) ($challenge->method ?? '') !== 'telegram'
            || !$this->challengeTokenMatches($challenge, (string) ($enrollment['challenge_token'] ?? ''))) {
            return ['status' => 'expired'];
        }

        if ($this->coreMfaTelegramService->challengeStatus($challenge) !== 'pending') {
            return ['status' => 'expired'];
        }

        $secret = $this->coreMfaTelegramService->readChallengeSecret($challenge);
        if ($secret === null || ($secret['type'] ?? '') !== 'enroll') {
            return ['status' => 'expired'];
        }

        $proposal = $secret['proposal'] ?? null;
        $response = [
            'status' => is_array($proposal) ? 'proposed' : 'waiting',
            'expires_in' => $this->challengeExpiresIn($challenge),
        ];
        if (is_array($proposal)) {
            $response['chat'] = [
                'name' => is_string($proposal['name'] ?? null) ? $proposal['name'] : '',
                'username' => is_string($proposal['username'] ?? null) ? $proposal['username'] : '',
            ];
        }

        return $response;
    }

    private function telegramNumberText(object $user, Space $space, string $purpose, int $ttl): string
    {
        $site = preg_replace('/[\r\n]+/', ' ', trim((string) ($space->title ?? ''))) ?? '';
        $site = mb_substr($site, 0, 80);
        if ($site === '') {
            $site = 'le site';
        }

        $action = $purpose === 'stepup' ? 'confirmation de sécurité' : 'connexion';
        $minutes = max(1, (int) ceil($ttl / 60));

        return "Validation Telegram — {$action}\n\n"
            . "Site : {$site}\n"
            . 'Compte : ' . $this->maskEmail((string) $user->email) . "\n\n"
            . 'Choisissez le numéro affiché sur la page du site.' . "\n"
            . 'Ne validez que si vous êtes à l’origine de cette demande.' . "\n"
            . "Cette demande expire dans {$minutes} minute(s).";
    }

    /**
     * Relève les mises à jour Telegram pour toute l'installation.
     *
     * Aucune session n'est lue ni modifiée ici. Le verrou est pris par
     * fournisseur et les transitions de challenge sont validées avec l'offset
     * dans une transaction explicite, avant d'envoyer les réponses Telegram.
     */
    private function pollTelegramUpdates(): void
    {
        if (!$this->coreMfaTelegramSettingsHelper->available()) {
            return;
        }

        $provider = MfaTelegramService::PROVIDER;
        if (!$this->coreMfaTelegramStateHelper->acquireLock($provider)) {
            return;
        }

        try {
            try {
                $token = $this->coreMfaTelegramSettingsHelper->botToken();
            } catch (\Throwable) {
                return;
            }
            if ($token === '') {
                return;
            }

            $state = $this->coreMfaTelegramStateHelper->read($provider);
            $now = time();
            $lastPoll = (int) ($state['last_poll_at'] ?? 0);
            if ($lastPoll > 0 && $now - $lastPoll < 1) {
                return;
            }

            $state['last_poll_at'] = $now;
            $this->runTelegramTransaction(function () use ($provider, $state): void {
                $this->coreMfaTelegramStateHelper->write($provider, $state);
            });

            $offset = (int) ($state['update_offset'] ?? 0);
            $response = $this->coreMfaTelegramService->fetchUpdates($token, $offset);
            if (($response['ok'] ?? false) !== true) {
                $this->recordTelegramPollError($provider, $state, $response, $token);

                return;
            }

            $updates = is_array($response['result'] ?? null) ? $response['result'] : [];
            $effects = [];
            $newOffset = $offset;

            $this->runTelegramTransaction(function () use ($updates, &$effects, &$newOffset, $provider, $state, $now): void {
                foreach ($updates as $update) {
                    if (!is_array($update)) {
                        continue;
                    }

                    $effects = [...$effects, ...$this->coreMfaTelegramService->handleUpdate($update)];
                    $updateId = (int) ($update['update_id'] ?? 0);
                    if ($updateId > 0) {
                        $newOffset = max($newOffset, $updateId + 1);
                    }
                }

                $state['update_offset'] = $newOffset;
                $state['last_success_at'] = $now;
                $state['last_error'] = null;
                $this->coreMfaTelegramStateHelper->write($provider, $state);
            });

            try {
                $this->coreMfaTelegramService->deliverEffects($effects);
            } catch (\Throwable $error) {
                $this->logWarning('Réponse Telegram impossible.', [
                    'error' => get_class($error),
                ], 'MFA_TELEGRAM_REPLY_FAILED', 'mfa');
            }
        } finally {
            $this->coreMfaTelegramStateHelper->releaseLock($provider);
        }
    }

    /**
     * @param array<string,mixed> $state
     * @param array<string,mixed> $response
     */
    private function recordTelegramPollError(string $provider, array $state, array $response, string $token): void
    {
        $errorCode = (int) ($response['error_code'] ?? 0);
        $previous = $state['last_error'] ?? null;

        if ($errorCode === 409) {
            $cleared = $this->coreTelegramBotClient->deleteWebhook($token, false);
            if (($cleared['ok'] ?? false) === true) {
                $state['last_error'] = null;
                $this->logWarning('Webhook Telegram détecté et supprimé pour reprendre la relève.', [],
                    'MFA_TELEGRAM_WEBHOOK_CLEARED', 'mfa');
            } else {
                $state['last_error'] = 'webhook_active';
                if ($previous !== 'webhook_active') {
                    $this->logWarning('Webhook Telegram actif : relève impossible.', [
                        'error_code' => (int) ($cleared['error_code'] ?? 0),
                    ], 'MFA_TELEGRAM_POLL_FAILED', 'mfa');
                }
            }
        } else {
            $state['last_error'] = $errorCode > 0 ? 'http_' . $errorCode : 'network';
            if ($previous !== $state['last_error']) {
                $this->logWarning('Relève Telegram impossible.', [
                    'error_code' => $errorCode,
                ], 'MFA_TELEGRAM_POLL_FAILED', 'mfa');
            }
        }

        $this->runTelegramTransaction(function () use ($provider, $state): void {
            $this->coreMfaTelegramStateHelper->write($provider, $state);
        });
    }

    private function runTelegramTransaction(callable $callback): void
    {
        $this->db->execute('START TRANSACTION');

        try {
            $callback();
            $this->db->execute('COMMIT');
        } catch (\Throwable $error) {
            try {
                $this->db->execute('ROLLBACK');
            } catch (\Throwable) {
                // La connexion est de toute façon perdue en cas d'erreur SQL.
            }
            throw $error;
        }
    }

    private function confirmTelegramEnrollment(object $user, object $challenge, string $label): int
    {
        $locked = $this->coreMfaHelper->findUser((int) $user->id, true);
        if ($locked === null || (int) ($locked->blocked ?? 0) !== 0
            || (string) ($locked->type ?? 'user') === 'service') {
            $this->clearEnrollment();
            ExceptionResponse::throwWarning('La configuration a expiré. Recommencez.');
        }

        $secret = $this->coreMfaTelegramService->readChallengeSecret($challenge);
        if ($secret === null || ($secret['type'] ?? '') !== 'enroll') {
            $this->clearEnrollment();
            ExceptionResponse::throwWarning('La configuration a expiré. Recommencez.');
        }

        if ((int) ($secret['auth_version'] ?? 0) !== (int) ($locked->auth_version ?? 0)
            || (int) ($secret['bot_id'] ?? 0) !== $this->coreMfaTelegramSettingsHelper->botId()
            || !$this->coreMfaTelegramSettingsHelper->available()) {
            $this->clearEnrollment();
            ExceptionResponse::throwWarning('La configuration a expiré. Recommencez.');
        }

        if ($this->coreMfaHelper->findTelegramFactor((int) $locked->id, true) !== null) {
            $this->clearEnrollment();
            ExceptionResponse::throwWarning('Un chat Telegram est déjà associé à ce compte. Retirez-le d’abord.');
        }

        $proposal = $secret['proposal'] ?? null;
        if (!is_array($proposal) || !is_string($proposal['chat_id'] ?? null)
            || trim($proposal['chat_id']) === '') {
            ExceptionResponse::throwWarning('Ouvrez le lien Telegram, puis confirmez la demande sur le site.');
        }

        $secretData = $this->coreMfaTelegramService->createFactorSecret(
            (string) $proposal['chat_id'],
            (int) $secret['bot_id'],
            is_string($proposal['username'] ?? null) ? $proposal['username'] : null,
            is_string($proposal['name'] ?? null) ? $proposal['name'] : null,
            (int) ($locked->auth_version ?? 0),
        );

        return $this->coreMfaHelper->insertFactor(
            (int) $locked->id,
            'telegram',
            $label,
            $secretData,
        );
    }
}
