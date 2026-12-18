<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Mfa\Telegram;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreAdditionalHelpers;

/**
 * Opérations techniques du moyen MFA Telegram.
 *
 * Le service ne connaît pas la session HTTP. Il prépare les challenges, envoie
 * les messages, traite les mises à jour Telegram et renvoie les réponses à
 * envoyer après validation de la transaction. Le workflow garde la session et
 * les transactions.
 */
final class MfaTelegramService extends BaseHelper
{
    use TraitCoreAdditionalHelpers;

    public const CHALLENGE_PURPOSE = 'mfa-telegram:challenge:v1';
    public const FACTOR_PURPOSE = 'mfa-telegram:factor:v1';
    public const PROVIDER = 'telegram';

    /**
     * @return array{token:string,secret:string,target:string,options:list<string>,correct:int}
     */
    public function prepareNumberChallenge(int $botId, int $authVersion): array
    {
        $token = $this->newToken();
        $target = (string) random_int(10, 99);
        $options = [$target];

        while (count($options) < 3) {
            $candidate = (string) random_int(10, 99);
            if (!in_array($candidate, $options, true)) {
                $options[] = $candidate;
            }
        }

        shuffle($options);
        $correct = array_search($target, $options, true);
        if ($correct === false) {
            throw new \RuntimeException('Choix Telegram invalides.');
        }

        $secret = $this->encryptJson([
            'type' => 'number',
            'token_hash' => hash('sha256', $token),
            'bot_id' => $botId,
            'auth_version' => $authVersion,
            'target' => $target,
            'options' => array_values($options),
            'correct' => (int) $correct,
        ], self::CHALLENGE_PURPOSE);

        return [
            'token' => $token,
            'secret' => $secret,
            'target' => $target,
            'options' => array_values($options),
            'correct' => (int) $correct,
        ];
    }

    /** @return array{token:string,secret:string} */
    public function prepareEnrollmentChallenge(int $botId, int $authVersion): array
    {
        $token = $this->newToken();

        return [
            'token' => $token,
            'secret' => $this->encryptJson([
                'type' => 'enroll',
                'token_hash' => hash('sha256', $token),
                'bot_id' => $botId,
                'auth_version' => $authVersion,
                'proposal' => null,
            ], self::CHALLENGE_PURPOSE),
        ];
    }

    public function encryptChallengeSecret(array $data): string
    {
        return $this->encryptJson($data, self::CHALLENGE_PURPOSE);
    }

    /** @return array<string,mixed>|null */
    public function readChallengeSecret(object $challenge): ?array
    {
        $encrypted = (string) ($challenge->secret_data ?? '');
        if ($encrypted === '') {
            return null;
        }

        try {
            $data = $this->decryptJson($encrypted, self::CHALLENGE_PURPOSE);
        } catch (\Throwable) {
            $this->logWarning('Challenge Telegram illisible.', [
                'challenge_id' => (int) ($challenge->id ?? 0),
            ], 'MFA_TELEGRAM_CHALLENGE_INVALID', 'mfa');

            return null;
        }

        return is_array($data) ? $data : null;
    }

    /**
     * pending, approved, rejected, consumed ou expired.
     */
    public function challengeStatus(object $challenge): string
    {
        if ((int) ($challenge->failed ?? 0) === 1) {
            return 'rejected';
        }
        if (($challenge->consumed_at ?? null) !== null) {
            return 'consumed';
        }
        if ((int) ($challenge->is_fresh ?? 0) !== 1) {
            return 'expired';
        }
        if (($challenge->approved_at ?? null) !== null) {
            return 'approved';
        }

        return 'pending';
    }

    public function challengeTarget(object $challenge): ?string
    {
        $secret = $this->readChallengeSecret($challenge);
        if (($secret['type'] ?? '') !== 'number') {
            return null;
        }

        $target = $secret['target'] ?? null;

        return is_string($target) && $target !== '' ? $target : null;
    }

    /** @return array<string,mixed>|null */
    public function factorIdentity(object $factor): ?array
    {
        $encrypted = (string) ($factor->secret_data ?? '');
        if ($encrypted === '') {
            return null;
        }

        try {
            $data = $this->decryptJson($encrypted, self::FACTOR_PURPOSE);
        } catch (\Throwable) {
            return null;
        }

        if (!is_array($data) || !is_string($data['chat_id'] ?? null) || $data['chat_id'] === '') {
            return null;
        }

        return $data;
    }

    public function createFactorSecret(
        string $chatId,
        int $botId,
        ?string $username,
        ?string $name,
        int $authVersion,
    ): string {
        return $this->encryptJson([
            'chat_id' => $chatId,
            'bot_id' => $botId,
            'username' => $username,
            'name' => $name,
            'auth_version' => $authVersion,
        ], self::FACTOR_PURPOSE);
    }

    /**
     * @param list<string> $options
     * @return array{ok:bool,result:mixed,error_code:int,description:string}
     */
    public function sendNumberChallenge(object $factor, int $challengeId, string $token, array $options, string $text): array
    {
        $identity = $this->factorIdentity($factor);
        if ($identity === null) {
            return $this->failure('invalid_factor');
        }

        if (!$this->coreMfaTelegramSettingsHelper->available()
            || (int) ($identity['bot_id'] ?? 0) !== $this->coreMfaTelegramSettingsHelper->botId()) {
            return $this->failure('invalid_bot');
        }

        $row = [];
        foreach (array_values($options) as $index => $option) {
            $row[] = [
                'text' => (string) $option,
                'callback_data' => 'tg:' . $challengeId . ':' . $index . ':' . $token,
            ];
        }
        $buttons = [$row, [[
            'text' => 'Ce n\'est pas moi',
            'callback_data' => 'tg:' . $challengeId . ':r:' . $token,
        ]]];

        foreach ($buttons as $row) {
            foreach ($row as $button) {
                if (strlen((string) $button['callback_data']) > 64) {
                    return $this->failure('callback_too_long');
                }
            }
        }

        return $this->coreTelegramBotClient->sendMessage(
            $this->coreMfaTelegramSettingsHelper->botToken(),
            (string) $identity['chat_id'],
            $text,
            ['inline_keyboard' => $buttons],
        );
    }

    /** @return array{ok:bool,result:mixed,error_code:int,description:string} */
    public function sendMessageToFactor(object $factor, string $text): array
    {
        $identity = $this->factorIdentity($factor);
        if ($identity === null || !$this->coreMfaTelegramSettingsHelper->available()
            || (int) ($identity['bot_id'] ?? 0) !== $this->coreMfaTelegramSettingsHelper->botId()) {
            return $this->failure('invalid_factor');
        }

        return $this->coreTelegramBotClient->sendMessage(
            $this->coreMfaTelegramSettingsHelper->botToken(),
            (string) $identity['chat_id'],
            $text,
        );
    }

    /**
     * @return array{link:string,command:string,payload:string,bot_username:string}|null
     */
    public function buildStartLink(int $challengeId, string $token): ?array
    {
        $username = $this->coreMfaTelegramSettingsHelper->botUsername();
        $payload = $challengeId . '_' . $token;
        if ($username === '' || strlen($payload) > 64
            || preg_match('/\A[A-Za-z0-9_-]+\z/D', $payload) !== 1) {
            return null;
        }

        return [
            'link' => 'https://t.me/' . rawurlencode($username) . '?start=' . rawurlencode($payload),
            'command' => '/start ' . $payload,
            'payload' => $payload,
            'bot_username' => $username,
        ];
    }

    /** @return array{ok:bool,result:mixed,error_code:int,description:string} */
    public function fetchUpdates(string $token, int $offset): array
    {
        return $this->coreTelegramBotClient->getUpdates($token, $offset, 20);
    }

    /**
     * Traite une mise à jour Telegram dans la transaction de l'appelant.
     *
     * @param array<string,mixed> $update
     * @return list<array<string,mixed>> Réponses Telegram à envoyer après commit.
     */
    public function handleUpdate(array $update): array
    {
        if (is_array($update['callback_query'] ?? null)) {
            return $this->handleCallback($update['callback_query']);
        }
        if (is_array($update['message'] ?? null)) {
            return $this->handleMessage($update['message']);
        }

        return [];
    }

    /** @param array<string,mixed> $callback
     *  @return list<array<string,mixed>>
     */
    private function handleCallback(array $callback): array
    {
        $callbackId = is_string($callback['id'] ?? null) ? $callback['id'] : '';
        $data = is_string($callback['data'] ?? null) ? $callback['data'] : '';
        $message = is_array($callback['message'] ?? null) ? $callback['message'] : [];
        $chat = is_array($message['chat'] ?? null) ? $message['chat'] : [];
        $from = is_array($callback['from'] ?? null) ? $callback['from'] : [];

        if ($callbackId === '' || $data === '') {
            return [];
        }

        $chatId = isset($chat['id']) ? (string) $chat['id'] : '';
        $fromId = isset($from['id']) ? (string) $from['id'] : '';
        $messageId = (int) ($message['message_id'] ?? 0);
        $private = ($chat['type'] ?? '') === 'private';

        if (!$private || $chatId === '' || $fromId !== $chatId || (bool) ($from['is_bot'] ?? false)) {
            return [$this->answer($callbackId, 'Cette demande n’est pas valide.')];
        }

        $effects = [];
        if (preg_match('/\Atg:(\d{1,20}):([0-2r]):([A-Za-z0-9_-]{16,64})\z/D', $data, $matches) !== 1) {
            return [$this->answer($callbackId, 'Action inconnue.')];
        }

        $challengeId = (int) $matches[1];
        $choice = $matches[2];
        $token = $matches[3];

        $challenge = $this->coreMfaHelper->findChallenge($challengeId, true);
        if ($challenge === null || (string) ($challenge->method ?? '') !== 'telegram'
            || !in_array((string) ($challenge->context ?? ''), ['login', 'stepup'], true)) {
            return [...$effects, $this->answer($callbackId, 'Demande introuvable ou expirée.'), ...$this->removeKeyboard($chatId, $messageId)];
        }

        $status = $this->challengeStatus($challenge);
        if ($status !== 'pending') {
            $text = match ($status) {
                'approved' => 'Connexion déjà approuvée.',
                'rejected' => 'Demande déjà refusée.',
                'consumed' => 'Demande déjà utilisée.',
                default => 'Demande expirée.',
            };

            return [...$effects, $this->answer($callbackId, $text), ...$this->removeKeyboard($chatId, $messageId)];
        }

        $secret = $this->readChallengeSecret($challenge);
        if ($secret === null || ($secret['type'] ?? '') !== 'number'
            || !is_string($secret['token_hash'] ?? null)
            || !hash_equals($secret['token_hash'], hash('sha256', $token))) {
            $this->logWarning('Callback Telegram invalide.', [
                'challenge_id' => $challengeId,
                'reason' => 'token',
            ], 'MFA_TELEGRAM_CALLBACK_INVALID', 'mfa');

            return [$this->answer($callbackId, 'Action invalide.')];
        }

        if ((int) ($secret['bot_id'] ?? 0) !== $this->coreMfaTelegramSettingsHelper->botId()) {
            $this->rejectChallenge($challenge, 'bot');

            return [...$effects, $this->answer($callbackId, 'Demande expirée.'), ...$this->removeKeyboard($chatId, $messageId)];
        }

        $user = $this->coreMfaHelper->findUser((int) $challenge->user_id, true);
        if ($user === null || (int) ($user->blocked ?? 0) !== 0
            || (string) ($user->type ?? 'user') === 'service'
            || (int) ($user->auth_version ?? 0) !== (int) ($secret['auth_version'] ?? 0)) {
            $this->rejectChallenge($challenge, 'account');

            return [...$effects, $this->answer($callbackId, 'Demande expirée.'), ...$this->removeKeyboard($chatId, $messageId)];
        }

        $factor = $this->coreMfaHelper->findFactor((int) ($challenge->factor_id ?? 0), (int) $challenge->user_id, true);
        $identity = $factor === null ? null : $this->factorIdentity($factor);
        if ($factor === null || (string) ($factor->type ?? '') !== 'telegram' || $identity === null
            || (int) ($identity['bot_id'] ?? 0) !== $this->coreMfaTelegramSettingsHelper->botId()) {
            $this->rejectChallenge($challenge, 'factor');

            return [...$effects, $this->answer($callbackId, 'Demande expirée.'), ...$this->removeKeyboard($chatId, $messageId)];
        }

        // Un message transféré et pressé depuis un autre chat ne doit ni
        // approuver la demande ni la fermer.
        if (!hash_equals((string) $identity['chat_id'], $chatId)) {
            $this->logWarning('Callback Telegram depuis un autre chat.', [
                'user_id' => (int) $challenge->user_id,
                'challenge_id' => $challengeId,
            ], 'MFA_TELEGRAM_CHAT_MISMATCH', 'mfa');

            return [$this->answer($callbackId, 'Cette demande ne vous appartient pas.')];
        }

        if ($choice === 'r') {
            $this->rejectChallenge($challenge, 'refused');
            $this->logWarning('Demande Telegram refusée.', [
                'user_id' => (int) $challenge->user_id,
                'challenge_id' => $challengeId,
            ], 'MFA_TELEGRAM_REFUSED', 'mfa');

            return [...$effects, $this->answer($callbackId, 'Connexion refusée.'), ...$this->removeKeyboard($chatId, $messageId)];
        }

        if ((int) $choice !== (int) ($secret['correct'] ?? -1)) {
            $this->rejectChallenge($challenge, 'wrong_number');
            $this->logWarning('Numéro Telegram incorrect.', [
                'user_id' => (int) $challenge->user_id,
                'challenge_id' => $challengeId,
            ], 'MFA_TELEGRAM_REFUSED', 'mfa');

            return [...$effects, $this->answer($callbackId, 'Numéro incorrect. Demande annulée.', true), ...$this->removeKeyboard($chatId, $messageId)];
        }

        if (!$this->coreMfaHelper->approveChallenge($challengeId)) {
            return [...$effects, $this->answer($callbackId, 'Cette demande a déjà été traitée.'), ...$this->removeKeyboard($chatId, $messageId)];
        }

        $this->logInfo('Numéro Telegram validé.', [
            'user_id' => (int) $challenge->user_id,
            'challenge_id' => $challengeId,
        ], 'MFA_TELEGRAM_APPROVED', 'mfa');

        return [...$effects, $this->answer($callbackId, 'Numéro correct. Connexion approuvée.'), ...$this->removeKeyboard($chatId, $messageId)];
    }

    /** @param array<string,mixed> $message
     *  @return list<array<string,mixed>>
     */
    private function handleMessage(array $message): array
    {
        $chat = is_array($message['chat'] ?? null) ? $message['chat'] : [];
        $from = is_array($message['from'] ?? null) ? $message['from'] : [];
        $text = is_string($message['text'] ?? null) ? trim($message['text']) : '';

        $chatId = isset($chat['id']) ? (string) $chat['id'] : '';
        $fromId = isset($from['id']) ? (string) $from['id'] : '';
        if (($chat['type'] ?? '') !== 'private' || $chatId === '' || $fromId !== $chatId
            || (bool) ($from['is_bot'] ?? false) || $text === '') {
            return [];
        }

        if (preg_match('/\A\/start(?:@[A-Za-z0-9_]{5,32})?(?:\s+(\S+))?\z/u', $text, $matches) !== 1) {
            return [];
        }

        $payload = $matches[1] ?? '';
        if ($payload === '') {
            return [$this->message($chatId, 'Ouvrez la page de votre compte pour obtenir un lien d’association Telegram.')];
        }

        if (preg_match('/\A(\d{1,20})_([A-Za-z0-9_-]{16,64})\z/D', $payload, $parts) !== 1) {
            return [$this->message($chatId, 'Lien d’association invalide ou expiré.')];
        }

        $challengeId = (int) $parts[1];
        $token = $parts[2];
        $challenge = $this->coreMfaHelper->findChallenge($challengeId, true);

        if ($challenge === null || (string) ($challenge->method ?? '') !== 'telegram'
            || (string) ($challenge->context ?? '') !== 'enroll'
            || $this->challengeStatus($challenge) !== 'pending') {
            return [$this->message($chatId, 'Lien d’association invalide ou expiré.')];
        }

        $secret = $this->readChallengeSecret($challenge);
        if ($secret === null || ($secret['type'] ?? '') !== 'enroll'
            || !is_string($secret['token_hash'] ?? null)
            || !hash_equals($secret['token_hash'], hash('sha256', $token))) {
            return [$this->message($chatId, 'Lien d’association invalide ou expiré.')];
        }

        if ((int) ($secret['bot_id'] ?? 0) !== $this->coreMfaTelegramSettingsHelper->botId()) {
            return [$this->message($chatId, 'Lien d’association invalide ou expiré.')];
        }

        // Un second /start ne doit pas attendre le verrou du compte pendant que
        // le site confirme la première proposition.
        if (($secret['proposal'] ?? null) !== null) {
            return [$this->message($chatId, 'Ce lien d’association a déjà été utilisé.')];
        }

        $user = $this->coreMfaHelper->findUser((int) $challenge->user_id, true);
        if ($user === null || (int) ($user->blocked ?? 0) !== 0
            || (string) ($user->type ?? 'user') === 'service'
            || (int) ($user->auth_version ?? 0) !== (int) ($secret['auth_version'] ?? 0)) {
            return [$this->message($chatId, 'Lien d’association invalide ou expiré.')];
        }

        if ($this->coreMfaHelper->findTelegramFactor((int) $challenge->user_id, true) !== null) {
            return [$this->message($chatId, 'Un chat Telegram est déjà associé à ce compte.')];
        }

        $secret['proposal'] = [
            'chat_id' => $chatId,
            'username' => is_string($from['username'] ?? null) ? mb_substr($from['username'], 0, 64) : null,
            'name' => $this->telegramDisplayName($from),
            'proposed_at' => time(),
        ];

        $this->coreMfaHelper->updateChallengeSecretData(
            $challengeId,
            $this->encryptChallengeSecret($secret),
        );
        $this->logInfo('Demande d’association Telegram reçue.', [
            'user_id' => (int) $challenge->user_id,
            'challenge_id' => $challengeId,
        ], 'MFA_TELEGRAM_ENROLL_PROPOSED', 'mfa');

        return [$this->message($chatId, 'Demande d’association reçue. Confirmez-la sur le site.')];
    }

    /** @param array<string,mixed> $from */
    private function telegramDisplayName(array $from): string
    {
        $name = trim((string) ($from['first_name'] ?? '') . ' ' . (string) ($from['last_name'] ?? ''));

        return $name === '' ? 'Chat Telegram' : mb_substr($name, 0, 100);
    }

    /** @param list<array<string,mixed>> $effects */
    public function deliverEffects(array $effects): void
    {
        if ($effects === []) {
            return;
        }

        try {
            $token = $this->coreMfaTelegramSettingsHelper->botToken();
        } catch (\Throwable) {
            return;
        }
        if ($token === '' || !$this->coreMfaTelegramSettingsHelper->isEnabled()) {
            return;
        }

        foreach ($effects as $effect) {
            $type = (string) ($effect['type'] ?? '');
            $response = null;

            if ($type === 'answer') {
                $response = $this->coreTelegramBotClient->answerCallbackQuery(
                    $token,
                    (string) ($effect['callback_id'] ?? ''),
                    (string) ($effect['text'] ?? ''),
                    (bool) ($effect['alert'] ?? false),
                );
            } elseif ($type === 'edit') {
                $response = $this->coreTelegramBotClient->editMessageReplyMarkup(
                    $token,
                    (string) ($effect['chat_id'] ?? ''),
                    (int) ($effect['message_id'] ?? 0),
                    ['inline_keyboard' => []],
                );
            } elseif ($type === 'message') {
                $response = $this->coreTelegramBotClient->sendMessage(
                    $token,
                    (string) ($effect['chat_id'] ?? ''),
                    (string) ($effect['text'] ?? ''),
                );
            }

            if (is_array($response) && ($response['ok'] ?? false) !== true) {
                $this->logWarning('Réponse Telegram impossible.', [
                    'effect' => $type,
                    'error_code' => (int) ($response['error_code'] ?? 0),
                ], 'MFA_TELEGRAM_REPLY_FAILED', 'mfa');
            }
        }
    }

    private function rejectChallenge(object $challenge, string $reason): void
    {
        $this->coreMfaHelper->markChallengeFailed((int) $challenge->id);
        $this->coreMfaHelper->closeChallenge((int) $challenge->id);
        $this->logWarning('Challenge Telegram fermé.', [
            'challenge_id' => (int) $challenge->id,
            'reason' => $reason,
        ], 'MFA_TELEGRAM_REJECTED', 'mfa');
    }

    /** @return array<string,mixed> */
    private function answer(string $callbackId, string $text, bool $alert = false): array
    {
        return [
            'type' => 'answer',
            'callback_id' => $callbackId,
            'text' => $text,
            'alert' => $alert,
        ];
    }

    /** @return list<array<string,mixed>> */
    private function removeKeyboard(string $chatId, int $messageId): array
    {
        if ($messageId <= 0) {
            return [];
        }

        return [[
            'type' => 'edit',
            'chat_id' => $chatId,
            'message_id' => $messageId,
        ]];
    }

    /** @return array<string,mixed> */
    private function message(string $chatId, string $text): array
    {
        return [
            'type' => 'message',
            'chat_id' => $chatId,
            'text' => $text,
        ];
    }

    /** @return array{ok:bool,result:mixed,error_code:int,description:string} */
    private function failure(string $description): array
    {
        return [
            'ok' => false,
            'result' => null,
            'error_code' => 0,
            'description' => $description,
        ];
    }

    /** @param array<string,mixed> $data */
    private function encryptJson(array $data, string $purpose): string
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return $this->coreCryptHelper->encrypt($json, $purpose);
    }

    /** @return array<string,mixed> */
    private function decryptJson(string $encrypted, string $purpose): array
    {
        $json = $this->coreCryptHelper->decrypt($encrypted, $purpose);
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return is_array($data) ? $data : [];
    }

    private function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    }
}
