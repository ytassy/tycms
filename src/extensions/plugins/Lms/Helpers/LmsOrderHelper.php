<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Helpers;

use YTassy\Tycms\Plugins\Lms\Models\LmsOrder;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;

/**
 * Commandes LMS d'un Space.
 *
 * Une commande ne se supprime pas : elle change de statut. L'accès payant se
 * déduit du statut `paid` et, s'il est renseigné, de `access_until`.
 */
class LmsOrderHelper extends BaseHelper
{
    /** @return list<object> */
    public function ordersForSpace(int $spaceId, ?string $status = null, ?int $courseId = null): array
    {
        $where = 'o.space_id = %';
        $params = [$spaceId];

        if ($status !== null) {
            $where .= ' AND o.status = %';
            $params[] = $status;
        }

        if ($courseId !== null) {
            $where .= ' AND o.course_id = %';
            $params[] = $courseId;
        }

        return $this->db->select(
            "SELECT o.id, o.user_id, o.buyer_email, o.course_id, o.status, o.amount, o.currency,
                    o.note, o.paid_at, o.access_until, o.created,
                    c.title AS course_title,
                    u.first_name, u.last_name, u.email
               FROM lms_orders o
               JOIN lms_courses c ON c.id = o.course_id
               LEFT JOIN users u ON u.id = o.user_id
              WHERE {$where}
              ORDER BY o.created DESC, o.id DESC
              LIMIT 1000",
            $params,
        );
    }

    /**
     * Compte visé par une commande, à partir d'un identifiant ou d'un e-mail.
     *
     * L'administrateur choisit un compte existant : une commande sans compte
     * n'ouvrirait aucun accès.
     */
    public function findUser(string $identifier): ?object
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        if (ctype_digit($identifier)) {
            return $this->db->selectOneOrNull(
                'SELECT id, email, first_name, last_name FROM users WHERE id = % LIMIT 1',
                [(int) $identifier],
            );
        }

        if (filter_var($identifier, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return $this->db->selectOneOrNull(
            'SELECT id, email, first_name, last_name FROM users WHERE email = % LIMIT 1',
            [$identifier],
        );
    }

    public function findOrder(int $orderId, int $spaceId): ?LmsOrder
    {
        return $this->db->selectOrmOneOrNull(
            LmsOrder::class,
            'SELECT * FROM lms_orders WHERE id = % AND space_id = %',
            [$orderId, $spaceId],
        );
    }

    /** Commande payée encore valable pour ce compte et ce cours. */
    public function paidOrderFor(int $courseId, int $userId, ?int $exceptOrderId = null): ?object
    {
        return $this->db->selectOneOrNull(
            "SELECT id FROM lms_orders
              WHERE course_id = % AND user_id = % AND status = 'paid'
                AND (access_until IS NULL OR access_until > UTC_TIMESTAMP())
                AND id <> %
              LIMIT 1",
            [$courseId, $userId, $exceptOrderId ?? 0],
        );
    }

    /** @param array<string,mixed> $values */
    public function createOrder(array $values, int $userId): LmsOrder
    {
        $this->db->execute(
            'INSERT INTO lms_orders
                (space_id, user_id, buyer_email, course_id, status, amount, currency, note,
                 paid_at, created_by, modified_by)
             VALUES (%, %, %, %, %, %, %, %, %, %, %)',
            [
                $values['space_id'], $values['user_id'], $values['buyer_email'], $values['course_id'],
                $values['status'], $values['amount'], $values['currency'], $values['note'],
                $values['status'] === 'paid' ? gmdate('Y-m-d H:i:s') : null,
                $userId, $userId,
            ],
        );

        $order = $this->db->selectOrmOneOrNull(
            LmsOrder::class,
            'SELECT * FROM lms_orders WHERE id = %',
            [(int) $this->db->getLastInsertId()],
        );
        if ($order === null) throw new \RuntimeException('Commande créée mais introuvable.');

        return $order;
    }

    public function updateStatus(LmsOrder $order, string $status, int $userId): LmsOrder
    {
        // `paid_at` garde la première date de paiement si la commande repasse en payée.
        $this->db->execute(
            'UPDATE lms_orders
                SET status = %, modified_by = %,
                    paid_at = CASE WHEN % = \'paid\' THEN COALESCE(paid_at, UTC_TIMESTAMP()) ELSE paid_at END
              WHERE id = %',
            [$status, $userId, $status, $order->id],
        );

        $updated = $this->db->selectOrmOneOrNull(LmsOrder::class, 'SELECT * FROM lms_orders WHERE id = %', [$order->id]);
        if ($updated === null) throw new \RuntimeException('Commande modifiée mais introuvable.');

        return $updated;
    }
}
