<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Notification;

use Throwable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Job\BaseJobHandler;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Job\JobContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Job\JobRequest;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Job\JobResult;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Job\JobType;

/**
 * Livraison d'une notification par un canal externe.
 *
 * Le job ne porte que `delivery_id` : la notification, le compte et la
 * connexion sont relus à l'exécution. La livraison est terminale en cas
 * d'échec : un seul essai, aucun réenfilement. La file pouvant rejouer un job
 * après un crash de worker, le handler ne renvoie rien pour une livraison déjà
 * `sent`, `skipped`, `failed` ou restée `processing` : il vaut mieux une trace
 * bloquée qu'un second message envoyé.
 */
final class NotificationDeliveryJobHandler extends BaseJobHandler
{
    public const JOB_TYPE = 'core.notification_delivery';

    public const JOB_LABEL = 'Livraison d’une notification';

    /** Un envoi SMTP ou HTTP doit tenir dans un tick de worker. */
    public const JOB_MIN_TIME = 2;

    /** La livraison n'est jamais réessayée : un échec est terminal. */
    public const JOB_MAX_ATTEMPTS = 1;

    /** Les emails attendent derrière les traitements urgents. */
    public const JOB_PRIORITY = JobType::PRIORITY_LOW;

    /** Statuts qui ne doivent plus produire d'envoi. */
    private const TERMINAL_STATUSES = ['sent', 'failed', 'skipped', 'processing'];

    /**
     * Prépare l'enfilement d'une livraison.
     *
     * La clé de déduplication lie le job à la ligne de livraison : un rejeu du
     * fan-out réutilise le même job au lieu d'en créer un second.
     */
    public static function create(int $deliveryId, int $spaceId): JobRequest
    {
        return new JobRequest(self::JOB_TYPE, [
            'delivery_id' => $deliveryId,
        ], [
            'space_id' => $spaceId,
            'priority' => self::JOB_PRIORITY,
            'dedup_key' => 'notification_delivery:' . $deliveryId,
        ]);
    }

    public function handle(JobContext $context, array $payload): JobResult
    {
        $deliveryId = $payload['delivery_id'] ?? null;

        if (!is_int($deliveryId) || $deliveryId <= 0) {
            return JobResult::failure('Payload de livraison de notification invalide.');
        }

        $delivery = $this->db->selectOneOrNull(
            'SELECT * FROM notification_deliveries WHERE id = % LIMIT 1',
            [$deliveryId],
        );

        if ($delivery === null) {
            return JobResult::failure('Livraison de notification introuvable.');
        }

        // Un rejeu de la file ne renvoie rien : le message est peut-être déjà
        // parti, et la politique est un seul essai par livraison.
        if (in_array((string) $delivery->status, self::TERMINAL_STATUSES, true)) {
            return JobResult::success('Livraison déjà traitée ou en cours.');
        }

        $notification = $this->db->selectOneOrNull(
            'SELECT * FROM notifications WHERE id = % LIMIT 1',
            [(int) $delivery->notification_id],
        );

        if ($notification === null) {
            $this->finish($deliveryId, 'failed', ['code' => 'notification_unavailable']);

            return JobResult::failure('Notification de la livraison introuvable.');
        }

        if ((int) $notification->space_id !== (int) $delivery->space_id
            || ($context->spaceId !== null && $context->spaceId !== (int) $delivery->space_id)) {
            $this->finish($deliveryId, 'failed', ['code' => 'space_mismatch']);

            return JobResult::failure('La livraison ne correspond pas au Space de la notification.');
        }

        // Réserver la livraison une seule fois. Un statut `processing` à ce
        // stade vient d'un essai interrompu : le rejeu ne renvoie pas.
        $claimed = $this->db->execute(
            "UPDATE notification_deliveries
                SET status = 'processing', attempts = attempts + 1
              WHERE id = % AND status = 'pending'",
            [$deliveryId],
        );

        if ($claimed === 0) {
            return JobResult::success('Livraison déjà réclamée.');
        }

        $isActor = $this->isActor($notification);

        try {
            $result = $this->coreNotificationDeliverySender->send(
                userId: (int) $notification->user_id,
                spaceId: (int) $delivery->space_id,
                provider: (string) $delivery->channel,
                channelId: (int) $delivery->channel_id,
                title: (string) $notification->title,
                body: (string) ($notification->body ?? ''),
                urlPath: $notification->url_path === null ? null : (string) $notification->url_path,
                eventType: (string) $notification->event_type,
                isActor: $isActor,
                jobId: $context->jobId,
            );
        } catch (Throwable $exception) {
            // Le service convertit déjà les erreurs connues ; ce filet couvre
            // une erreur inattendue sans laisser la livraison en `processing`.
            $this->logException($exception);
            $result = ['status' => 'failed', 'code' => 'send_failed'];
        }

        $data = ['code' => $result['code']];

        if (isset($result['http_status'])) {
            $data['http_status'] = $result['http_status'];
        }

        $this->finish($deliveryId, $result['status'], $data);

        if ($result['status'] === 'failed') {
            // Aucun message, aucun secret : seulement des références et un code.
            $this->logWarning(
                'La livraison de notification a échoué.',
                [
                    'delivery_id' => $deliveryId,
                    'notification_id' => (int) $delivery->notification_id,
                    'space_id' => (int) $delivery->space_id,
                    'channel' => (string) $delivery->channel,
                    'channel_id' => (int) $delivery->channel_id,
                    'code' => $result['code'],
                ],
                'NOTIFICATION_DELIVERY_FAILED',
                'notification',
            );

            return JobResult::failure(sprintf('Livraison de notification échouée : %s.', $result['code']));
        }

        return JobResult::success(sprintf('Livraison de notification : %s.', $result['code']));
    }

    /**
     * L'acteur de l'événement permet de choisir entre les préférences « mes
     * actions » et « actions des autres ». Si le journal a été purgé, on laisse
     * `null` : le handler ne revérifie pas cette distinction, le fan-out l'a
     * déjà appliquée.
     */
    private function isActor(object $notification): ?bool
    {
        if ($notification->event_id === null) {
            return null;
        }

        $row = $this->coreEventLogHelper->find((int) $notification->event_id);

        if ($row === null || $row->actor_id === null) {
            return null;
        }

        return (int) $row->actor_id === (int) $notification->user_id;
    }

    /** @param array<string, mixed> $data */
    private function finish(int $deliveryId, string $status, array $data): void
    {
        $status = in_array($status, ['sent', 'failed', 'skipped'], true) ? $status : 'failed';

        $this->db->execute(
            'UPDATE notification_deliveries
                SET status = %,
                    data = %,
                    sent_at = ' . ($status === 'sent' ? 'now()' : 'sent_at') . ',
                    finished_at = now()
              WHERE id = %',
            [$status, $data, $deliveryId],
        );
    }
}
