<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\WF;

use YTassy\Tycms\CoreExts\Core\Helper\TraitAllHelpers;
use YTassy\Tycms\Exceptions\NotFoundException;
use YTassy\Tycms\Plugins\Lms\Helpers\TraitLmsHelpers;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\WF\BaseWF;

/**
 * Validation et acceptation d'une leçon.
 *
 * Ces écritures portent sur le compte connecté : un visiteur peut lire une
 * leçon gratuite, mais ne valide ni n'accepte. Elles restent bornées par la
 * même visibilité que la page leçon (Space, publication, rôles, paiement).
 */
class WFLmsLessonProgress extends BaseWF
{
    use TraitAllHelpers;
    use TraitLmsHelpers;
    use TraitLmsWF;

    /**
     * Valide ou annule la validation d'une leçon.
     *
     * Le client envoie un booléen : « validée » ou « non validée ». Le statut
     * stocké n'est jamais une valeur libre fournie par le navigateur.
     *
     * @throws NotFoundException
     * @return array{lessonId:int,status:int,completedAt:?string}
     */
    public function setValidated(int $lessonId, bool $validated): array
    {
        $userId = $this->requireUser();
        $lesson = $this->wfLmsPublic->accessibleLesson($lessonId);

        if (!$validated) {
            $this->lmsProgressHelper->invalidateLesson($userId, (int) $lesson->id);

            return ['lessonId' => (int) $lesson->id, 'status' => 0, 'completedAt' => null];
        }

        $state = $this->lmsProgressHelper->validateLesson($userId, (int) $lesson->id);

        return [
            'lessonId' => (int) $lesson->id,
            'status' => $state['status'],
            'completedAt' => $state['completedAt'],
        ];
    }

    /**
     * Accepte les leçons préalables demandées par cette leçon.
     *
     * L'appel ne porte qu'un identifiant de leçon : la liste acceptée est relue
     * côté serveur, jamais fournie par le navigateur.
     *
     * @throws NotFoundException
     * @return array{lessonId:int,accepted:list<int>,pending:list<int>}
     */
    public function accept(int $lessonId): array
    {
        $userId = $this->requireUser();
        $lesson = $this->wfLmsPublic->accessibleLesson($lessonId);

        $required = $this->lmsPublicHelper->decodeIdList($lesson->required_lesson_ids);

        // Empreinte du contenu accepté, sans conserver le texte.
        $hashes = [];
        foreach ($this->lmsPublicHelper->lessonContents($required) as $requiredId => $content) {
            $hashes[(int) $requiredId] = hash('sha256', $content);
        }

        $accepted = $hashes === [] ? [] : $this->lmsProgressHelper->acceptLessons($userId, $hashes);

        $done = $this->lmsPublicHelper->acceptancesForLessons($userId, $required);

        return [
            'lessonId' => (int) $lesson->id,
            'accepted' => $accepted,
            'pending' => array_values(array_filter(
                $required,
                static fn (int $id): bool => !isset($done[$id]),
            )),
        ];
    }

    /**
     * Accepte la leçon courante elle-même.
     *
     * L'ancien formulaire des leçons acceptait la charte directement depuis
     * son contenu. Le portail d'une leçon accepte ses prérequis ; cette action
     * conserve le second usage avec la même empreinte de contenu.
     *
     * @throws NotFoundException
     * @return array{lessonId:int,accepted:list<int>,pending:list<int>}
     */
    public function acceptSelf(int $lessonId): array
    {
        $userId = $this->requireUser();
        $lesson = $this->wfLmsPublic->accessibleLesson($lessonId);

        $hashes = [];
        foreach ($this->lmsPublicHelper->lessonContents([(int) $lesson->id]) as $contentLessonId => $content) {
            $hashes[(int) $contentLessonId] = hash('sha256', $content);
        }

        $accepted = $hashes === [] ? [] : $this->lmsProgressHelper->acceptLessons($userId, $hashes);

        return ['lessonId' => (int) $lesson->id, 'accepted' => $accepted, 'pending' => []];
    }

    private function requireUser(): int
    {
        $userId = (int) ($this->session->getUserId() ?? 0);
        if ($userId === 0) {
            ExceptionResponse::throwDanger('Connectez-vous pour valider ou accepter une leçon.');
        }

        return $userId;
    }
}
