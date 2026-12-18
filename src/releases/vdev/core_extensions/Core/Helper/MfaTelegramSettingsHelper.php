<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper;

use RuntimeException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreAdditionalHelpers;

/**
 * Réglages d'installation du bot Telegram dédié à la MFA.
 *
 * Le jeton vit dans la configuration `plg_core` du Space racine, chiffré avec
 * un usage propre à la MFA. Il n'est jamais renvoyé à l'éditeur ni journalisé.
 * Le bot doit être différent de celui des notifications.
 */
final class MfaTelegramSettingsHelper extends BaseHelper
{
    use TraitCoreAdditionalHelpers;

    public const ROOT_SPACE_ID = 1;
    public const ENABLED_FIELD = 'mfa_telegram_enabled';
    public const TOKEN_FIELD = 'mfa_telegram_bot_token';
    public const KEY_VERSION_FIELD = 'mfa_telegram_bot_token_key_version';
    public const USERNAME_FIELD = 'mfa_telegram_bot_username';
    public const BOT_ID_FIELD = 'mfa_telegram_bot_id';
    public const PURPOSE = 'mfa:telegram:bot:v1';
    public const PROVIDER = 'telegram';

    /** Tous les champs réservés au Space racine. */
    public const FIELDS = [
        self::ENABLED_FIELD,
        self::TOKEN_FIELD,
        self::KEY_VERSION_FIELD,
        self::USERNAME_FIELD,
        self::BOT_ID_FIELD,
    ];

    public function isEnabled(): bool
    {
        return $this->boolValue($this->rootParams()[self::ENABLED_FIELD] ?? false);
    }

    public function botToken(): string
    {
        $encrypted = (string) ($this->rootParams()[self::TOKEN_FIELD] ?? '');
        if ($encrypted === '') {
            return '';
        }

        return $this->coreCryptHelper->decrypt($encrypted, self::PURPOSE);
    }

    public function botUsername(): string
    {
        return trim((string) ($this->rootParams()[self::USERNAME_FIELD] ?? ''));
    }

    public function botId(): int
    {
        return (int) ($this->rootParams()[self::BOT_ID_FIELD] ?? 0);
    }

    /** Le moyen n'est proposé que si le bot est activé et validé. */
    public function available(): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        try {
            $token = $this->botToken();
        } catch (\Throwable) {
            return false;
        }

        return $token !== '' && $this->botUsername() !== '' && $this->botId() > 0;
    }

    /**
     * Chiffre un nouveau jeton, valide le bot et garantit l'absence de webhook.
     *
     * Un champ vide conserve le jeton existant ; il ne réaffiche jamais le
     * secret. Un bot déjà utilisé par les notifications est refusé.
     *
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    public function prepareForStorage(array $params): array
    {
        $existing = $this->rootParams();
        $submitted = trim((string) ($params[self::TOKEN_FIELD] ?? ''));
        $enabled = $this->boolValue($params[self::ENABLED_FIELD] ?? ($existing[self::ENABLED_FIELD] ?? false));

        if ($submitted !== '') {
            $this->validateSubmittedToken($submitted, $existing, $params);
        } else {
            $storedToken = (string) ($existing[self::TOKEN_FIELD] ?? '');
            if ($storedToken === '') {
                unset(
                    $params[self::TOKEN_FIELD],
                    $params[self::KEY_VERSION_FIELD],
                    $params[self::USERNAME_FIELD],
                    $params[self::BOT_ID_FIELD],
                );

                if ($enabled) {
                    throw new RuntimeException('Renseignez le jeton du bot Telegram avant d’activer la MFA par Telegram.');
                }
            } else {
                $params[self::TOKEN_FIELD] = $storedToken;
                $params[self::KEY_VERSION_FIELD] = (int) ($existing[self::KEY_VERSION_FIELD] ?? 0);
                $params[self::USERNAME_FIELD] = (string) ($existing[self::USERNAME_FIELD] ?? '');
                $params[self::BOT_ID_FIELD] = (int) ($existing[self::BOT_ID_FIELD] ?? 0);

                if ($enabled && ($params[self::USERNAME_FIELD] === '' || $params[self::BOT_ID_FIELD] <= 0)) {
                    throw new RuntimeException('Le bot Telegram doit être validé à nouveau : ressaisissez son jeton.');
                }
            }
        }

        $params[self::ENABLED_FIELD] = $enabled;

        return $params;
    }

    /** @param array<string,mixed> $params @return array<string,mixed> */
    public function forEditor(array $params): array
    {
        unset($params[self::TOKEN_FIELD], $params[self::KEY_VERSION_FIELD]);

        return $params;
    }

    public function tokenFormatValid(string $token): bool
    {
        return preg_match('/\A\d{1,20}:[A-Za-z0-9_-]{20,200}\z/D', $token) === 1;
    }

    /**
     * @param array<string,mixed> $existing
     * @param array<string,mixed> $params
     */
    private function validateSubmittedToken(string $token, array $existing, array &$params): void
    {
        if (!$this->tokenFormatValid($token)) {
            throw new RuntimeException('Le jeton du bot Telegram est invalide.');
        }

        if ($this->notificationTokenMatches($token)) {
            throw new RuntimeException('Ce bot Telegram est déjà utilisé pour les notifications.');
        }

        $me = $this->coreTelegramBotClient->getMe($token);
        $result = is_array($me['result'] ?? null) ? $me['result'] : null;
        $botId = $result === null ? 0 : (int) ($result['id'] ?? 0);
        $username = $result === null ? '' : trim((string) ($result['username'] ?? ''));

        if (($me['ok'] ?? false) !== true || $botId <= 0
            || preg_match('/\A[A-Za-z0-9_]{5,32}\z/D', $username) !== 1) {
            $this->logWarning('Validation du bot Telegram impossible.', [
                'method' => 'getMe',
                'error_code' => (int) ($me['error_code'] ?? 0),
            ], 'MFA_TELEGRAM_BOT_INVALID', 'mfa');
            throw new RuntimeException('Le jeton du bot Telegram n’a pas pu être validé.');
        }

        $previousBotId = (int) ($existing[self::BOT_ID_FIELD] ?? 0);
        $dropPending = $previousBotId === 0 || $previousBotId !== $botId;
        $deleted = $this->coreTelegramBotClient->deleteWebhook($token, $dropPending);

        if (($deleted['ok'] ?? false) !== true) {
            $this->logWarning('Préparation du bot Telegram impossible.', [
                'method' => 'deleteWebhook',
                'error_code' => (int) ($deleted['error_code'] ?? 0),
            ], 'MFA_TELEGRAM_WEBHOOK_CLEAR_FAILED', 'mfa');
            throw new RuntimeException('Le bot Telegram n’a pas pu être préparé pour la relève périodique.');
        }

        $params[self::TOKEN_FIELD] = $this->coreCryptHelper->encrypt($token, self::PURPOSE);
        $params[self::KEY_VERSION_FIELD] = 1;
        $params[self::USERNAME_FIELD] = $username;
        $params[self::BOT_ID_FIELD] = $botId;

        // Un nouveau bot a sa propre file de mises à jour : l'offset de l'ancien
        // n'a plus de sens.
        if ($previousBotId > 0 && $previousBotId !== $botId) {
            $this->coreMfaTelegramStateHelper->reset(self::PROVIDER);
        }
    }

    private function notificationTokenMatches(string $token): bool
    {
        try {
            $notification = $this->coreNotificationSiteSettingsHelper->telegramBotToken();
        } catch (\Throwable) {
            return false;
        }

        return $notification !== '' && hash_equals($notification, $token);
    }

    /** @return array<string,mixed> */
    private function rootParams(): array
    {
        $configs = $this->coreExtensionsHelper->getExtensionsConfForSpaces([self::ROOT_SPACE_ID]);
        $params = $configs['plg_core'][self::ROOT_SPACE_ID]->params ?? [];

        return is_object($params) ? (array) $params : (is_array($params) ? $params : []);
    }

    private function boolValue(mixed $value): bool
    {
        return in_array($value, [true, 1, '1'], true);
    }
}
