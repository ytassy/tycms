<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification;

use InvalidArgumentException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Notification\INotificationSender;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Notification\NotificationChannelField;

/**
 * Déclaration d'un type de canal de notification.
 *
 * Le type porte son identité, sa longueur de message, sa permission et, pour un
 * canal d'extension, la classe qui réalise l'envoi. Core résout lui-même les
 * canaux intégrés : `ui` n'a pas d'envoi externe, `email` passe par `MailHelper`,
 * Telegram, Slack, Discord, ntfy et le webhook générique par le transport Core.
 *
 * `permission = null` signifie que le canal est ouvert à tous les comptes. Une
 * permission est un nom complet du catalogue ACL, par exemple
 * `plg_webhook__USE_NOTIF_WEBHOOK_CHANNEL`. Elle n'est pas vérifiée contre le
 * catalogue à l'enregistrement : une faute de frappe rend le canal inutilisable.
 *
 * Le formulaire de configuration d'une connexion d'extension reste porté par
 * l'extension : le registre ne décrit ni les champs, ni les secrets.
 */
final class NotificationChannelDefinition
{
    /** Identifiant stable, aligné sur la colonne `channel` (varchar(32)). */
    public const ID_PATTERN = '/\A[a-z][a-z0-9_]{0,31}\z/';

    /** Nom complet d'une permission ACL : `<extension>__<PERMISSION>`. */
    public const PERMISSION_PATTERN = '/\A[a-z][a-z0-9_]*__[A-Za-z][A-Za-z0-9_]*\z/';

    public const MAX_MESSAGE_LENGTH_MIN = 1;
    public const MAX_MESSAGE_LENGTH_MAX = 65535;

    public const LABEL_MAX_LENGTH = 100;

    /**
     * Canaux intégrés. Leurs identifiants sont réservés à Core : une extension
     * ne peut pas revendiquer `email`, `webhook` ou `ntfy` et changer leur
     * permission ou leur transport.
     */
    public const BUILT_IN_IDS = ['ui', 'email', 'telegram', 'slack', 'discord', 'ntfy', 'webhook'];

    public readonly string $id;

    public readonly string $label;

    public readonly int $maxMessageLength;

    public readonly ?string $permission;

    /**
     * Classe d'envoi d'un canal d'extension, instanciée sans argument.
     *
     * @var class-string<INotificationSender>|null
     */
    public readonly ?string $senderClass;

    /**
     * Champs de configuration d'une connexion, rendus par le formulaire Core.
     *
     * @var list<NotificationChannelField>
     */
    public readonly array $configFields;

    /**
     * Validation facultative de la configuration complète.
     *
     * @var (\Closure(array<string, mixed>, array<string, string>): void)|null
     */
    public readonly ?\Closure $validator;

    /**
     * @param list<NotificationChannelField> $configFields
     * @param callable(array<string, mixed>, array<string, string>): void|null $validator
     */
    public function __construct(
        string $id,
        string $label,
        int $maxMessageLength,
        ?string $permission = null,
        ?string $senderClass = null,
        array $configFields = [],
        ?callable $validator = null,
    ) {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Identifiant de canal invalide : "%s". Format attendu : minuscules, chiffres et tirets bas, 32 caractères maximum.',
                $id,
            ));
        }

        $label = trim($label);
        if ($label === '' || mb_strlen($label) > self::LABEL_MAX_LENGTH) {
            throw new InvalidArgumentException(sprintf(
                'Libellé invalide pour le canal "%s".',
                $id,
            ));
        }

        if ($maxMessageLength < self::MAX_MESSAGE_LENGTH_MIN
            || $maxMessageLength > self::MAX_MESSAGE_LENGTH_MAX) {
            throw new InvalidArgumentException(sprintf(
                'Longueur maximale hors limites pour le canal "%s" (%d-%d).',
                $id,
                self::MAX_MESSAGE_LENGTH_MIN,
                self::MAX_MESSAGE_LENGTH_MAX,
            ));
        }

        if ($permission !== null) {
            $permission = trim($permission);

            if (preg_match(self::PERMISSION_PATTERN, $permission) !== 1) {
                throw new InvalidArgumentException(sprintf(
                    'Permission invalide pour le canal "%s" : "%s".',
                    $id,
                    $permission,
                ));
            }
        }

        // Un canal fourni par une extension doit dire comment envoyer : sans
        // classe, la livraison ne pourrait être que « canal introuvable ».
        if (!in_array($id, self::BUILT_IN_IDS, true)) {
            if ($senderClass === null || $senderClass === '') {
                throw new InvalidArgumentException(sprintf(
                    'Le canal "%s" doit déclarer une classe d\'envoi.',
                    $id,
                ));
            }

            if (!class_exists($senderClass) || !is_subclass_of($senderClass, INotificationSender::class)) {
                throw new InvalidArgumentException(sprintf(
                    'La classe d\'envoi du canal "%s" doit implémenter %s.',
                    $id,
                    INotificationSender::class,
                ));
            }
        } elseif ($senderClass !== null) {
            throw new InvalidArgumentException(sprintf(
                'Le canal intégré "%s" ne peut pas déclarer de classe d\'envoi.',
                $id,
            ));
        }

        // Un canal intégré garde son formulaire dans le code de Core. Le
        // formulaire déclaratif sert aux canaux fournis par les extensions.
        if (in_array($id, self::BUILT_IN_IDS, true)
            && ($configFields !== [] || $validator !== null)) {
            throw new InvalidArgumentException(sprintf(
                'Le canal intégré "%s" ne déclare pas de formulaire de connexion.',
                $id,
            ));
        }

        $fields = [];
        foreach ($configFields as $field) {
            if (!$field instanceof NotificationChannelField) {
                throw new InvalidArgumentException(sprintf(
                    'Champ de configuration invalide pour le canal "%s".',
                    $id,
                ));
            }

            if (isset($fields[$field->name])) {
                throw new InvalidArgumentException(sprintf(
                    'Le champ "%s" est déclaré deux fois pour le canal "%s".',
                    $field->name,
                    $id,
                ));
            }

            $fields[$field->name] = $field;
        }

        $this->id = $id;
        $this->label = $label;
        $this->maxMessageLength = $maxMessageLength;
        $this->permission = $permission;
        $this->senderClass = $senderClass;
        $this->configFields = array_values($fields);
        $this->validator = $validator === null ? null : \Closure::fromCallable($validator);
    }

    /** Un canal ouvert à tous n'a pas de permission. */
    public function isOpenToEveryone(): bool
    {
        return $this->permission === null;
    }
}
