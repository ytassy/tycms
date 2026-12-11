<?php

namespace YTassy\Tycms\CoreExts\Core\Helper\Config;

use RuntimeException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationSiteSettingsHelper;
use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreAdditionalHelpers;
use YTassy\Tycms\Exceptions\AccessDeniedException;

/** Règles de configuration propres au plugin Core, hors du workflow générique. */
final class ConfigurationHelper extends BaseHelper
{
    use TraitCoreAdditionalHelpers;

    private const HLS_FIELDS = ['video_hls_libraries', 'video_hls_password', 'video_hls_password_encrypted'];

    /** Réglage d'installation du captcha, réservé au Space racine. */
    private const CAPTCHA_FIELDS = ['captcha_pow_difficulty'];

    /** Champs du bot Telegram de site, réservés au Space racine. */
    private const TELEGRAM_FIELDS = [
        NotificationSiteSettingsHelper::TELEGRAM_FIELD,
        NotificationSiteSettingsHelper::TELEGRAM_KEY_VERSION_FIELD,
    ];

    public function hiddenSections(int $spaceId): array
    {
        $hidden = [];

        // Le jeton du bot de site est un réglage d'installation : il n'apparaît
        // que dans la configuration du Space racine, jamais dans un descendant.
        if (!$this->canManageHls($spaceId)) $hidden[] = 'hls';
        if (!$this->canManageCaptcha($spaceId)) $hidden[] = 'captcha';
        if (!$this->canManageSiteNotifications($spaceId)) $hidden[] = 'notifications_telegram';

        return $hidden;
    }

    public function assertSubmissionAllowed(int $spaceId, object $params): void
    {
        // Le formulaire masqué côté navigateur ne suffit pas à protéger l'API.
        if (!$this->canManageHls($spaceId)) {
            foreach (self::HLS_FIELDS as $field) {
                if (property_exists($params, $field)) throw new AccessDeniedException();
            }
        }

        if (!$this->canManageSiteNotifications($spaceId)) {
            foreach (self::TELEGRAM_FIELDS as $field) {
                if (property_exists($params, $field)) throw new AccessDeniedException();
            }
        }

        if (!$this->canManageCaptcha($spaceId)) {
            foreach (self::CAPTCHA_FIELDS as $field) {
                if (property_exists($params, $field)) throw new AccessDeniedException();
            }
        }
    }

    public function prepareForStorage(int $spaceId, array $params): array
    {
        if (!$this->canManageCaptcha($spaceId)) {
            foreach (self::CAPTCHA_FIELDS as $field) unset($params[$field]);
        }

        // Le dossier public doit exister et rester hors des médias avant d'être
        // enregistré. Le normaliser ici évite qu'une valeur équivalente avec
        // des slashs superflus soit stockée telle quelle.
        $customJsDirectory = $params['custom_js_directory'] ?? '';
        if (!is_string($customJsDirectory)) {
            throw new RuntimeException('Le dossier de scripts personnalisés est invalide.');
        }
        $params['custom_js_directory'] = $this->coreCustomScriptsHelper->validateDirectory($customJsDirectory);

        $params = $this->coreShortCodeHelper->prepareConfiguration($spaceId, $params);
        $params = $this->corePasswordResetMailHelper->prepareConfiguration($spaceId, $params);
        $params = $this->coreSmsConfigHelper->prepareForStorage($spaceId, $params);

        if ($this->canManageHls($spaceId)) {
            $params = $this->coreSecureVideoHelper->prepareConfiguration($spaceId, $params);
        } else {
            // Une modification des autres réglages conserve les champs HLS existants.
            foreach (self::HLS_FIELDS as $field) unset($params[$field]);
            $existing = $this->coreExtensionsHelper->getExtensionsConfForSpaces([$spaceId])['plg_core'][$spaceId] ?? null;
            $stored = (array) ($existing?->params ?? []);
            foreach (self::HLS_FIELDS as $field) {
                if (array_key_exists($field, $stored)) $params[$field] = $stored[$field];
            }
        }

        if ($this->canManageSiteNotifications($spaceId)) {
            return $this->coreNotificationSiteSettingsHelper->prepareTelegramBotToken($params);
        }

        // Aucun Space descendant ne stocke le jeton d'installation.
        foreach (self::TELEGRAM_FIELDS as $field) unset($params[$field]);

        return $params;
    }

    public function prepareForEditor(int $spaceId, array $params): array
    {
        if (!$this->canManageCaptcha($spaceId)) {
            foreach (self::CAPTCHA_FIELDS as $field) unset($params[$field]);
        }

        $params = $this->coreShortCodeHelper->configurationForEditor($spaceId, $params);
        $params = $this->corePasswordResetMailHelper->configurationForEditor($params);
        $params = $this->coreSmsConfigHelper->configurationForEditor($params);

        if ($this->canManageHls($spaceId)) {
            $params = $this->coreSecureVideoHelper->configurationForEditor($spaceId, $params);
        } else {
            foreach (self::HLS_FIELDS as $field) unset($params[$field]);
        }

        if ($this->canManageSiteNotifications($spaceId)) {
            return $this->coreNotificationSiteSettingsHelper->telegramBotTokenForEditor($params);
        }

        foreach (self::TELEGRAM_FIELDS as $field) unset($params[$field]);

        return $params;
    }

    private function canManageCaptcha(int $spaceId): bool
    {
        return $spaceId === 1;
    }

    private function canManageHls(int $spaceId): bool
    {
        return $this->coreAclHelper->hasGlobalPermission(Permissions::SPACE_ADMIN, $spaceId);
    }

    /** Seul le Space racine porte le réglage d'installation du bot de site. */
    private function canManageSiteNotifications(int $spaceId): bool
    {
        return $spaceId === NotificationSiteSettingsHelper::ROOT_SPACE_ID;
    }
}
