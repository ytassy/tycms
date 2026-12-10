<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Notification;

use Throwable;
use YTassy\Tycms\CoreExts\Core\Event\EventDefinition;
use YTassy\Tycms\CoreExts\Core\Event\EventDefinitionRegistry;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Notification\CoreNotificationChannels;
use YTassy\Tycms\CoreExts\Core\Notification\NotificationChannelDefinition;
use YTassy\Tycms\DB\FormatIn;
use YTassy\Tycms\Response\ExceptionResponse;

/**
 * Préférences de notification par événement et par canal.
 *
 * Une préférence vise une ligne de `user_notification_channels`, pas seulement
 * un type : deux webhooks Discord d'un même compte sont réglés séparément.
 * Aucune préférence n'est enregistrée pour `ui`, qui est toujours écrit dans la
 * boîte de réception.
 *
 * Sans ligne, un canal externe (email compris) est **désactivé** et, s'il est
 * activé, n'envoie que les actions des autres. L'utilisateur doit donc activer
 * explicitement un canal pour un type d'événement : c'est l'opt-in de l'email
 * et des canaux externes. Une ligne identique aux valeurs par défaut est
 * supprimée plutôt que conservée, pour ne pas gonfler la table.
 *
 * La permission d'un canal est vérifiée ici, au moment où l'utilisateur
 * configure ses préférences, jamais à l'émission ni à la livraison. Le chargement
 * des préférences purge les canaux devenus interdits : c'est un nettoyage de
 * sécurité, pas un simple masquage.
 */
final class NotificationPreferenceHelper extends BaseHelper
{
    /** Valeurs par défaut d'un canal externe sans ligne enregistrée. */
    public const DEFAULT_ENABLED = false;
    public const DEFAULT_INCLUDE_SELF = false;
    public const DEFAULT_INCLUDE_OTHERS = true;

    /** Borne défensive d'une sauvegarde de matrice. */
    public const MAX_ROWS = 1000;

    /**
     * Valeurs par défaut d'un canal sans ligne enregistrée.
     *
     * L'interface est active par défaut : c'est le comportement historique de
     * la cloche. Les canaux externes, email compris, restent désactivés pour
     * que l'utilisateur choisisse explicitement ses envois.
     *
     * @return array{enabled:bool, include_self:bool, include_others:bool}
     */
    public static function defaultsFor(string $channel): array
    {
        if ($channel === CoreNotificationChannels::UI) {
            return ['enabled' => true, 'include_self' => true, 'include_others' => true];
        }

        return [
            'enabled' => self::DEFAULT_ENABLED,
            'include_self' => self::DEFAULT_INCLUDE_SELF,
            'include_others' => self::DEFAULT_INCLUDE_OTHERS,
        ];
    }

    /**
     * Matrice des préférences d'un compte.
     *
     * Le chargement exécute d'abord la purge des canaux interdits : si elle
     * échoue, l'exception remonte et l'écran n'affiche pas un canal qui aurait
     * dû disparaître.
     *
     * @return array{events:list<array<string,mixed>>, channels:list<array<string,mixed>>, preferences:list<array<string,mixed>>, core_providers:list<array<string,mixed>>, extension_providers:list<array<string,mixed>>}
     */
    public function matrix(int $userId): array
    {
        $this->purgeForbiddenChannels($userId);

        $events = [];
        foreach ($this->definitions()->all() as $definition) {
            if (!$definition->notifiable) {
                continue;
            }

            $events[] = [
                'id' => $definition->id,
                'label' => $definition->label,
                'description' => $definition->description,
                'ui_group' => $definition->uiPreferencesGroup
                    ?? ($definition->category === EventDefinition::CATEGORY_TECHNICAL ? 'Technique' : 'Autres'),
                'category' => $definition->category,
                'severity' => $definition->severity,
            ];
        }

        $channels = $this->channelsForUser($userId);
        $preferences = $this->effectiveRows($userId, array_column($events, 'id'), $channels);

        return [
            'events' => $events,
            'channels' => $channels,
            'preferences' => $preferences,
            'core_providers' => $this->coreProviders($userId),
            'extension_providers' => $this->extensionProviders($userId),
        ];
    }

    /**
     * Enregistre la matrice complète envoyée par l'écran.
     *
     * Les lignes identiques aux valeurs par défaut sont supprimées. Chaque
     * couple canal/connexion est recontrôlé contre la liste réelle du compte :
     * un identifiant fourni par le client ne peut pas viser la connexion d'un
     * autre utilisateur.
     *
     * @param list<object|array<string,mixed>> $rows
     */
    public function save(int $userId, array $rows): void
    {
        if ($rows === [] || count($rows) > self::MAX_ROWS) {
            ExceptionResponse::throwWarning('Les préférences de notification sont invalides.');
        }

        $channels = $this->channelsForUser($userId);

        // Table d'appartenance : identifiant de connexion => fournisseur.
        $allowed = [];
        foreach ($channels as $channel) {
            if ($channel['adjustable']) {
                $allowed[(int) $channel['id']] = (string) $channel['provider'];
            }
        }

        foreach ($rows as $row) {
            $data = is_object($row) ? get_object_vars($row) : (array) $row;

            if (!is_string($data['event_type'] ?? null)
                || !is_string($data['channel'] ?? null)
                || !is_int($data['channel_id'] ?? null)
                || !is_bool($data['enabled'] ?? null)
                || !is_bool($data['include_self'] ?? null)
                || !is_bool($data['include_others'] ?? null)) {
                ExceptionResponse::throwWarning('Les préférences de notification sont invalides.');
            }

            $eventType = $data['event_type'];
            $provider = $data['channel'];
            $channelId = $data['channel_id'];
            $enabled = $data['enabled'];
            $includeSelf = $data['include_self'];
            $includeOthers = $data['include_others'];

            $definition = $this->definitions()->get($eventType);
            if ($definition === null || !$definition->notifiable) {
                ExceptionResponse::throwWarning('Ce type d’événement ne produit pas de notification.');
            }

            if (($allowed[$channelId] ?? null) !== $provider) {
                ExceptionResponse::throwWarning('Cette connexion de notification ne vous appartient pas.');
            }

            $channelDefinition = $this->coreNotificationChannelRegistry->get($provider);
            if ($channelDefinition === null) {
                ExceptionResponse::throwWarning('Ce canal de notification n’est pas disponible.');
            }

            if (!$this->coreNotificationChannelAccessHelper->isAllowedForUser($userId, $channelDefinition)) {
                $this->logWarning(
                    'Enregistrement d’une préférence sur un canal interdit.',
                    ['user_id' => $userId, 'event_type' => $eventType, 'channel' => $provider],
                    'NOTIFICATION_CHANNEL_FORBIDDEN',
                    'notification',
                );

                ExceptionResponse::throwWarning('Vous n’avez pas accès à ce canal de notification.');
            }

            // Une ligne identique aux défauts du canal est inutile : c'est le
            // cas normal de l'interface, active par défaut.
            $defaults = self::defaultsFor($provider);

            if ($enabled === $defaults['enabled']
                && $includeSelf === $defaults['include_self']
                && $includeOthers === $defaults['include_others']) {
                $this->db->execute(
                    'DELETE FROM notification_preferences
                      WHERE user_id = % AND event_type = % AND channel = % AND channel_id = %',
                    [$userId, $eventType, $provider, $channelId],
                );

                continue;
            }

            $this->db->execute(
                'INSERT INTO notification_preferences
                    (user_id, event_type, channel, channel_id, enabled, include_self, include_others)
                 VALUES (%, %, %, %, %, %, %)
                 ON DUPLICATE KEY UPDATE
                    enabled = VALUES(enabled),
                    include_self = VALUES(include_self),
                    include_others = VALUES(include_others),
                    updated_at = now()',
                [$userId, $eventType, $provider, $channelId, $enabled, $includeSelf, $includeOthers],
            );
        }
    }

    /**
     * Vérifie une préférence au moment de la livraison.
     *
     * Le fan-out a déjà filtré, mais l'utilisateur a pu désactiver le canal
     * entre l'émission et l'exécution du job. Sans ligne, le canal reste
     * désactivé, comme dans la matrice.
     */
    public function isEnabledFor(
        int $userId,
        string $eventType,
        string $channel,
        int $channelId,
        bool $isActor,
    ): bool {
        if ($userId <= 0 || $eventType === '' || $channelId <= 0) {
            return false;
        }

        $row = $this->db->selectOneOrNull(
            'SELECT enabled, include_self, include_others
               FROM notification_preferences
              WHERE user_id = % AND event_type = % AND channel = % AND channel_id = %
              LIMIT 1',
            [$userId, $eventType, $channel, $channelId],
        );

        $defaults = self::defaultsFor($channel);

        if ($row === null) {
            return $defaults['enabled']
                && ($isActor ? $defaults['include_self'] : $defaults['include_others']);
        }

        if (!(bool) $row->enabled) {
            return false;
        }

        return $isActor ? (bool) $row->include_self : (bool) $row->include_others;
    }

    /**
     * Canaux effectifs de chaque destinataire pour un type d'événement.
     *
     * Le fan-out ne relit jamais les droits ACL : la permission n'intervient
     * qu'à la configuration. Cette méthode ne fait que croiser les connexions
     * activées avec les préférences enregistrées. Un canal externe sans ligne
     * reste désactivé.
     *
     * @param list<int> $userIds
     * @return array<int, list<array{channel:string, channel_id:int, include_self:bool, include_others:bool}>>
     */
    public function effectiveForUsers(array $userIds, string $eventType): array
    {
        $userIds = array_values(array_unique(array_filter(
            $userIds,
            static fn (int $userId): bool => $userId > 0,
        )));

        if ($userIds === [] || $eventType === '') {
            return [];
        }

        // Le canal email est global : une seule ligne, commune à tous les comptes.
        $emailChannel = $this->coreNotificationConnectionHelper->emailChannel();
        $channels = [];

        if ($emailChannel !== null && (bool) $emailChannel->enabled) {
            foreach ($userIds as $userId) {
                $channels[$userId][] = [
                    'channel' => CoreNotificationChannels::EMAIL,
                    'channel_id' => (int) $emailChannel->id,
                ];
            }
        }

        $connections = $this->db->select(
            'SELECT id, user_id, provider FROM user_notification_channels
              WHERE user_id IN (%) AND enabled = 1
              ORDER BY user_id, provider, id',
            [FormatIn::get($userIds)],
        );

        foreach ($connections as $connection) {
            $channels[(int) $connection->user_id][] = [
                'channel' => (string) $connection->provider,
                'channel_id' => (int) $connection->id,
            ];
        }

        $stored = [];
        foreach ($this->db->select(
            'SELECT user_id, channel, channel_id, enabled, include_self, include_others
               FROM notification_preferences
              WHERE user_id IN (%) AND event_type = %',
            [FormatIn::get($userIds), $eventType],
        ) as $row) {
            $stored[(int) $row->user_id][(string) $row->channel . ':' . (int) $row->channel_id] = [
                'enabled' => (bool) $row->enabled,
                'include_self' => (bool) $row->include_self,
                'include_others' => (bool) $row->include_others,
            ];
        }

        $result = [];

        foreach ($channels as $userId => $candidates) {
            foreach ($candidates as $candidate) {
                $key = $candidate['channel'] . ':' . $candidate['channel_id'];
                $preference = $stored[$userId][$key] ?? self::defaultsFor($candidate['channel']);

                if (!$preference['enabled']) {
                    continue;
                }

                $result[$userId][] = [
                    'channel' => $candidate['channel'],
                    'channel_id' => $candidate['channel_id'],
                    'include_self' => $preference['include_self'],
                    'include_others' => $preference['include_others'],
                ];
            }
        }

        return $result;
    }

    /**
     * Drapeau `notifications.ui` de chaque destinataire pour un événement.
     *
     * L'interface est active par défaut. Une ligne de préférence sur le canal
     * `ui` (ligne globale id 1) peut la désactiver, ou n'en garder qu'une
     * partie selon que le destinataire est l'acteur ou non. Le fan-out écrit
     * ce drapeau dans la notification ; les livraisons externes restent
     * indépendantes et la ligne de boîte peut donc être masquée sans être
     * supprimée.
     *
     * @param list<int> $userIds
     * @return array<int, bool>
     */
    public function uiStatesForUsers(array $userIds, string $eventType, ?int $actorId): array
    {
        $userIds = array_values(array_unique(array_filter(
            $userIds,
            static fn (int $userId): bool => $userId > 0,
        )));

        if ($userIds === []) {
            return [];
        }

        $uiChannel = $this->uiChannel();

        // Migration antérieure ou canal absent : conserver l'affichage
        // historique plutôt que de masquer toutes les notifications.
        if ($uiChannel === null) {
            return array_fill_keys($userIds, true);
        }

        if (!(bool) $uiChannel->enabled) {
            return array_fill_keys($userIds, false);
        }

        $stored = [];
        foreach ($this->db->select(
            'SELECT user_id, enabled, include_self, include_others
               FROM notification_preferences
              WHERE user_id IN (%) AND event_type = % AND channel = % AND channel_id = %',
            [FormatIn::get($userIds), $eventType, CoreNotificationChannels::UI, (int) $uiChannel->id],
        ) as $row) {
            $stored[(int) $row->user_id] = [
                'enabled' => (bool) $row->enabled,
                'include_self' => (bool) $row->include_self,
                'include_others' => (bool) $row->include_others,
            ];
        }

        $defaults = self::defaultsFor(CoreNotificationChannels::UI);
        $states = [];

        foreach ($userIds as $userId) {
            $preference = $stored[$userId] ?? $defaults;
            $isActor = $actorId !== null && $userId === $actorId;

            $states[$userId] = $preference['enabled']
                && ($isActor ? $preference['include_self'] : $preference['include_others']);
        }

        return $states;
    }

    private function uiChannel(): ?object
    {
        foreach ($this->coreNotificationConnectionHelper->globals() as $row) {
            if ((string) $row->provider === CoreNotificationChannels::UI) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Supprime préférences et connexions des canaux devenus interdits.
     *
     * La suppression est définitive : le canal était autorisé à la création,
     * mais le droit a été retiré. Un journal sans secret conserve la trace.
     *
     * @return array{preferences:int, connections:int}
     */
    public function purgeForbiddenChannels(int $userId): array
    {
        $removed = ['preferences' => 0, 'connections' => 0];

        if ($userId <= 0) {
            return $removed;
        }

        try {
            return $this->purgeChannels($userId, $removed);
        } catch (Throwable $exception) {
            // Le chargement des préférences doit échouer plutôt que d'afficher
            // un canal qui aurait dû disparaître. Le code stable conserve la
            // trace ; l'exception d'origine remonte au runner.
            $this->logError(
                'La purge des canaux de notification interdits a échoué.',
                ['user_id' => $userId],
                'NOTIFICATION_CHANNEL_PURGE_FAILED',
                'notification',
            );

            throw $exception;
        }
    }

    /**
     * @param array{preferences:int, connections:int} $removed
     * @return array{preferences:int, connections:int}
     */
    private function purgeChannels(int $userId, array $removed): array
    {
        foreach ($this->coreNotificationChannelRegistry->all() as $definition) {
            if ($this->coreNotificationChannelAccessHelper->isAllowedForUser($userId, $definition)) {
                continue;
            }

            $preferences = $this->db->execute(
                'DELETE FROM notification_preferences WHERE user_id = % AND channel = %',
                [$userId, $definition->id],
            );

            // Les canaux globaux ne se suppriment pas ; seules les connexions
            // personnelles de ce fournisseur disparaissent.
            $connections = $this->db->execute(
                'DELETE FROM user_notification_channels WHERE user_id = % AND provider = %',
                [$userId, $definition->id],
            );

            $removed['preferences'] += $preferences;
            $removed['connections'] += $connections;

            if ($preferences + $connections > 0) {
                $this->logInfo(
                    'Connexions et préférences d’un canal interdit supprimées.',
                    [
                        'user_id' => $userId,
                        'channel' => $definition->id,
                        'preferences' => $preferences,
                        'connections' => $connections,
                    ],
                    'NOTIFICATION_CHANNEL_PURGED',
                    'notification',
                );
            }
        }

        return $removed;
    }

    /**
     * Types de connexion fournis par Core qu'un compte peut créer.
     *
     * Le webhook générique est réservé par permission : l'option n'apparaît
     * donc que pour les comptes autorisés, sur leur Space principal. Les canaux
     * globaux `ui` et `email` n'en font pas partie : ils ne se créent pas.
     *
     * @return list<array{id:string, label:string}>
     */
    private function coreProviders(int $userId): array
    {
        $providers = [];

        foreach ($this->coreNotificationChannelRegistry->all() as $definition) {
            if (!in_array($definition->id, CoreNotificationChannels::USER_PROVIDERS, true)
                || !$this->coreNotificationChannelAccessHelper->isAllowedForUser($userId, $definition)) {
                continue;
            }

            $providers[] = [
                'id' => $definition->id,
                'label' => $definition->label,
            ];
        }

        return $providers;
    }

    /**
     * Canaux d'extension qu'un compte peut ajouter comme connexion.
     *
     * Core garde ses cinq formulaires spécialisés ; ce catalogue ne contient
     * donc que les canaux hors canaux intégrés. Les champs secrets n'exposent
     * jamais de valeur, seulement leur description.
     *
     * @return list<array<string, mixed>>
     */
    private function extensionProviders(int $userId): array
    {
        $providers = [];

        foreach ($this->coreNotificationChannelRegistry->all() as $definition) {
            if (in_array($definition->id, NotificationChannelDefinition::BUILT_IN_IDS, true)
                || $definition->senderClass === null
                || !$this->coreNotificationChannelAccessHelper->isAllowedForUser($userId, $definition)) {
                continue;
            }

            $providers[] = [
                'id' => $definition->id,
                'label' => $definition->label,
                'fields' => array_map(
                    static fn ($field): array => $field->toArray(),
                    $definition->configFields,
                ),
            ];
        }

        return $providers;
    }

    /**
     * Canaux proposés à un compte : globaux de Core puis connexions réglables.
     *
     * @return list<array<string,mixed>>
     */
    private function channelsForUser(int $userId): array
    {
        $channels = [];

        foreach ($this->coreNotificationConnectionHelper->globals() as $row) {
            $provider = (string) $row->provider;
            $definition = $this->coreNotificationChannelRegistry->get($provider);

            if ($definition === null) {
                continue;
            }

            $channels[] = [
                'id' => (int) $row->id,
                'provider' => $provider,
                'label' => $definition->label,
                'global' => true,
                'adjustable' => true,
                'enabled' => (bool) $row->enabled,
                'config' => new \stdClass(),
                'verified_at' => null,
                'last_error_code' => null,
            ];
        }

        foreach ($this->coreNotificationConnectionHelper->listForUser($userId) as $row) {
            $channels[] = [
                'id' => (int) $row->id,
                'provider' => (string) $row->provider,
                'label' => (string) $row->label,
                'global' => false,
                'adjustable' => true,
                'enabled' => (bool) $row->enabled,
                'config' => (object) $this->coreNotificationConnectionHelper->config($row),
                'verified_at' => $row->verified_at === null ? null : (string) $row->verified_at,
                'last_error_code' => $row->last_error_code === null ? null : (string) $row->last_error_code,
            ];
        }

        return $channels;
    }

    /**
     * Valeurs effectives pour chaque couple événement × canal réglable.
     *
     * @param list<string> $eventTypes
     * @param list<array<string,mixed>> $channels
     * @return list<array<string,mixed>>
     */
    private function effectiveRows(int $userId, array $eventTypes, array $channels): array
    {
        $stored = [];

        foreach ($this->db->select(
            'SELECT event_type, channel, channel_id, enabled, include_self, include_others
               FROM notification_preferences
              WHERE user_id = %',
            [$userId],
        ) as $row) {
            $stored[(string) $row->event_type . ':' . (string) $row->channel . ':' . (int) $row->channel_id] = [
                'enabled' => (bool) $row->enabled,
                'include_self' => (bool) $row->include_self,
                'include_others' => (bool) $row->include_others,
            ];
        }

        $rows = [];

        foreach ($eventTypes as $eventType) {
            foreach ($channels as $channel) {
                if (!$channel['adjustable']) {
                    continue;
                }

                $key = $eventType . ':' . $channel['provider'] . ':' . (int) $channel['id'];
                $preference = $stored[$key] ?? self::defaultsFor($channel['provider']);

                $rows[] = [
                    'event_type' => $eventType,
                    'channel' => $channel['provider'],
                    'channel_id' => (int) $channel['id'],
                    'enabled' => $preference['enabled'],
                    'include_self' => $preference['include_self'],
                    'include_others' => $preference['include_others'],
                ];
            }
        }

        return $rows;
    }

    private function definitions(): EventDefinitionRegistry
    {
        $registry = $this->app->getOrAddSharedExtensionsClass(EventDefinitionRegistry::class);

        if (!$registry instanceof EventDefinitionRegistry) {
            ExceptionResponse::throwWarning('Le catalogue des événements est indisponible.');
        }

        return $registry;
    }
}
