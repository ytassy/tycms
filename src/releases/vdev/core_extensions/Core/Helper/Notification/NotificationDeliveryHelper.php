<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Notification;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreAdditionalHelpers;

/**
 * Lecture d'administration et purge de l'historique des livraisons.
 *
 * Les envois sont écrits par le job de fan-out ; l'administration les consulte
 * par Space, canal, statut et date. Aucune relance n'est exposée ici : un échec
 * de livraison est terminal.
 *
 * La purge applique `notification_delivery_retention_days` de `plg_core` par
 * Space, par lots bornés. `0` conserve tout.
 */
final class NotificationDeliveryHelper extends BaseHelper
{
    use TraitCoreAdditionalHelpers;

    public const PURGE_BATCH_SIZE = 500;
    public const PURGE_MAX_BATCHES = 20;

    public const LIST_DEFAULT_PER_PAGE = 20;
    public const LIST_MAX_PER_PAGE = 100;

    /**
     * Liste filtrée des livraisons.
     *
     * La notification jointe appartient encore à l'historique : la clé
     * étrangère supprime la livraison avec elle. Le titre aide à identifier
     * l'envoi sans exposer l'adresse email ni le contenu du message.
     *
     * @return array{items:list<object>, total:int, page:int, perPage:int, pages:int}
     */
    public function search(
        int $spaceId,
        ?string $channel,
        ?string $status,
        ?string $from,
        ?string $to,
        int $page = 1,
        int $perPage = self::LIST_DEFAULT_PER_PAGE,
    ): array {
        $where = 'd.space_id = %';
        $values = [$spaceId];

        if ($channel !== null && preg_match('/\A[a-z][a-z0-9_]{0,31}\z/', $channel) === 1) {
            $where .= ' AND d.channel = %';
            $values[] = $channel;
        }

        if ($status !== null && in_array($status, ['pending', 'processing', 'sent', 'failed', 'skipped'], true)) {
            $where .= ' AND d.status = %';
            $values[] = $status;
        }

        if ($from !== null) {
            $where .= ' AND d.created_at >= %';
            $values[] = $from . ' 00:00:00';
        }

        if ($to !== null) {
            $where .= ' AND d.created_at < DATE_ADD(%, INTERVAL 1 DAY)';
            $values[] = $to;
        }

        $total = $this->count('SELECT COUNT(*) AS total FROM notification_deliveries d', $where, $values);
        $perPage = max(1, min(self::LIST_MAX_PER_PAGE, $perPage));
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        $items = $this->db->select(
            'SELECT d.id, d.notification_id, d.space_id, d.channel, d.channel_id,
                    d.status, d.attempts, d.job_id, d.data, d.created_at, d.sent_at,
                    d.finished_at, n.title, n.body, n.event_type, n.user_id
               FROM notification_deliveries d
               INNER JOIN notifications n ON n.id = d.notification_id
              WHERE ' . $where . '
              ORDER BY d.created_at DESC, d.id DESC
              LIMIT % OFFSET %',
            [...$values, $perPage, $offset],
        );

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'pages' => $total === 0 ? 1 : (int) ceil($total / $perPage),
        ];
    }

    /** Supprime par lots les livraisons plus anciennes que la rétention. */
    public function purge(int $spaceId, int $retentionDays): int
    {
        if ($spaceId <= 0 || $retentionDays <= 0) {
            return 0;
        }

        $deleted = 0;

        for ($batch = 0; $batch < self::PURGE_MAX_BATCHES; $batch++) {
            $removed = $this->db->execute(
                'DELETE FROM notification_deliveries
                  WHERE space_id = % AND created_at < NOW() - INTERVAL % DAY
                  ORDER BY id
                  LIMIT ' . self::PURGE_BATCH_SIZE,
                [$spaceId, $retentionDays],
            );

            $deleted += $removed;

            if ($removed < self::PURGE_BATCH_SIZE) {
                break;
            }
        }

        return $deleted;
    }

    /**
     * Applique `notification_delivery_retention_days` pour chaque Space.
     *
     * La configuration est lue une fois ; `0` ne purge rien. Chaque Space
     * journalise son propre compte.
     */
    public function purgeExpired(): int
    {
        $spaceIds = $this->coreSpaceHelper->getAllSpaceIds();

        if ($spaceIds === []) {
            return 0;
        }

        $configs = $this->coreExtensionsHelper->getExtensionsConfForSpaces($spaceIds)['plg_core'] ?? [];
        $purged = 0;

        foreach ($spaceIds as $spaceId) {
            $params = (array) ($configs[$spaceId]->params ?? []);
            $days = (int) ($params['notification_delivery_retention_days'] ?? 0);

            if ($days <= 0) {
                continue;
            }

            $deleted = $this->purge($spaceId, $days);

            if ($deleted <= 0) {
                continue;
            }

            $purged += $deleted;

            $this->logInfo(
                sprintf('Purge automatique des livraisons de notification : %d ligne(s) supprimée(s).', $deleted),
                ['space_id' => $spaceId, 'kind' => 'delivery'],
                'NOTIFICATION_PURGE',
                'notification',
            );
        }

        return $purged;
    }

    /** @param list<mixed> $values */
    private function count(string $prefix, string $where, array $values): int
    {
        $row = $this->db->selectOneOrNull($prefix . ' WHERE ' . $where, $values);

        return (int) ($row->total ?? 0);
    }
}
