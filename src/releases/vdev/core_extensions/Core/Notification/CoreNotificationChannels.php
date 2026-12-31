<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Notification\NotificationChannelDefinition;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;

/**
 * Canaux de notification fournis par Core.
 *
 * Les longueurs correspondent aux limites des services : Telegram accepte
 * 4 096 caractères, Slack 4 000, Discord 2 000 et ntfy 4 096. La boîte de
 * réception, l'email et le webhook générique gardent le texte complet, la
 * troncature n'ayant de sens que pour un service dont la limite est connue.
 *
 * `ui` n'a pas d'envoi externe : il désigne la notification toujours écrite
 * dans la boîte de réception. `email` est une connexion globale qui vise
 * l'adresse du compte destinataire ; seules ses préférences sont réglables.
 *
 * Le webhook générique est le seul canal intégré qui porte une permission :
 * il peut joindre une URL HTTPS quelconque, donc il reste réservé aux comptes
 * disposant de `NOTIFICATION_CHANNEL_WEBHOOK`. ntfy reste ouvert à tous, car
 * son transport applique la même garde de destination publique.
 */
final class CoreNotificationChannels
{
    public const UI = 'ui';
    public const EMAIL = 'email';
    public const TELEGRAM = 'telegram';
    public const SLACK = 'slack';
    public const DISCORD = 'discord';
    public const NTFY = 'ntfy';
    public const WEBHOOK = 'webhook';

    /** Canaux qu'un compte peut ajouter lui-même comme connexion. */
    public const USER_PROVIDERS = [
        self::TELEGRAM,
        self::SLACK,
        self::DISCORD,
        self::NTFY,
        self::WEBHOOK,
    ];

    /** @return list<NotificationChannelDefinition> */
    public static function all(): array
    {
        return [
            new NotificationChannelDefinition(
                id: self::UI,
                label: 'Interface',
                maxMessageLength: NotificationChannelDefinition::MAX_MESSAGE_LENGTH_MAX,
            ),
            new NotificationChannelDefinition(
                id: self::EMAIL,
                label: 'E-mail du compte',
                maxMessageLength: NotificationChannelDefinition::MAX_MESSAGE_LENGTH_MAX,
            ),
            new NotificationChannelDefinition(
                id: self::TELEGRAM,
                label: 'Telegram',
                maxMessageLength: 4096,
            ),
            new NotificationChannelDefinition(
                id: self::SLACK,
                label: 'Slack',
                maxMessageLength: 4000,
            ),
            new NotificationChannelDefinition(
                id: self::DISCORD,
                label: 'Discord',
                maxMessageLength: 2000,
            ),
            new NotificationChannelDefinition(
                id: self::NTFY,
                label: 'ntfy',
                maxMessageLength: 4096,
            ),
            // Le webhook reçoit le message complet : sa destination peut être
            // un service de SMS ou un simple journal, dont la limite est
            // inconnue. La borne reste celle de la colonne de notification.
            new NotificationChannelDefinition(
                id: self::WEBHOOK,
                label: 'Webhook générique',
                maxMessageLength: NotificationChannelDefinition::MAX_MESSAGE_LENGTH_MAX,
                permission: Permissions::NOTIFICATION_CHANNEL_WEBHOOK,
            ),
        ];
    }
}
