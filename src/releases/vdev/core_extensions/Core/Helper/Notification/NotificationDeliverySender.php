<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Notification;

use Throwable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Notification\CoreNotificationChannels;
use YTassy\Tycms\CoreExts\Core\Notification\NotificationChannelDefinition;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\DiscordChannel;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\NotificationException;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\SlackChannel;
use YTassy\Tycms\CoreExts\Core\Notification\Transport\TelegramChannel;

/**
 * Envoi d'une notification par un canal, sans gérer les statuts.
 *
 * Le handler de livraison et le test d'envoi partagent ce service : le premier
 * persiste le résultat dans `notification_deliveries`, le second ne fait que
 * répondre à l'utilisateur. Aucune donnée de message ni aucun secret n'est
 * journalisé ici ; seuls des codes stables remontent.
 *
 * Le compte est toujours celui de la notification : un identifiant de
 * connexion fourni par un client ne peut pas viser la connexion d'un autre
 * compte, car la propriété est revérifiée avant tout envoi.
 */
final class NotificationDeliverySender extends BaseHelper
{
    /** Champ chiffré du bot Telegram d'installation, dans le Space racine. */
    public const TELEGRAM_SITE_FIELD = 'notification_telegram_bot_token';

    public const TELEGRAM_SITE_PURPOSE = 'notification:telegram:site:v1';

    /** Le Space racine porte les réglages d'installation. */
    public const ROOT_SPACE_ID = 1;

    /** Statuts internes d'un envoi, avant écriture de la livraison. */
    public const RESULT_SENT = 'sent';
    public const RESULT_SKIPPED = 'skipped';
    public const RESULT_FAILED = 'failed';

    /**
     * Envoie une notification par une connexion précise.
     *
     * @param string      $provider     Identifiant du type de canal.
     * @param int         $channelId    Ligne de `user_notification_channels`.
     * @param string      $title        Titre déjà rendu.
     * @param string      $body         Corps déjà rendu, texte brut.
     * @param string|null $urlPath      Chemin interne figé à l'émission.
     * @param string|null $eventType    Type d'événement, pour revérifier la préférence.
     * @param bool|null   $isActor      Vrai si le destinataire est l'acteur ; null pour ne pas revérifier.
     * @param bool        $test         Ignore l'état de la connexion et les préférences.
     *
     * @return array{status:'sent'|'skipped'|'failed', code:string, http_status?:int}
     */
    public function send(
        int $userId,
        int $spaceId,
        string $provider,
        int $channelId,
        string $title,
        string $body,
        ?string $urlPath = null,
        ?string $eventType = null,
        ?bool $isActor = null,
        bool $test = false,
        ?int $jobId = null,
    ): array {
        $definition = $this->coreNotificationChannelRegistry->get($provider);

        if ($definition === null) {
            return self::skipped('channel_unavailable');
        }

        $connection = $this->coreNotificationConnectionHelper->find($channelId);

        if ($connection === null) {
            return self::skipped('channel_deleted');
        }

        // Un canal global n'appartient à personne ; une connexion personnelle
        // doit appartenir au destinataire de la notification.
        if ($connection->user_id !== null && (int) $connection->user_id !== $userId) {
            return self::skipped('channel_unavailable');
        }

        if (!$test && !(bool) $connection->enabled) {
            return self::skipped('channel_disabled');
        }

        $user = $this->coreUserHelper->getUser($userId);

        if ($user === null
            || (bool) $user->blocked
            || ($user->type ?? 'user') === 'service') {
            return self::skipped('user_unavailable');
        }

        // Revérifier la préférence au dernier moment : un réglage désactivé
        // entre le fan-out et l'exécution ne doit pas produire d'envoi.
        if (!$test && $eventType !== null && $isActor !== null
            && !$this->coreNotificationPreferenceHelper->isEnabledFor(
                $userId,
                $eventType,
                $provider,
                $channelId,
                $isActor,
            )) {
            return self::skipped('preference_disabled');
        }

        $message = $this->truncate($title, $body, $definition);
        $result = $this->dispatch(
            $definition,
            $connection,
            $userId,
            $spaceId,
            $user,
            $title,
            $message,
            $urlPath,
            $jobId,
        );

        if ($result['status'] === self::RESULT_SENT) {
            $this->coreNotificationConnectionHelper->markVerified($channelId);
        } elseif ($result['status'] === self::RESULT_FAILED) {
            $this->coreNotificationConnectionHelper->markError($channelId, $result['code']);
        }

        return $result;
    }

    /**
     * @return array{status:'sent'|'skipped'|'failed', code:string, http_status?:int}
     */
    private function dispatch(
        NotificationChannelDefinition $definition,
        object $connection,
        int $userId,
        int $spaceId,
        object $user,
        string $title,
        string $message,
        ?string $urlPath,
        ?int $jobId,
    ): array {
        return match ($definition->id) {
            CoreNotificationChannels::UI => self::skipped('ui_not_delivered'),
            CoreNotificationChannels::EMAIL => $this->sendEmail(
                $userId, $spaceId, $user, $title, $message, $urlPath, $jobId,
            ),
            CoreNotificationChannels::TELEGRAM => $this->sendTelegram($connection, $title, $message),
            CoreNotificationChannels::SLACK => $this->sendWebhook(connection: $connection, title: $title, message: $message, discord: false),
            CoreNotificationChannels::DISCORD => $this->sendWebhook(connection: $connection, title: $title, message: $message, discord: true),
            default => $this->sendExtension($definition, $connection, $title, $message),
        };
    }

    /**
     * @return array{status:'sent'|'skipped'|'failed', code:string}
     */
    private function sendEmail(
        int $userId,
        int $spaceId,
        object $user,
        string $title,
        string $message,
        ?string $urlPath,
        ?int $jobId,
    ): array {
        $email = trim((string) ($user->email ?? ''));

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return self::skipped('user_email_missing');
        }

        $space = $this->coreSpaceHelper->getSpace($spaceId);

        if ($space === null) {
            return self::failed('space_unavailable');
        }

        // Le sujet du modèle est mono-ligne : un titre d'événement ne doit pas
        // pouvoir injecter un en-tête.
        $subject = trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $title));

        if ($subject === '') {
            $subject = 'Notification';
        }

        try {
            $sent = $this->coreMailHelper->sendTemplate(
                key: 'plg_core__notification',
                to: $email,
                values: [
                    'space_title' => $space->title,
                    'title' => $subject,
                    'body' => $message,
                    'url' => $this->absoluteUrl($space, $urlPath),
                ],
                sourceSpace: $space,
                locale: $this->coreSpaceLanguageHelper->getDefaultLocale($spaceId),
                jobId: $jobId,
                userId: $userId,
            );
        } catch (Throwable $exception) {
            // `MailHelper` journalise déjà la tentative et l'erreur SMTP dans
            // `mail_logs` ; le handler ajoute seulement son code de livraison.
            $this->logException($exception);

            return self::failed('mail_error');
        }

        return $sent ? self::sent() : self::skipped('smtp_disabled');
    }

    /**
     * @return array{status:'sent'|'skipped'|'failed', code:string, http_status?:int}
     */
    private function sendTelegram(object $connection, string $title, string $message): array
    {
        $config = $this->coreNotificationConnectionHelper->config($connection);
        $chatId = (string) ($config['chat_id'] ?? '');
        $mode = (string) ($config['auth_mode'] ?? NotificationConnectionHelper::TELEGRAM_AUTH_SITE);

        if ($chatId === '') {
            return self::failed('invalid_config');
        }

        try {
            $token = $mode === NotificationConnectionHelper::TELEGRAM_AUTH_SITE
                ? $this->siteTelegramToken()
                : $this->coreNotificationConnectionHelper->decryptSecret($connection);
        } catch (Throwable $exception) {
            $this->logWarning(
                'Le secret d’une connexion de notification est illisible.',
                ['channel' => CoreNotificationChannels::TELEGRAM],
                'NOTIFICATION_CHANNEL_SECRET_INVALID',
                'notification',
            );
            $this->logException($exception);

            return self::failed('secret_invalid');
        }

        if ($token === '') {
            return self::failed('site_bot_unavailable');
        }

        return $this->runTransport(
            static fn (): mixed => (new TelegramChannel($token, $chatId))->send($title, $message),
        );
    }

    /**
     * @return array{status:'sent'|'skipped'|'failed', code:string, http_status?:int}
     */
    private function sendWebhook(object $connection, string $title, string $message, bool $discord): array
    {
        try {
            $webhook = $this->coreNotificationConnectionHelper->decryptSecret($connection);
        } catch (Throwable $exception) {
            $this->logWarning(
                'Le secret d’une connexion de notification est illisible.',
                ['channel' => $discord ? CoreNotificationChannels::DISCORD : CoreNotificationChannels::SLACK],
                'NOTIFICATION_CHANNEL_SECRET_INVALID',
                'notification',
            );
            $this->logException($exception);

            return self::failed('secret_invalid');
        }

        if ($webhook === '') {
            return self::failed('invalid_config');
        }

        return $this->runTransport(
            static fn (): mixed => $discord
                ? (new DiscordChannel($webhook))->send($title, $message)
                : (new SlackChannel($webhook))->send($title, $message),
        );
    }

    /**
     * @return array{status:'sent'|'skipped'|'failed', code:string, http_status?:int}
     */
    private function sendExtension(
        NotificationChannelDefinition $definition,
        object $connection,
        string $title,
        string $message,
    ): array {
        $senderClass = $definition->senderClass;

        if ($senderClass === null) {
            return self::skipped('channel_unavailable');
        }

        try {
            $secret = $this->coreNotificationConnectionHelper->decryptSecret($connection);
            $sender = new $senderClass();
            $sender->send(
                $title,
                $message,
                $this->coreNotificationConnectionHelper->config($connection),
                $this->decodeSecrets($secret),
            );
        } catch (NotificationException $exception) {
            return $this->httpFailure($exception);
        } catch (Throwable $exception) {
            $this->logException($exception);

            return self::failed('send_failed');
        }

        return self::sent();
    }

    /**
     * Les secrets d'un canal d'extension sont un objet JSON chiffré.
     *
     * Un ancien secret scalaire reste accepté sous la clé `secret` pour ne pas
     * casser une connexion créée avant le formulaire déclaratif.
     *
     * @return array<string, string>
     */
    private function decodeSecrets(string $decrypted): array
    {
        if ($decrypted === '') {
            return [];
        }

        $decoded = json_decode($decrypted, true);

        if (!is_array($decoded)) {
            return ['secret' => $decrypted];
        }

        $secrets = [];
        foreach ($decoded as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $secrets[$name] = $value;
            }
        }

        return $secrets;
    }

    /**
     * @param callable(): mixed $callback
     * @return array{status:'sent'|'skipped'|'failed', code:string, http_status?:int}
     */
    private function runTransport(callable $callback): array
    {
        try {
            $callback();
        } catch (NotificationException $exception) {
            return $this->httpFailure($exception);
        } catch (\InvalidArgumentException $exception) {
            $this->logException($exception);

            return self::failed('invalid_config');
        } catch (Throwable $exception) {
            $this->logException($exception);

            return self::failed('send_failed');
        }

        return self::sent();
    }

    /**
     * @return array{status:'failed', code:string, http_status?:int}
     */
    private function httpFailure(NotificationException $exception): array
    {
        $result = self::failed('http_error');

        if ($exception->httpStatus > 0) {
            $result['http_status'] = $exception->httpStatus;
        }

        return $result;
    }

    /** Jeton du bot d'installation, lu dans le Space racine. */
    private function siteTelegramToken(): string
    {
        return $this->coreNotificationSiteSettingsHelper->telegramBotToken();
    }

    /** Trunque le corps à la longueur du canal, titre compris. */
    private function truncate(string $title, string $body, NotificationChannelDefinition $definition): string
    {
        $remaining = max(1, $definition->maxMessageLength - mb_strlen($title) - 2);

        return mb_substr($body, 0, $remaining, 'UTF-8');
    }

    /**
     * Lien absolu pour l'email, à partir du chemin interne figé à l'émission.
     *
     * Un chemin absent ou douteux retombe sur la racine du site : un email ne
     * doit jamais porter une URL fournie par un contenu non fiable.
     */
    private function absoluteUrl(object $space, ?string $urlPath): string
    {
        $siteUrl = $this->coreMailHelper->siteUrlForEmail($space);

        if ($urlPath !== null
            && str_starts_with($urlPath, '/')
            && !str_contains($urlPath, '//')
            && !str_contains($urlPath, '\\')
            && preg_match('/[\x00-\x20]/', $urlPath) !== 1) {
            $candidate = $siteUrl . $urlPath;

            if (filter_var($candidate, FILTER_VALIDATE_URL) !== false) {
                return $candidate;
            }
        }

        return $siteUrl;
    }

    /** @return array{status:'sent', code:string} */
    private static function sent(): array
    {
        return ['status' => self::RESULT_SENT, 'code' => 'sent'];
    }

    /** @return array{status:'skipped', code:string} */
    private static function skipped(string $code): array
    {
        return ['status' => self::RESULT_SKIPPED, 'code' => $code];
    }

    /** @return array{status:'failed', code:string} */
    private static function failed(string $code): array
    {
        return ['status' => self::RESULT_FAILED, 'code' => $code];
    }
}
