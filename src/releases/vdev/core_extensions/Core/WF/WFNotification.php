<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\WF;

use DateTimeImmutable;
use DateTimeZone;
use YTassy\Tycms\CoreExts\Core\Helper\TraitAllHelpers;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationHelper;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\WF\BaseWF;

/**
 * Boîte de réception personnelle.
 *
 * Toutes les opérations visent le compte de la session : aucun identifiant
 * d’utilisateur ne vient du client. Un identifiant de notification appartenant
 * à un autre compte ne produit aucun effet.
 */
final class WFNotification extends BaseWF
{
    use TraitAllHelpers;

    public function list(?string $before, ?int $beforeId, ?int $limit): array
    {
        $userId = $this->requireRecipient();

        $limit = max(1, min(NotificationHelper::LIST_MAX_LIMIT, $limit ?? NotificationHelper::LIST_DEFAULT_LIMIT));
        [$before, $beforeId] = $this->normaliseCursor($before, $beforeId);

        $rows = $this->coreNotificationHelper->listForUser($userId, $before, $beforeId, $limit);

        $items = array_map(static fn (object $row): array => [
            'id' => (int) $row->id,
            'event_id' => $row->event_id === null ? null : (int) $row->event_id,
            'space_id' => (int) $row->space_id,
            'space_title' => (string) $row->space_title,
            'event_type' => (string) $row->event_type,
            'category' => (string) $row->category,
            'severity' => (string) $row->severity,
            'title' => (string) $row->title,
            'body' => (string) ($row->body ?? ''),
            'url_path' => $row->url_path === null ? null : (string) $row->url_path,
            'seen' => $row->seen_date !== null,
            'handled' => $row->handled_date !== null,
            'created_at' => self::isoDate((string) $row->created_at),
        ], $rows);

        // Le curseur n’est proposé que si la page est pleine : une page
        // incomplète signale la fin de la boîte.
        $next = null;
        if (count($rows) === $limit) {
            $last = $rows[count($rows) - 1];
            $next = ['before' => (string) $last->created_at, 'id' => (int) $last->id];
        }

        return [
            'items' => $items,
            'counts' => $this->coreNotificationHelper->countForUser($userId),
            'next' => $next,
        ];
    }

    /** Compteurs seuls, relus par la cloche sans charger la liste. */
    public function count(): array
    {
        $userId = $this->requireRecipient();

        return ['counts' => $this->coreNotificationHelper->countForUser($userId)];
    }

    /**
     * Marque comme vues les notifications affichées dans le panneau.
     *
     * @param list<int> $ids
     */
    public function markSeen(array $ids): array
    {
        $userId = $this->requireRecipient();

        $safeIds = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0,
        )));

        // Une page de panneau reste largement sous cette borne : au-delà, la
        // requête est tronquée plutôt que d’accepter une liste non bornée.
        $safeIds = array_slice($safeIds, 0, NotificationHelper::MARK_SEEN_MAX_IDS);

        $updated = $this->coreNotificationHelper->markSeen($userId, $safeIds);

        return [
            'updated' => $updated,
            'counts' => $this->coreNotificationHelper->countForUser($userId),
        ];
    }

    public function markHandled(int $id): array
    {
        $userId = $this->requireRecipient();

        $handled = $this->coreNotificationHelper->markHandled($userId, $id);

        return [
            'handled' => $handled,
            'counts' => $this->coreNotificationHelper->countForUser($userId),
        ];
    }

    public function markAllHandled(): array
    {
        $userId = $this->requireRecipient();

        $handled = $this->coreNotificationHelper->markAllHandled($userId);

        return [
            'handled' => $handled,
            'counts' => $this->coreNotificationHelper->countForUser($userId),
        ];
    }

    /** Le compte vient toujours de la session, jamais d’un paramètre. */
    private function requireRecipient(): int
    {
        $userId = $this->session->getUserId();

        if ($userId === null || $userId <= 0) {
            ExceptionResponse::throwWarning('Connectez-vous pour accéder à vos notifications.');
        }

        return $userId;
    }

    /**
     * Accepte un couple date + identifiant, ou repart de la première page.
     *
     * Un curseur mal formé est un défaut côté client, pas une erreur métier :
     * la liste repart du début plutôt que d’échouer.
     *
     * @return array{0:?string, 1:?int}
     */
    private function normaliseCursor(?string $before, ?int $beforeId): array
    {
        if ($before === null || $beforeId === null || $beforeId <= 0) {
            return [null, null];
        }

        $date = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $before, new DateTimeZone('UTC'));

        if ($date === false || $date->format('Y-m-d H:i:s') !== $before) {
            return [null, null];
        }

        return [$before, $beforeId];
    }

    /** Les dates du journal sont en UTC ; l’interface les affiche dans le fuseau du navigateur. */
    private static function isoDate(string $value): string
    {
        return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->format(DATE_ATOM);
    }
}
