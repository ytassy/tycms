<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\WF;

use YTassy\Tycms\CoreExts\Core\Helper\TraitAllHelpers;
use YTassy\Tycms\Plugins\Lms\Helpers\TraitLmsHelpers;
use YTassy\Tycms\Plugins\Lms\Models\LmsOrder;
use YTassy\Tycms\Plugins\Lms\Permissions;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\WF\BaseWF;

/**
 * Commandes LMS du Space courant.
 *
 * L'accès payant est permanent : `access_until` reste vide. Un remboursement
 * ou une annulation révoque l'accès, parce que seule une commande `paid` compte.
 */
class WFLmsOrders extends BaseWF
{
    use TraitAllHelpers;
    use TraitLmsHelpers;
    use TraitLmsWF;

    private const STATUSES = ['pending', 'paid', 'refunded', 'canceled'];

    /** @return list<array<string,mixed>> */
    public function listOrders(?string $status = null, ?int $courseId = null): array
    {
        $space = $this->currentSpace();
        $this->assertCanManageOrders($space->id);

        $status = $status !== null && in_array($status, self::STATUSES, true) ? $status : null;

        return array_map(
            fn (object $row): array => $this->serialize($row),
            $this->lmsOrderHelper->ordersForSpace($space->id, $status, $courseId),
        );
    }

    /** @return array{id:int,item:array<string,mixed>} */
    public function create(object $data): array
    {
        $space = $this->currentSpace();
        $this->assertCanManageOrders($space->id);

        $courseId = (int) ($data->courseId ?? 0);
        $course = $courseId > 0 ? $this->lmsCatalogueHelper->findCourse($courseId, $space->id) : null;
        if ($course === null) {
            ExceptionResponse::throwWarning('Le cours de la commande est introuvable dans cet espace.');
        }

        $user = $this->lmsOrderHelper->findUser((string) ($data->account ?? ''));
        if ($user === null) {
            ExceptionResponse::throwWarning('Choisissez un compte existant : identifiant ou adresse e-mail.');
        }

        $status = (string) ($data->status ?? 'paid');
        if (!in_array($status, self::STATUSES, true)) {
            ExceptionResponse::throwWarning('Le statut de la commande est invalide.');
        }

        $amount = round((float) ($data->amount ?? $course->price), 2);
        if ($amount < 0) {
            ExceptionResponse::throwWarning('Le montant ne peut pas être négatif.');
        }

        // Une seule commande payée valable par compte et par cours.
        if ($status === 'paid' && $this->lmsOrderHelper->paidOrderFor((int) $course->id, (int) $user->id) !== null) {
            ExceptionResponse::throwWarning('Ce compte a déjà une commande payée pour ce cours.');
        }

        $order = $this->lmsOrderHelper->createOrder([
            'space_id' => $space->id,
            'user_id' => (int) $user->id,
            'buyer_email' => (string) $user->email,
            'course_id' => (int) $course->id,
            'status' => $status,
            'amount' => $amount,
            'currency' => (string) $course->currency,
            'note' => $this->nullableString($data->note ?? null, 5000),
        ], (int) ($this->session->getUserId() ?? 0));

        return ['id' => (int) $order->id, 'item' => $this->reload((int) $order->id, $space->id)];
    }

    /** @return array{id:int,item:array<string,mixed>} */
    public function setStatus(int $orderId, string $status): array
    {
        $space = $this->currentSpace();
        $this->assertCanManageOrders($space->id);

        if (!in_array($status, self::STATUSES, true)) {
            ExceptionResponse::throwWarning('Le statut de la commande est invalide.');
        }

        $order = $this->lmsOrderHelper->findOrder($orderId, $space->id);
        if ($order === null) {
            ExceptionResponse::throwWarning('Cette commande est introuvable dans cet espace.');
        }

        // Repasser en payée ne doit pas contourner la règle d'unicité.
        if ($status === 'paid' && $order->user_id !== null
            && $this->lmsOrderHelper->paidOrderFor((int) $order->course_id, (int) $order->user_id, $order->id) !== null) {
            ExceptionResponse::throwWarning('Ce compte a déjà une commande payée pour ce cours.');
        }

        $updated = $this->lmsOrderHelper->updateStatus($order, $status, (int) ($this->session->getUserId() ?? 0));

        return ['id' => (int) $updated->id, 'item' => $this->reload((int) $updated->id, $space->id)];
    }

    /** @return array<string,mixed> */
    private function reload(int $orderId, int $spaceId): array
    {
        foreach ($this->lmsOrderHelper->ordersForSpace($spaceId) as $row) {
            if ((int) $row->id === $orderId) {
                return $this->serialize($row);
            }
        }

        ExceptionResponse::throwWarning('Cette commande est introuvable dans cet espace.');
    }

    /** @return array<string,mixed> */
    private function serialize(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'courseId' => (int) $row->course_id,
            'courseTitle' => $row->course_title,
            'userId' => $row->user_id === null ? null : (int) $row->user_id,
            'accountName' => trim(($row->first_name ?? '') . ' ' . ($row->last_name ?? '')),
            'accountEmail' => $row->email ?? $row->buyer_email,
            'status' => (string) $row->status,
            'amount' => (float) $row->amount,
            'currency' => (string) $row->currency,
            'note' => $row->note,
            'paidAt' => $row->paid_at,
            'accessUntil' => $row->access_until,
            'created' => $row->created,
        ];
    }

    private function nullableString(mixed $value, int $maxLength): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }

        if (mb_strlen($value) > $maxLength) {
            ExceptionResponse::throwWarning('La note de la commande est trop longue.');
        }

        return $value;
    }

    private function currentSpace(): object
    {
        $space = $this->coreSpaceHelper->getCurrentSpace();
        if ($space === null) {
            ExceptionResponse::throwDanger('Aucun espace courant.');
        }

        return $space;
    }

    private function assertCanManageOrders(int $spaceId): void
    {
        if (!$this->coreAclHelper->hasGlobalPermission(Permissions::ORDERS, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne pouvez pas gérer les commandes de cet espace.');
        }
    }
}
