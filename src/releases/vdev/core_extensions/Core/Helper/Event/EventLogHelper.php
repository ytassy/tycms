<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Event;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\Event;
use YTassy\Tycms\CoreExts\Core\Helper\BaseHelper;
use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreAdditionalHelpers;
use YTassy\Tycms\Exceptions\TechException;

/**
 * Stockage du journal d’événements.
 *
 * L’écriture est appelée par `EventJournalListener` dans la transaction métier :
 * une erreur ici annule le métier, comme pour toute autre écriture. La purge
 * applique la rétention configurée par Space et travaille par lots bornés.
 */
class EventLogHelper extends BaseHelper
{
    // La base fournit les helpers partagés ; le trait complémentaire ajoute
    // l'accès à la configuration des extensions.
    use TraitCoreAdditionalHelpers;

    /** Taille d’un lot de purge. */
    public const PURGE_BATCH_SIZE = 500;

    /** Nombre maximal de lots supprimés par Space et par passage. */
    public const PURGE_MAX_BATCHES = 20;

    public const LIST_DEFAULT_PER_PAGE = 20;
    public const LIST_MAX_PER_PAGE = 100;

    /**
     * Écrit une occurrence et retourne l’identifiant de la ligne.
     *
     * La charge utile a déjà été validée et bornée par `Event`. Elle reste une
     * référence courte : jamais de secret, de corps d’e-mail ni de réponse
     * distante.
     */
    public function write(Event $event): int
    {
        $this->db->execute(<<<'SQL'
            INSERT INTO event_log
                (space_id, event_type, category, severity, actor_id, actor_type,
                 subject_type, subject_id, data, created_at)
            VALUES (%, %, %, %, %, %, %, %, %, %)
            SQL, [
                $event->spaceId,
                $event->type,
                $event->definition->category,
                $event->definition->severity,
                $event->actorId,
                $event->actorType->value,
                $event->subjectType,
                $event->subjectId,
                json_encode(
                    $event->data,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                ),
                $event->occurredAt->format('Y-m-d H:i:s'),
            ]);

        $logId = $this->db->getLastInsertId();

        // Sans identifiant, la notification ne peut pas s’adosser au journal :
        // mieux vaut annuler le métier que produire une trace incohérente.
        if ($logId <= 0) {
            throw new TechException(sprintf(
                'Ligne de journal introuvable après l’écriture de l’événement "%s".',
                $event->type,
            ));
        }

        return $logId;
    }

    /**
     * Relit une occurrence pour le job de fan-out.
     *
     * Le job ne reçoit que des références : il reconstruit l’événement à partir
     * de cette ligne, jamais à partir de données métier transportées dans le
     * payload. Une ligne absente signifie que le journal a été purgé entre
     * l’émission et l’exécution.
     */
    public function find(int $eventId): ?object
    {
        if ($eventId <= 0) {
            return null;
        }

        return $this->db->selectOneOrNull(
            <<<'SQL'
                SELECT id, space_id, event_type, category, severity, actor_id, actor_type,
                       subject_type, subject_id, data, created_at
                FROM event_log
                WHERE id = %
                LIMIT 1
                SQL,
            [$eventId],
        );
    }

    /**
     * Liste filtrée du journal pour l'administration.
     *
     * La liste ne charge pas `data` : le détail est une lecture ciblée. Les
     * filtres sont paramétrés ; les valeurs invalides sont ignorées avant
     * d'arriver ici.
     *
     * @return array{items:list<object>, total:int, page:int, perPage:int, pages:int}
     */
    public function search(
        int $spaceId,
        ?string $type,
        ?string $category,
        ?int $actorId,
        ?string $from,
        ?string $to,
        int $page = 1,
        int $perPage = self::LIST_DEFAULT_PER_PAGE,
    ): array {
        $where = 'space_id = %';
        $values = [$spaceId];

        if ($type !== null && $type !== '') {
            $where .= ' AND event_type = %';
            $values[] = $type;
        }

        if ($category !== null && in_array($category, ['user', 'technical'], true)) {
            $where .= ' AND category = %';
            $values[] = $category;
        }

        if ($actorId !== null && $actorId > 0) {
            $where .= ' AND actor_id = %';
            $values[] = $actorId;
        }

        if ($from !== null) {
            $where .= ' AND created_at >= %';
            $values[] = $from . ' 00:00:00';
        }

        if ($to !== null) {
            $where .= ' AND created_at < DATE_ADD(%, INTERVAL 1 DAY)';
            $values[] = $to;
        }

        $count = $this->db->selectOneOrNull('SELECT COUNT(*) AS total FROM event_log WHERE ' . $where, $values);
        $total = (int) ($count->total ?? 0);

        $perPage = max(1, min(self::LIST_MAX_PER_PAGE, $perPage));
        $page = max(1, $page);

        $items = $this->db->select(
            'SELECT event_log.id, event_log.space_id, event_log.event_type,
                    event_log.category, event_log.severity, event_log.actor_id,
                    event_log.actor_type, event_log.subject_type, event_log.subject_id,
                    event_log.created_at,
                    (SELECT n.body
                       FROM notifications n
                      WHERE n.event_id = event_log.id
                      ORDER BY CASE
                                 WHEN event_log.actor_id IS NULL
                                   OR n.user_id <> event_log.actor_id THEN 0
                                 ELSE 1
                               END,
                               n.id
                      LIMIT 1) AS body
               FROM event_log
              WHERE ' . $where . '
              ORDER BY event_log.created_at DESC, event_log.id DESC
              LIMIT % OFFSET %',
            [...$values, $perPage, ($page - 1) * $perPage],
        );

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'pages' => $total === 0 ? 1 : (int) ceil($total / $perPage),
        ];
    }

    /**
     * Supprime par lots les événements plus anciens que la rétention du Space.
     *
     * `0` ou une valeur négative signifie « aucune limite » : rien n’est
     * supprimé. Le DELETE porte sur l’index `(space_id, created_at)` ; le nombre
     * de lots est borné pour ne pas monopoliser le CRON.
     */
    public function purge(int $spaceId, int $retentionDays): int
    {
        if ($spaceId <= 0 || $retentionDays <= 0) {
            return 0;
        }

        $deleted = 0;
        for ($batch = 0; $batch < self::PURGE_MAX_BATCHES; $batch++) {
            $removed = $this->db->execute(
                'DELETE FROM event_log
                 WHERE space_id = % AND created_at < NOW() - INTERVAL % DAY
                 ORDER BY id
                 LIMIT ' . self::PURGE_BATCH_SIZE,
                [$spaceId, $retentionDays],
            );

            $deleted += $removed;

            // Un lot incomplet signale la fin des lignes éligibles.
            if ($removed < self::PURGE_BATCH_SIZE) {
                break;
            }
        }

        return $deleted;
    }

    /**
     * Applique la rétention configurée par Space et retourne le total supprimé.
     *
     * La configuration de `plg_core` est lue une fois pour tous les Spaces ; une
     * valeur absente ou nulle conserve tout. La purge reste bornée par
     * `PURGE_MAX_BATCHES` pour ne pas monopoliser le hook horaire.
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
            $days = (int) ($params['event_log_retention_days'] ?? 0);

            // `0` = aucune limite : la purge ne s’exécute que sur une valeur positive.
            if ($days <= 0) {
                continue;
            }

            $deleted = $this->purge($spaceId, $days);
            if ($deleted <= 0) {
                continue;
            }

            $purged += $deleted;

            // Le nombre est écrit dans le message : le contexte borné se limite
            // aux identifiants. Aucun contenu d’événement n’est journalisé ici.
            $this->logInfo(
                sprintf('Purge automatique du journal d’événements : %d ligne(s) supprimée(s).', $deleted),
                ['space_id' => $spaceId],
                'EVENT_LOG_PURGE',
                'event',
            );
        }

        return $purged;
    }
}
