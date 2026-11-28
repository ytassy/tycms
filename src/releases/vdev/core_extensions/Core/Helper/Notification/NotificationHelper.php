<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Notification;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreAdditionalHelpers;
use YTassy\Tycms\DB\FormatIn;

/**
 * Stockage et lecture de la boîte de réception.
 *
 * Les écritures de notification appartiennent au job de fan-out, qui ouvre sa
 * propre transaction. Les lectures et les marquages sont personnels : toutes
 * les requêtes filtrent sur le `user_id` de la session, jamais sur un
 * identifiant fourni par le client.
 *
 * L’insertion est idempotente grâce à l’unique `(event_id, user_id)` : un rejeu
 * technique de la file ne crée pas de doublon, sans mécanisme de rejeu métier.
 */
final class NotificationHelper extends BaseHelper
{
    use TraitCoreAdditionalHelpers;

    /** Taille d’un lot d’insertion ou de marquage. */
    public const BATCH_SIZE = 500;

    /** Nombre maximal de lots de purge par Space et par passage. */
    public const PURGE_MAX_BATCHES = 20;

    /** Nombre maximal de lots traités par « tout marquer comme traité ». */
    public const MARK_ALL_MAX_BATCHES = 100;

    public const LIST_DEFAULT_LIMIT = 20;

    public const LIST_MAX_LIMIT = 50;

    /** Nombre maximal d’identifiants acceptés pour marquer la page comme vue. */
    public const MARK_SEEN_MAX_IDS = 100;

    /**
     * Crée les notifications d’une occurrence pour des destinataires préparés.
     *
     * Chaque entrée porte déjà le corps rendu : le rendu dépend du destinataire
     * (action de l’utilisateur ou action des autres) et reste dans le handler.
     * Les lots bornent la taille de la requête et la durée du job.
     *
     * @param list<array{user_id:int, body:string, ui?:bool}> $recipients
     *
     * @return int Nombre de lignes réellement créées, doublons exclus.
     */
    public function createForRecipients(
        int $eventId,
        int $spaceId,
        string $eventType,
        string $category,
        string $severity,
        string $title,
        ?string $urlPath,
        array $recipients,
    ): int {
        if ($eventId <= 0 || $spaceId <= 0 || $recipients === []) {
            return 0;
        }

        $created = 0;

        foreach (array_chunk($recipients, self::BATCH_SIZE) as $batch) {
            $tuples = [];
            $values = [];

            foreach ($batch as $recipient) {
                $tuples[] = '(%, %, %, %, %, %, %, %, %, %)';

                array_push(
                    $values,
                    $eventId,
                    $recipient['user_id'],
                    $spaceId,
                    $eventType,
                    $category,
                    $severity,
                    $title,
                    $recipient['body'],
                    $urlPath,
                    ($recipient['ui'] ?? true) ? 1 : 0,
                );
            }

            // `ON DUPLICATE KEY UPDATE id = id` conserve la ligne existante : le
            // rejeu du job est idempotent, sans ignorer une vraie erreur SQL.
            $sql = 'INSERT INTO notifications
                        (event_id, user_id, space_id, event_type, category, severity, title, body, url_path, ui)
                    VALUES ' . implode(', ', $tuples) . '
                    ON DUPLICATE KEY UPDATE id = id';

            $created += $this->db->execute($sql, $values);
        }

        return $created;
    }

    /**
     * Liste les notifications d’un compte, du plus récent au plus ancien.
     *
     * La pagination par keyset évite le décalage d’un `OFFSET` quand de
     * nouvelles notifications arrivent pendant la lecture. Le curseur associe
     * la date et l’identifiant, car deux lignes peuvent partager la même
     * seconde.
     *
     * @return list<object>
     */
    public function listForUser(int $userId, ?string $before, ?int $beforeId, int $limit): array
    {
        $sql = 'SELECT n.id, n.event_id, n.user_id, n.space_id, n.event_type, n.category,
                       n.severity, n.title, n.body, n.url_path, n.seen_date, n.handled_date,
                       n.created_at, s.title AS space_title
                FROM notifications n
                INNER JOIN spaces s ON s.id = n.space_id
                WHERE n.user_id = % AND n.ui = 1';

        $values = [$userId];

        if ($before !== null && $beforeId !== null && $beforeId > 0) {
            $sql .= ' AND (n.created_at < % OR (n.created_at = % AND n.id < %))';
            $values[] = $before;
            $values[] = $before;
            $values[] = $beforeId;
        }

        $sql .= ' ORDER BY n.created_at DESC, n.id DESC LIMIT %';
        $values[] = max(1, min(self::LIST_MAX_LIMIT, $limit));

        return $this->db->select($sql, $values);
    }

    /**
     * Compteurs de la cloche et du bouton « tout marquer comme traité ».
     *
     * Les deux requêtes restent couvertes par les index `(user_id, seen_date,
     * created_at)` et `(user_id, handled_date, created_at)` : le badge est
     * relu régulièrement, il ne doit pas parcourir les lignes.
     *
     * @return array{unseen:int, unhandled:int}
     */
    public function countForUser(int $userId): array
    {
        if ($userId <= 0) {
            return ['unseen' => 0, 'unhandled' => 0];
        }

        $unseen = $this->db->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM notifications
              WHERE user_id = % AND ui = 1 AND seen_date IS NULL',
            [$userId],
        );

        $unhandled = $this->db->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM notifications
              WHERE user_id = % AND ui = 1 AND handled_date IS NULL',
            [$userId],
        );

        return [
            'unseen' => (int) ($unseen->total ?? 0),
            'unhandled' => (int) ($unhandled->total ?? 0),
        ];
    }

    /**
     * Marque comme vues les notifications affichées dans le panneau.
     *
     * Seules les lignes du compte sont modifiées : un identifiant d’un autre
     * utilisateur ne produit aucun effet, sans révéler son existence.
     *
     * @param list<int> $ids
     */
    public function markSeen(int $userId, array $ids): int
    {
        if ($userId <= 0 || $ids === []) {
            return 0;
        }

        $safeIds = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0,
        )));

        if ($safeIds === []) {
            return 0;
        }

        return $this->db->execute(
            'UPDATE notifications
                SET seen_date = now()
              WHERE user_id = % AND ui = 1 AND seen_date IS NULL AND id IN (%)',
            [$userId, FormatIn::get($safeIds)],
        );
    }

    /**
     * Marque une notification comme traitée.
     *
     * Le clic renseigne aussi la date de vue si nécessaire : une ligne traitée
     * est forcément passée sous les yeux de l’utilisateur.
     */
    public function markHandled(int $userId, int $notificationId): bool
    {
        if ($userId <= 0 || $notificationId <= 0) {
            return false;
        }

        return $this->db->execute(
            'UPDATE notifications
                SET handled_date = now(), seen_date = COALESCE(seen_date, now())
              WHERE user_id = % AND ui = 1 AND id = % AND handled_date IS NULL',
            [$userId, $notificationId],
        ) > 0;
    }

    /**
     * Marque toutes les notifications non traitées du compte.
     *
     * Le travail est découpé en lots : une boîte alimentée chaque jour ne doit
     * pas produire une seule mise à jour très longue. Le nombre de lots reste
     * borné ; le retour indique ce qui a réellement été modifié.
     */
    public function markAllHandled(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $handled = 0;

        for ($batch = 0; $batch < self::MARK_ALL_MAX_BATCHES; $batch++) {
            $updated = $this->db->execute(
                'UPDATE notifications
                    SET handled_date = now(), seen_date = COALESCE(seen_date, now())
                  WHERE user_id = % AND ui = 1 AND handled_date IS NULL
                  ORDER BY id
                  LIMIT ' . self::BATCH_SIZE,
                [$userId],
            );

            $handled += $updated;

            // Un lot incomplet signale la fin des lignes éligibles.
            if ($updated < self::BATCH_SIZE) {
                break;
            }
        }

        return $handled;
    }

    /**
     * Supprime par lots les notifications plus anciennes que la rétention.
     *
     * Les livraisons suivent par cascade. `0` ou une valeur négative conserve
     * tout ; le nombre de lots est borné pour ne pas monopoliser le CRON.
     */
    public function purge(int $spaceId, int $retentionDays): int
    {
        if ($spaceId <= 0 || $retentionDays <= 0) {
            return 0;
        }

        $deleted = 0;

        for ($batch = 0; $batch < self::PURGE_MAX_BATCHES; $batch++) {
            $removed = $this->db->execute(
                'DELETE FROM notifications
                  WHERE space_id = % AND created_at < NOW() - INTERVAL % DAY
                  ORDER BY id
                  LIMIT ' . self::BATCH_SIZE,
                [$spaceId, $retentionDays],
            );

            $deleted += $removed;

            if ($removed < self::BATCH_SIZE) {
                break;
            }
        }

        return $deleted;
    }

    /**
     * Applique `notification_retention_days` pour chaque Space.
     *
     * La configuration de `plg_core` est lue une fois ; `0` ne purge rien.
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
            $days = (int) ($params['notification_retention_days'] ?? 0);

            if ($days <= 0) {
                continue;
            }

            $deleted = $this->purge($spaceId, $days);

            if ($deleted <= 0) {
                continue;
            }

            $purged += $deleted;

            $this->logInfo(
                sprintf('Purge automatique des notifications : %d ligne(s) supprimée(s).', $deleted),
                ['space_id' => $spaceId, 'kind' => 'notification'],
                'NOTIFICATION_PURGE',
                'notification',
            );
        }

        return $purged;
    }
}
