<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Controllers;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseController;
use YTassy\Tycms\Plugins\Lms\WF\TraitLmsWF;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam1;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam2;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;

/**
 * Écritures de progression d'une leçon, appelées par les composants publics.
 *
 * Le runner vérifie le jeton CSRF des routes API pour toute méthode autre que
 * GET : le client commun envoie l'en-tête `X-CSRF-Token`. Un visiteur non
 * connecté n'écrit rien en base ; ses coches restent dans le navigateur et le
 * WF refuse l'appel.
 */
#[Controller(name: 'lms_lesson_api_', isApi: true, path: 'lms/api/lesson')]
final class LmsLessonApiController extends BaseController
{
    use TraitLmsWF;

    #[ControllerMethod(name: 'progress', path: 'progress', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'lesson_id', required: true, varType: VarType::INT)]
    #[ControllerParam2(name: 'validated', required: false, varType: VarType::BOOL)]
    public function progress(int $lesson_id, ?bool $validated = true): ApiResponse
    {
        return new ApiResponse($this->wfLmsLessonProgress->setValidated($lesson_id, $validated ?? true));
    }

    #[ControllerMethod(name: 'acceptance', path: 'acceptance', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'lesson_id', required: true, varType: VarType::INT)]
    public function acceptance(int $lesson_id): ApiResponse
    {
        return new ApiResponse($this->wfLmsLessonProgress->accept($lesson_id));
    }

    #[ControllerMethod(name: 'accept_self', path: 'accept-self', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'lesson_id', required: true, varType: VarType::INT)]
    public function acceptSelf(int $lesson_id): ApiResponse
    {
        return new ApiResponse($this->wfLmsLessonProgress->acceptSelf($lesson_id));
    }
}
