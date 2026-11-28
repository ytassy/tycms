<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification;

/**
 * Canaux de notification fournis par Core.
 *
 * Les longueurs correspondent aux limites des services : Telegram accepte
 * 4 096 caractères, Slack 4 000 et Discord 2 000. La boîte de réception et
 * l'email gardent le texte complet, la troncature n'ayant de sens que pour un
 * service distant.
 *
 * Aucun canal intégré ne porte de permission : tous les comptes peuvent les
 * utiliser. `ui` n'a pas d'envoi externe : il désigne la notification toujours
 * écrite dans la boîte de réception. `email` est une connexion globale qui vise
 * l'adresse du compte destinataire ; seules ses préférences sont réglables.
 */
final class CoreNotificationChannels
{
    public const UI = 'ui';
    public const EMAIL = 'email';
    public const TELEGRAM = 'telegram';
    public const SLACK = 'slack';
    public const DISCORD = 'discord';

    /** Canaux qu'un compte peut ajouter lui-même comme connexion. */
    public const USER_PROVIDERS = [self::TELEGRAM, self::SLACK, self::DISCORD];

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
        ];
    }
}
