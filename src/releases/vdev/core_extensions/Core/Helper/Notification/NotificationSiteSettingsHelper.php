<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Notification;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreAdditionalHelpers;

/**
 * Réglages d'installation des notifications.
 *
 * Le jeton du bot Telegram de site appartient à l'installation, pas à un
 * compte : il vit dans la configuration de `plg_core` du Space racine, chiffré
 * avec `CryptHelper`, et n'est rendu qu'à l'administrateur de ce Space. Les
 * Spaces descendants ne le lisent ni ne le modifient.
 *
 * Un jeton personnel reste dans `user_notification_channels.secret`. Ce helper
 * ne gère que le mode « site » partagé.
 */
final class NotificationSiteSettingsHelper extends BaseHelper
{
    use TraitCoreAdditionalHelpers;

    /** Champ de configuration du bot de site. */
    public const TELEGRAM_FIELD = 'notification_telegram_bot_token';

    /** Version de clé du jeton, pour chiffrer un ancien jeton en clair. */
    public const TELEGRAM_KEY_VERSION_FIELD = 'notification_telegram_bot_token_key_version';

    /** Usage stable de chiffrement ; ne jamais le changer sans migration. */
    public const TELEGRAM_PURPOSE = 'notification:telegram:site:v1';

    /** Le Space racine porte les réglages d'installation. */
    public const ROOT_SPACE_ID = 1;

    /**
     * Jeton du bot de site, déchiffré.
     *
     * @throws \RuntimeException Jeton absent ou illisible.
     */
    public function telegramBotToken(): string
    {
        $params = $this->plgCoreParams(self::ROOT_SPACE_ID);
        $encrypted = (string) ($params[self::TELEGRAM_FIELD] ?? '');

        if ($encrypted === '') {
            return '';
        }

        return $this->coreCryptHelper->decrypt($encrypted, self::TELEGRAM_PURPOSE);
    }

    /**
     * Prépare le champ secret avant l'enregistrement de la configuration.
     *
     * Un champ vide conserve le jeton enregistré. Un jeton existant encore en
     * clair est chiffré au passage, sans changer sa valeur.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function prepareTelegramBotToken(array $params): array
    {
        $submitted = trim((string) ($params[self::TELEGRAM_FIELD] ?? ''));
        $existing = $this->plgCoreParams(self::ROOT_SPACE_ID);
        $stored = (string) ($existing[self::TELEGRAM_FIELD] ?? '');
        $version = (int) ($existing[self::TELEGRAM_KEY_VERSION_FIELD] ?? 0);

        if ($submitted !== '') {
            $params[self::TELEGRAM_FIELD] = $this->coreCryptHelper->encrypt(
                $submitted,
                self::TELEGRAM_PURPOSE,
            );
            $params[self::TELEGRAM_KEY_VERSION_FIELD] = 1;

            return $params;
        }

        if ($stored === '') {
            unset($params[self::TELEGRAM_FIELD], $params[self::TELEGRAM_KEY_VERSION_FIELD]);

            return $params;
        }

        // Une valeur existante est conservée, jamais réaffichée en clair.
        $params[self::TELEGRAM_FIELD] = $version === 0
            ? $this->coreCryptHelper->encrypt($stored, self::TELEGRAM_PURPOSE)
            : $stored;
        $params[self::TELEGRAM_KEY_VERSION_FIELD] = 1;

        return $params;
    }

    /**
     * Retire le jeton de la configuration envoyée à l'éditeur.
     *
     * Le formulaire réaffiche un champ vide : un enregistrement sans nouvelle
     * saisie conserve la valeur stockée.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function telegramBotTokenForEditor(array $params): array
    {
        unset($params[self::TELEGRAM_FIELD], $params[self::TELEGRAM_KEY_VERSION_FIELD]);

        return $params;
    }

    /** @return array<string, mixed> */
    private function plgCoreParams(int $spaceId): array
    {
        $configs = $this->coreExtensionsHelper->getExtensionsConfForSpaces([$spaceId]);

        return (array) ($configs['plg_core'][$spaceId]->params ?? []);
    }
}
