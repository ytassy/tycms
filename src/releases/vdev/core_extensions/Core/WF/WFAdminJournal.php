<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\WF;

use DateTimeImmutable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\Helper\TraitAllHelpers;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\WF\BaseWF;

/**
 * Consultation d'administration du journal et des livraisons.
 *
 * L'accès est contrôlé **par Space** avec `SYS_EVENT_READ`, et non par un
 * onglet du shell Système. Le WF ne rend que les Spaces où la session possède
 * effectivement le droit ; une lecture de détail recharge toujours le Space de
 * la ligne avant de l'autoriser.
 */
final class WFAdminJournal extends BaseWF
{
    use TraitAllHelpers;

    /** Contexte de l'écran : Spaces autorisés et catalogue des définitions. */
    public function context(): array
    {
        $spaceIds = $this->readableSpaceIds();

        if ($spaceIds === []) {
            ExceptionResponse::throwWarning('Vous n’avez pas accès au journal des événements.');
        }

        $spaces = $this->coreSpaceHelper->getAllSpacesByIds();
        $result = [];

        foreach ($spaceIds as $spaceId) {
            if (isset($spaces[$spaceId])) {
                $result[] = ['id' => $spaceId, 'title' => (string) $spaces[$spaceId]->title];
            }
        }

        $definitions = [];
        foreach ($this->coreEventDefinitionRegistry->all() as $definition) {
            $definitions[] = [
                'id' => $definition->id,
                'label' => $definition->label,
                'description' => $definition->description,
                'category' => $definition->category,
                'severity' => $definition->severity,
                'notifiable' => $definition->notifiable,
            ];
        }

        return ['spaces' => $result, 'definitions' => $definitions];
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function events(array $filters): array
    {
        $spaceId = (int) ($filters['spaceId'] ?? 0);
        $this->assertReadable($spaceId);

        return $this->coreEventLogHelper->search(
            spaceId: $spaceId,
            type: $this->eventType($filters['type'] ?? null),
            category: $this->category($filters['category'] ?? null),
            actorId: is_numeric($filters['actorId'] ?? null) ? (int) $filters['actorId'] : null,
            from: $this->date($filters['from'] ?? null),
            to: $this->date($filters['to'] ?? null),
            page: is_numeric($filters['page'] ?? null) ? (int) $filters['page'] : 1,
            perPage: is_numeric($filters['perPage'] ?? null) ? (int) $filters['perPage'] : 20,
        );
    }

    public function eventDetail(int $eventId): array
    {
        $row = $this->coreEventLogHelper->find($eventId);

        if ($row === null) {
            ExceptionResponse::throwWarning('Événement introuvable.');
        }

        $this->assertReadable((int) $row->space_id);

        $data = json_decode((string) $row->data, true);

        return [
            'id' => (int) $row->id,
            'space_id' => (int) $row->space_id,
            'event_type' => (string) $row->event_type,
            'category' => (string) $row->category,
            'severity' => (string) $row->severity,
            'actor_id' => $row->actor_id === null ? null : (int) $row->actor_id,
            'actor_type' => (string) $row->actor_type,
            'subject_type' => $row->subject_type === null ? null : (string) $row->subject_type,
            'subject_id' => $row->subject_id === null ? null : (int) $row->subject_id,
            'data' => is_array($data) ? $data : [],
            'created_at' => (string) $row->created_at,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function deliveries(array $filters): array
    {
        $spaceId = (int) ($filters['spaceId'] ?? 0);
        $this->assertReadable($spaceId);

        $result = $this->coreNotificationDeliveryHelper->search(
            spaceId: $spaceId,
            channel: $this->channel($filters['channel'] ?? null),
            status: $this->status($filters['status'] ?? null),
            from: $this->date($filters['from'] ?? null),
            to: $this->date($filters['to'] ?? null),
            page: is_numeric($filters['page'] ?? null) ? (int) $filters['page'] : 1,
            perPage: is_numeric($filters['perPage'] ?? null) ? (int) $filters['perPage'] : 20,
        );

        $result['items'] = array_map(
            fn (object $row): array => $this->deliveryItem($row),
            $result['items'],
        );

        return $result;
    }

    private function assertReadable(int $spaceId): void
    {
        if ($spaceId <= 0
            || !$this->coreAclHelper->hasGlobalPermission(Permissions::SYS_EVENT_READ, $spaceId)) {
            ExceptionResponse::throwWarning('Vous n’avez pas accès au journal de cet espace.');
        }
    }

    /** @return list<int> */
    private function readableSpaceIds(): array
    {
        return $this->coreAclHelper->getSpacesHavingGlobalPermission(Permissions::SYS_EVENT_READ);
    }

    private function eventType(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return preg_match('/\A[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*){1,4}\z/', $value) === 1
            ? $value
            : null;
    }

    private function category(mixed $value): ?string
    {
        return is_string($value) && in_array($value, ['user', 'technical'], true) ? $value : null;
    }

    private function channel(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return preg_match('/\A[a-z][a-z0-9_]{0,31}\z/', $value) === 1 ? $value : null;
    }

    private function status(mixed $value): ?string
    {
        return is_string($value)
            && in_array($value, ['pending', 'processing', 'sent', 'failed', 'skipped'], true)
                ? $value
                : null;
    }

    private function date(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    /** @return array<string, mixed> */
    private function deliveryItem(object $row): array
    {
        $data = null;
        if ($row->data !== null) {
            $decoded = json_decode((string) $row->data, true);
            $data = is_array($decoded) ? $decoded : null;
        }

        return [
            'id' => (int) $row->id,
            'notification_id' => (int) $row->notification_id,
            'space_id' => (int) $row->space_id,
            'channel' => (string) $row->channel,
            'channel_id' => (int) $row->channel_id,
            'status' => (string) $row->status,
            'attempts' => (int) $row->attempts,
            'job_id' => $row->job_id === null ? null : (int) $row->job_id,
            'data' => $data,
            'title' => (string) $row->title,
            'body' => (string) ($row->body ?? ''),
            'event_type' => (string) $row->event_type,
            'user_id' => (int) $row->user_id,
            'created_at' => (string) $row->created_at,
            'sent_at' => $row->sent_at === null ? null : (string) $row->sent_at,
            'finished_at' => $row->finished_at === null ? null : (string) $row->finished_at,
        ];
    }
}
