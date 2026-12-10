<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Mail;

use YTassy\Tycms\Exceptions\ApplicationException;
use RuntimeException;

/** Canal de récupération réservé à ROOT dans la configuration de Core. */
class PasswordResetMailHelper extends MailHelper
{
    private const TEMPLATE_KEY = 'plg_core__password_reset';
    private const PASSWORD = 'password_reset_mail_password';
    private const KEY_VERSION = 'password_reset_mail_key_version';

    private const CHANNEL_FIELDS = [
        'password_reset_mail_enabled' => 'mail_online',
        'password_reset_mail_domain' => 'main_host',
        'password_reset_mail_from' => 'mail_from',
        'password_reset_mail_name' => 'mail_from_name',
        'password_reset_mail_host' => 'mail_smtp_host',
        'password_reset_mail_port' => 'mail_smtp_port',
        'password_reset_mail_tls' => 'mail_smtp_secure',
        'password_reset_mail_auth' => 'mail_smtp_auth',
        'password_reset_mail_user' => 'mail_smtp_user',
        self::PASSWORD => 'mail_smtp_pass',
        self::KEY_VERSION => 'mail_smtp_pass_key_version',
    ];

    /** @return array<string, mixed>|null */
    public function enabledChannel(int $spaceId): ?array
    {
        $channel = self::channel($this->storedConfiguration($spaceId));

        return $this->app->getConf()->mailonline && ($channel['mail_online'] ?? false) ? $channel : null;
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    public function prepareConfiguration(int $spaceId, array $params): array
    {
        if (!array_key_exists('password_reset_mail_enabled', $params)) {
            return $params;
        }

        $channel = self::channel($params);
        $stored = self::channel($this->storedConfiguration($spaceId));
        $channel = $this->coreMailAdminHelper->protectSmtpPassword($channel, (string) ($params[self::PASSWORD] ?? ''), $stored);

        if ($channel['mail_online'] ?? false) {
            try {
                $this->validateEnabledChannel($channel);
            } catch (ApplicationException $exception) {
                throw new RuntimeException($exception->getMessage(), previous: $exception);
            }
        }

        // Le formulaire réaffiche un champ vide, quelle que soit la configuration.
        $params[self::PASSWORD] = $channel['mail_smtp_pass'];
        $params[self::KEY_VERSION] = $channel['mail_smtp_pass_key_version'];

        return $params;
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    public function configurationForEditor(array $params): array
    {
        unset($params[self::PASSWORD], $params[self::KEY_VERSION]);

        return $params;
    }

    /** @param array<string, mixed> $channel */
    public function sendLink(int $spaceId, string $recipient, array $channel, string $path, string $locale): bool
    {
        // Le domaine et le transport viennent du canal ROOT, le contenu du
        // modèle de l'espace principal, dont la surcharge est aussi réservée
        // à ROOT. Un espace administré localement ne prépare donc rien ici.
        $url = $this->siteUrlForMainHost((string) $channel['main_host']) . $path;
        $message = $this->coreEmailTemplateHelper->prepare(
            self::TEMPLATE_KEY, $spaceId, $locale, ['reset_url' => $url],
        );

        // Utiliser directement le HTML validé, sans appliquer l'habillage
        // ordinaire du Space qui peut être administré avec des droits délégués.
        return $this->sendHtmlWithParams($recipient, $message['subject'], $message['bodyHtml'], $channel, logContext: [
            'space_id' => $spaceId,
            'kind' => MailLogHelper::KIND_TEMPLATE,
            'template_key' => self::TEMPLATE_KEY,
            'locale' => $message['locale'],
            'secrets' => [$url],
        ]);
    }

    /** @param array<string, mixed> $channel */
    private function validateEnabledChannel(array $channel): void
    {
        // Seul le transport est validé ici : le contenu du modèle est contrôlé
        // par son propre éditeur, réservé à ROOT.
        $this->siteUrlForMainHost((string) ($channel['main_host'] ?? ''));
        if (filter_var($channel['mail_from'] ?? '', FILTER_VALIDATE_EMAIL) === false
            || trim((string) ($channel['mail_smtp_host'] ?? '')) === '') {
            throw new ApplicationException('Renseignez l’expéditeur et le serveur SMTP du canal de récupération.');
        }
        if (($channel['mail_smtp_auth'] ?? true)
            && (trim((string) ($channel['mail_smtp_user'] ?? '')) === '' || $channel['mail_smtp_pass'] === '')) {
            throw new ApplicationException('Renseignez le compte et le mot de passe SMTP du canal de récupération.');
        }
    }

    /** @return array<string, mixed> */
    private function storedConfiguration(int $spaceId): array
    {
        $configs = $this->coreExtensionsHelper->getExtensionsConfForSpaces([$spaceId]);

        return (array) ($configs['plg_core'][$spaceId]->params ?? []);
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    private static function channel(array $params): array
    {
        $channel = [];
        foreach (self::CHANNEL_FIELDS as $field => $name) {
            if (array_key_exists($field, $params)) {
                $channel[$name] = $params[$field];
            }
        }

        return $channel;
    }
}
