<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Helper;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\Form\Models\FormResponse;

/**
 * Accès SQL aux réponses.
 *
 * Le helper n'accorde aucun droit : le WF a déjà autorisé la lecture ou la
 * création. Les valeurs restent des chaînes JSON brutes.
 */
final class FormResponseHelper extends BaseHelper
{
    public function findById(int $id): ?FormResponse
    {
        return $this->db->selectOrmOneOrNull(
            FormResponse::class,
            'SELECT * FROM form_responses WHERE id = % LIMIT 1',
            [$id],
        );
    }

    public function findByIdForUpdate(int $id): ?FormResponse
    {
        return $this->db->selectOrmOneOrNull(
            FormResponse::class,
            'SELECT * FROM form_responses WHERE id = % LIMIT 1 FOR UPDATE',
            [$id],
        );
    }

    public function findByTokenHash(string $tokenHash): ?FormResponse
    {
        return $this->db->selectOrmOneOrNull(
            FormResponse::class,
            'SELECT * FROM form_responses WHERE submission_token_hash = % LIMIT 1',
            [$tokenHash],
        );
    }

    /** Réponse soumise d'un compte pour un formulaire, si la cardinalité l'interdit. */
    public function findSubmittedByRespondent(int $formId, int $respondentUserId): ?FormResponse
    {
        return $this->db->selectOrmOneOrNull(
            FormResponse::class,
            "SELECT * FROM form_responses
             WHERE form_id = % AND respondent_user_id = % AND status = 'submitted'
             LIMIT 1",
            [$formId, $respondentUserId],
        );
    }

    /**
     * Nombre de réponses par statut, pour le rapport de migration.
     *
     * @return array{draft: int, submitted: int, total: int}
     */
    public function countByFormId(int $formId): array
    {
        $rows = $this->db->select(
            'SELECT status, COUNT(*) AS total FROM form_responses WHERE form_id = % GROUP BY status',
            [$formId],
        );

        $counts = ['draft' => 0, 'submitted' => 0, 'total' => 0];

        foreach ($rows as $row) {
            $status = (string) $row->status;

            if (array_key_exists($status, $counts)) {
                $counts[$status] = (int) $row->total;
                $counts['total'] += (int) $row->total;
            }
        }

        return $counts;
    }

    /**
     * Réponses d'un formulaire pour l'analyse de migration, sans verrou.
     *
     * @return list<FormResponse>
     */
    public function listByFormId(int $formId, int $limit, int $offset): array
    {
        return $this->db->selectOrm(
            FormResponse::class,
            'SELECT * FROM form_responses WHERE form_id = % ORDER BY id ASC LIMIT % OFFSET %',
            [$formId, $limit, $offset],
        );
    }

    /**
     * Réponses verrouillées pour l'écriture de migration.
     *
     * @return list<FormResponse>
     */
    public function listByFormIdForUpdate(int $formId, int $limit, int $offset): array
    {
        return $this->db->selectOrm(
            FormResponse::class,
            'SELECT * FROM form_responses WHERE form_id = % ORDER BY id ASC LIMIT % OFFSET % FOR UPDATE',
            [$formId, $limit, $offset],
        );
    }

    /** Change la version d'une réponse sans toucher à sa date de soumission. */
    public function migrate(
        int $responseId,
        int $versionId,
        string $answers,
        ?int $actorId,
    ): void {
        $this->db->execute(
            'UPDATE form_responses
             SET version_id = %, answers = %, evaluation = NULL,
                 evaluation_algorithm_version = NULL, updated = now(), updated_by = %
             WHERE id = %',
            [$versionId, $answers, $actorId, $responseId],
        );
    }

    /**
     * Liste paginée pour l'administration, avec filtres bornés.
     *
     * @param array{status?: ?string, respondent_id?: ?int, date_from?: ?string, date_to?: ?string} $filters
     * @return list<FormResponse>
     */
    public function listForAdmin(int $formId, array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->adminWhere($formId, $filters);
        $params[] = $limit;
        $params[] = $offset;

        return $this->db->selectOrm(
            FormResponse::class,
            'SELECT * FROM form_responses WHERE ' . $where
                . ' ORDER BY COALESCE(submitted_at, created) DESC, id DESC LIMIT % OFFSET %',
            $params,
        );
    }

    /**
     * @param array{status?: ?string, respondent_id?: ?int, date_from?: ?string, date_to?: ?string} $filters
     */
    public function countForAdmin(int $formId, array $filters): int
    {
        [$where, $params] = $this->adminWhere($formId, $filters);
        $row = $this->db->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM form_responses WHERE ' . $where,
            $params,
        );

        return $row === null ? 0 : (int) $row->total;
    }

    /** Supprime une réponse déjà autorisée par le WF. */
    public function delete(int $responseId): void
    {
        $this->db->execute('DELETE FROM form_responses WHERE id = %', [$responseId]);
    }

    /**
     * @param array{status?: ?string, respondent_id?: ?int, date_from?: ?string, date_to?: ?string} $filters
     * @return array{0: string, 1: list<mixed>}
     */
    private function adminWhere(int $formId, array $filters): array
    {
        $where = ['form_id = %'];
        $params = [$formId];
        $status = $filters['status'] ?? null;

        if ($status === 'draft' || $status === 'submitted') {
            $where[] = 'status = %';
            $params[] = $status;
        }

        $respondentId = $filters['respondent_id'] ?? null;

        if (is_int($respondentId) && $respondentId > 0) {
            $where[] = 'respondent_user_id = %';
            $params[] = $respondentId;
        }

        $dateFrom = $filters['date_from'] ?? null;

        if (is_string($dateFrom) && $dateFrom !== '') {
            $where[] = 'COALESCE(submitted_at, created) >= %';
            $params[] = $dateFrom . ' 00:00:00';
        }

        $dateTo = $filters['date_to'] ?? null;

        if (is_string($dateTo) && $dateTo !== '') {
            $where[] = 'COALESCE(submitted_at, created) <= %';
            $params[] = $dateTo . ' 23:59:59';
        }

        return [implode(' AND ', $where), $params];
    }

    public function insert(FormResponse $response): int
    {
        $this->db->execute(
            'INSERT INTO form_responses
             (space_id, form_id, version_id, respondent_user_id, status, answers,
              evaluation, evaluation_algorithm_version, submission_token_hash,
              submitted_at, created, created_by)
             VALUES (%, %, %, %, %, %, %, %, %, %, %, %)',
            [
                $response->space_id,
                $response->form_id,
                $response->version_id,
                $response->respondent_user_id,
                $response->status,
                $response->answers,
                $response->evaluation,
                $response->evaluation_algorithm_version,
                $response->submission_token_hash,
                $response->submitted_at,
                $response->created,
                $response->created_by,
            ],
        );

        return $this->db->getLastInsertId();
    }

    public function updateAnswers(int $responseId, string $answers, ?int $actorId): void
    {
        $this->db->execute(
            'UPDATE form_responses
             SET answers = %, updated = now(), updated_by = %
             WHERE id = %',
            [$answers, $actorId, $responseId],
        );
    }
}
