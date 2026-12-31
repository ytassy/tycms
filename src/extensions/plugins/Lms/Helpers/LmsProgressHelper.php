<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Helpers;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;

/**
 * Écriture de la progression et des acceptations d'un compte.
 *
 * Les deux opérations sont idempotentes : revalider une leçon ou repréciser
 * une acceptation met à jour la ligne existante au lieu d'en créer une
 * seconde. Aucune donnée de contenu n'est conservée, seulement une empreinte.
 */
class LmsProgressHelper extends BaseHelper
{
    /**
     * Marque une leçon comme validée.
     *
     * @return array{status:int,completedAt:string}
     */
    public function validateLesson(int $userId, int $lessonId): array
    {
        $this->db->execute(
            'INSERT INTO lms_lesson_progress (user_id, lesson_id, status, completed_at)
             VALUES (%, %, 1, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE status = 1, completed_at = UTC_TIMESTAMP()',
            [$userId, $lessonId],
        );

        $row = $this->db->selectOneOrNull(
            'SELECT status, completed_at FROM lms_lesson_progress WHERE user_id = % AND lesson_id = %',
            [$userId, $lessonId],
        );

        return [
            'status' => (int) ($row->status ?? 1),
            'completedAt' => (string) ($row->completed_at ?? ''),
        ];
    }

    /**
     * Annule la validation d'une leçon.
     *
     * L'absence de ligne signifie « non commencée » : l'annulation supprime la
     * ligne plutôt que d'écrire un statut particulier.
     */
    public function invalidateLesson(int $userId, int $lessonId): void
    {
        $this->db->execute(
            'DELETE FROM lms_lesson_progress WHERE user_id = % AND lesson_id = %',
            [$userId, $lessonId],
        );
    }

    /**
     * Enregistre l'acceptation des leçons demandées.
     *
     * La preuve reste minimale : compte, leçon, date et empreinte du contenu
     * accepté. L'adresse IP et l'agent sont laissés vides pour ne pas
     * collecter de données personnelles supplémentaires.
     *
     * @param array<int,string> $contentHashes empreinte du contenu indexée par leçon
     * @return list<int> leçons acceptées lors de cet appel
     */
    public function acceptLessons(int $userId, array $contentHashes): array
    {
        $accepted = [];

        foreach ($contentHashes as $lessonId => $hash) {
            $lessonId = (int) $lessonId;

            $existing = $this->db->selectOneOrNull(
                'SELECT id FROM lms_lesson_acceptances WHERE user_id = % AND lesson_id = %',
                [$userId, $lessonId],
            );

            if ($existing !== null) {
                continue;
            }

            $this->db->execute(
                'INSERT INTO lms_lesson_acceptances (user_id, lesson_id, accepted_at, content_hash)
                 VALUES (%, %, UTC_TIMESTAMP(), %)',
                [$userId, $lessonId, $hash],
            );

            $accepted[] = $lessonId;
        }

        return $accepted;
    }
}
