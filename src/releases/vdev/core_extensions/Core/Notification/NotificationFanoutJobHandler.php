<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Throwable;
use YTassy\Tycms\CoreExts\Core\Event\Event;
use YTassy\Tycms\CoreExts\Core\Event\EventActorType;
use YTassy\Tycms\CoreExts\Core\Event\EventDefinition;
use YTassy\Tycms\CoreExts\Core\Event\EventDefinitionRegistry;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Job\BaseJobHandler;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Job\JobContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Job\JobRequest;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Job\JobResult;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Job\JobType;
use YTassy\Tycms\DB\FormatIn;
use YTassy\Tycms\Exceptions\TechException;

/**
 * Création différée des notifications d’un événement.
 *
 * Le job est enfilé par `NotificationFanoutListener` dans la transaction
 * métier ; il s’exécute après le commit. Son échec ne remonte donc pas au
 * métier : l’événement reste au journal, le job devient visible dans la file
 * et peut être relancé.
 *
 * Le handler est idempotent : l’unique `(event_id, user_id)` absorbe un rejeu
 * technique de la file. Il ouvre sa propre transaction, car le worker n’en
 * fournit pas, et travaille par lots pour borner sa durée.
 *
 * Le payload ne porte que des références. Les textes sont rendus ici avec la
 * charge utile du journal ; aucune donnée métier complète ne circule dans la
 * file.
 */
final class NotificationFanoutJobHandler extends BaseJobHandler
{
    public const JOB_TYPE = 'core.notification_fanout';

    public const JOB_LABEL = 'Génération des notifications d’un événement';

    /** Insertions bornées par lots : un tick de CRON doit suffire. */
    public const JOB_MIN_TIME = 2;

    /**
     * Deux tentatives couvrent une erreur technique transitoire. Le handler
     * étant idempotent, un rejeu ne crée pas de doublon.
     */
    public const JOB_MAX_ATTEMPTS = 2;

    /** Le fan-out précède les livraisons sans bloquer les traitements urgents. */
    public const JOB_PRIORITY = JobType::PRIORITY_NORMAL;

    /** Longueur maximale d’un chemin interne accepté dans le payload. */
    private const URL_PATH_MAX_LENGTH = 500;

    private ?EventDefinitionRegistry $definitions = null;

    /**
     * Prépare l’enfilement depuis l’événement déjà journalisé.
     *
     * La clé de déduplication lie le job à la ligne de journal : deux appels du
     * listener pour la même occurrence ne créent qu’un fan-out.
     */
    public static function create(Event $event): JobRequest
    {
        if ($event->logId === null) {
            throw new TechException(sprintf(
                'L’événement "%s" doit être journalisé avant son fan-out de notifications.',
                $event->type,
            ));
        }

        return new JobRequest(self::JOB_TYPE, [
            'event_id' => $event->logId,
            'space_id' => $event->spaceId,
            'event_type' => $event->type,
            'url_path' => $event->urlPath,
            'recipient_user_ids' => $event->recipientUserIds,
        ], [
            'space_id' => $event->spaceId,
            'dedup_key' => 'notification_fanout:' . $event->logId,
        ]);
    }

    public function handle(JobContext $context, array $payload): JobResult
    {
        $eventId = $payload['event_id'] ?? null;
        $spaceId = $payload['space_id'] ?? null;
        $eventType = $payload['event_type'] ?? null;
        $urlPath = $payload['url_path'] ?? null;
        $recipientIds = $payload['recipient_user_ids'] ?? null;

        // Le payload vient d’un producteur de confiance, mais il est relu par
        // l’administration des jobs : sa forme reste validée ici.
        if (!is_int($eventId) || $eventId <= 0
            || !is_int($spaceId) || $spaceId <= 0
            || !is_string($eventType) || $eventType === ''
            || ($urlPath !== null && (!is_string($urlPath) || strlen($urlPath) > self::URL_PATH_MAX_LENGTH))
            || !is_array($recipientIds) || $recipientIds === []) {
            return JobResult::failure('Payload de fan-out de notifications invalide.');
        }

        $recipients = $this->normaliseRecipients($recipientIds);

        if ($recipients === null) {
            return JobResult::failure('Audience de fan-out invalide.');
        }

        // Le listener n’enfile jamais une audience au-dessus du plafond ; ce
        // contrôle est une défense du handler avant la moindre écriture.
        if (count($recipients) > $this->coreEventEmitter->maxRecipients()) {
            $this->logWarning(
                'Audience de notification au-dessus du plafond : aucune ligne créée.',
                [
                    'event_id' => $eventId,
                    'space_id' => $spaceId,
                    'event_type' => $eventType,
                    'recipients' => count($recipients),
                    'max' => $this->coreEventEmitter->maxRecipients(),
                ],
                'NOTIFICATION_AUDIENCE_TOO_LARGE',
                'notification',
            );

            return JobResult::failure('Audience de notification au-dessus du plafond.');
        }

        // Le journal est la source de vérité : le payload ne doit pas désigner
        // un autre Space ni un autre type que la ligne relue.
        $row = $this->coreEventLogHelper->find($eventId);

        if ($row === null) {
            $this->logWarning(
                'La ligne de journal d’une notification est introuvable.',
                ['event_id' => $eventId, 'space_id' => $spaceId, 'event_type' => $eventType],
                'NOTIFICATION_EVENT_UNAVAILABLE',
                'notification',
            );

            return JobResult::failure('Événement du journal introuvable.');
        }

        if ((int) $row->space_id !== $spaceId
            || (string) $row->event_type !== $eventType
            || ($context->spaceId !== null && $context->spaceId !== $spaceId)) {
            return JobResult::failure('Payload de fan-out incohérent avec le journal.');
        }

        $definition = $this->definitions()->get($eventType);

        if ($definition === null || !$definition->notifiable) {
            $this->logWarning(
                'La définition notifiable d’un événement est introuvable.',
                ['event_id' => $eventId, 'space_id' => $spaceId, 'event_type' => $eventType],
                'NOTIFICATION_DEFINITION_UNAVAILABLE',
                'notification',
            );

            return JobResult::failure('Définition notifiable introuvable.');
        }

        try {
            $event = $this->rebuildEvent($row, $definition, $recipients, $urlPath);
            [$active, $skipped] = $this->filterRecipients($event);

            $created = $this->writeNotifications($event, $active);

            $this->logInfo(
                sprintf(
                    'Fan-out de notifications terminé : %d notification(s) créée(s), %d destinataire(s) écarté(s).',
                    $created,
                    $skipped,
                ),
                [
                    'event_id' => $eventId,
                    'space_id' => $spaceId,
                    'event_type' => $eventType,
                    'recipients' => count($active),
                    'created' => $created,
                    'skipped' => $skipped,
                ],
                'NOTIFICATION_FANOUT_DONE',
                'notification',
            );

            return JobResult::success(sprintf(
                'Fan-out terminé : %d notification(s) créée(s), %d destinataire(s) écarté(s).',
                $created,
                $skipped,
            ));
        } catch (Throwable $exception) {
            // Le worker journalise déjà l’exception qui fait échouer le job :
            // le code stable ajoute seulement le contexte métier.
            $this->logError(
                'Génération des notifications impossible.',
                ['event_id' => $eventId, 'space_id' => $spaceId, 'event_type' => $eventType],
                'NOTIFICATION_FANOUT_FAILED',
                'notification',
            );

            throw $exception;
        }
    }

    /**
     * Valide la forme des identifiants reçus.
     *
     * @param list<mixed> $ids
     * @return list<int>|null `null` si un identifiant est invalide.
     */
    private function normaliseRecipients(array $ids): ?array
    {
        $recipients = [];

        foreach ($ids as $id) {
            if (!is_int($id) || $id <= 0) {
                return null;
            }

            $recipients[$id] = $id;
        }

        return array_values($recipients);
    }

    /**
     * Reconstruit l’occurrence depuis la ligne de journal.
     *
     * @param list<int> $recipients
     */
    private function rebuildEvent(
        object $row,
        EventDefinition $definition,
        array $recipients,
        ?string $urlPath,
    ): Event {
        try {
            $data = json_decode((string) $row->data, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new TechException('La charge utile du journal est illisible.', previous: $exception);
        }

        if (!is_array($data)) {
            throw new TechException('La charge utile du journal n’est pas une carte.');
        }

        $actorType = EventActorType::tryFrom((string) $row->actor_type);

        if ($actorType === null) {
            throw new TechException('Le type d’acteur du journal est inconnu.');
        }

        $event = new Event(
            definition: $definition,
            spaceId: (int) $row->space_id,
            data: $data,
            recipientUserIds: $recipients,
            actorId: $row->actor_id === null ? null : (int) $row->actor_id,
            actorType: $actorType,
            subjectType: $row->subject_type === null ? null : (string) $row->subject_type,
            subjectId: $row->subject_id === null ? null : (int) $row->subject_id,
            urlPath: $urlPath,
            occurredAt: new DateTimeImmutable((string) $row->created_at, new DateTimeZone('UTC')),
        );

        // Le constructeur ne porte pas la ligne de journal : le handler
        // reconstruit l’occurrence et lui réaffecte son identifiant.
        $event->logId = (int) $row->id;

        return $event;
    }

    /**
     * Applique l’acteur selon la définition, puis écarte les comptes inactifs.
     *
     * Les comptes bloqués, de service ou supprimés ne reçoivent rien. Le filtre
     * s’applique à l’exécution, car un compte a pu changer d’état entre
     * l’émission et le job.
     *
     * @return array{0:list<int>, 1:int}
     */
    private function filterRecipients(Event $event): array
    {
        $candidates = $event->recipientUserIds;

        if (!$event->definition->notifyActor && $event->actorId !== null) {
            $candidates = array_values(array_filter(
                $candidates,
                static fn (int $userId): bool => $userId !== $event->actorId,
            ));
        }

        if ($candidates === []) {
            // Il ne reste que l’acteur, retiré par `notifyActor = false`.
            return [[], count($event->recipientUserIds)];
        }

        $rows = $this->db->select(
            'SELECT id FROM users
              WHERE id IN (%)
                AND blocked = 0
                AND COALESCE(type, \'user\') <> \'service\'',
            [FormatIn::get($candidates)],
        );

        $active = array_fill_keys(array_map(static fn (object $row): int => (int) $row->id, $rows), true);

        // Conserver l’ordre de l’audience résolue à l’émission.
        $recipients = array_values(array_filter(
            $candidates,
            static fn (int $userId): bool => isset($active[$userId]),
        ));

        return [$recipients, count($event->recipientUserIds) - count($recipients)];
    }

    /**
     * Crée les notifications par lots dans une transaction propre au handler.
     *
     * @param list<int> $recipients
     */
    private function writeNotifications(Event $event, array $recipients): int
    {
        if ($recipients === []) {
            $this->logInfo(
                'Fan-out de notifications sans destinataire actif.',
                ['event_id' => $event->logId, 'space_id' => $event->spaceId, 'event_type' => $event->type],
                'NOTIFICATION_FANOUT_SKIPPED',
                'notification',
            );

            return 0;
        }

        $title = NotificationTextRenderer::title($event->definition, $event->data);
        $prepared = [];

        foreach ($recipients as $userId) {
            $prepared[] = [
                'user_id' => $userId,
                'body' => NotificationTextRenderer::body(
                    $event->definition,
                    $event->data,
                    $userId === $event->actorId,
                ),
            ];
        }

        $this->db->execute('START TRANSACTION');

        try {
            $created = $this->coreNotificationHelper->createForRecipients(
                eventId: (int) $event->logId,
                spaceId: $event->spaceId,
                eventType: $event->type,
                category: $event->definition->category,
                severity: $event->definition->severity,
                title: $title,
                urlPath: $event->urlPath,
                recipients: $prepared,
            );

            $this->db->execute('COMMIT');
        } catch (Throwable $exception) {
            $this->db->execute('ROLLBACK');

            throw $exception;
        }

        return $created;
    }

    private function definitions(): EventDefinitionRegistry
    {
        if ($this->definitions === null) {
            $registry = $this->app->getOrAddSharedExtensionsClass(EventDefinitionRegistry::class);

            if (!$registry instanceof EventDefinitionRegistry) {
                throw new TechException('Le registre des définitions d’événements est introuvable.');
            }

            $this->definitions = $registry;
        }

        return $this->definitions;
    }
}
