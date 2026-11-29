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
