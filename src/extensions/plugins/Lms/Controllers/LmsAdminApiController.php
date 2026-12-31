<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Controllers;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\AnnotationsController\Acl;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseController;
use YTassy\Tycms\CoreExts\Security\ExtensionApi\V1\AnnotationsController\SecurityDoNotCheckPatterns;
use YTassy\Tycms\Plugins\Lms\Permissions;
use YTassy\Tycms\Plugins\Lms\WF\TraitLmsWF;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam1;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;

/**
 * API d'administration du catalogue LMS.
 *
 * Les contenus éditoriaux (titres localisés, descriptions, images) peuvent
 * contenir des motifs bloqués par le WAF : le WF contrôle les types, les
 * tailles et les appartenances avant toute écriture.
 */
#[Controller(name: 'administrator_api_lms_', isApi: true, path: 'administrator/api/lms')]
#[SecurityDoNotCheckPatterns]
class LmsAdminApiController extends BaseController
{
    use TraitLmsWF;

    #[ControllerMethod(name: 'directory', path: 'directory')]
    #[Acl(globalPermission: Permissions::VIEW)]
    public function directory(): ApiResponse
    {
        return new ApiResponse($this->wfLmsCatalogue->directory());
    }

    #[ControllerMethod(name: 'save_category', path: 'categories/save', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::EDIT)]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function saveCategory(object $data): ApiResponse
    {
        return new ApiResponse($this->wfLmsCatalogue->saveCategory($data));
    }

    #[ControllerMethod(name: 'delete_category', path: 'categories/delete', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::EDIT)]
    #[ControllerParam1(name: 'id', required: true, varType: VarType::INT)]
    public function deleteCategory(int $id): ApiResponse
    {
        $this->wfLmsCatalogue->deleteCategory($id);
        return new ApiResponse(['deleted' => true]);
    }

    #[ControllerMethod(name: 'purge_category', path: 'categories/purge', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::EDIT)]
    #[ControllerParam1(name: 'id', required: true, varType: VarType::INT)]
    public function purgeCategory(int $id): ApiResponse
    {
        $this->wfLmsCatalogue->purgeCategory($id);
        return new ApiResponse(['deleted' => true, 'purged' => true]);
    }

    #[ControllerMethod(name: 'save_course', path: 'courses/save', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::EDIT)]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function saveCourse(object $data): ApiResponse
    {
        return new ApiResponse($this->wfLmsCatalogue->saveCourse($data));
    }

    #[ControllerMethod(name: 'delete_course', path: 'courses/delete', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::EDIT)]
    #[ControllerParam1(name: 'id', required: true, varType: VarType::INT)]
    public function deleteCourse(int $id): ApiResponse
    {
        $this->wfLmsCatalogue->deleteCourse($id);
        return new ApiResponse(['deleted' => true]);
    }

    #[ControllerMethod(name: 'purge_course', path: 'courses/purge', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::EDIT)]
    #[ControllerParam1(name: 'id', required: true, varType: VarType::INT)]
    public function purgeCourse(int $id): ApiResponse
    {
        $this->wfLmsCatalogue->purgeCourse($id);
        return new ApiResponse(['deleted' => true, 'purged' => true]);
    }

    #[ControllerMethod(name: 'save_topic', path: 'topics/save', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::EDIT)]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function saveTopic(object $data): ApiResponse
    {
        return new ApiResponse($this->wfLmsCatalogue->saveTopic($data));
    }

    #[ControllerMethod(name: 'delete_topic', path: 'topics/delete', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::EDIT)]
    #[ControllerParam1(name: 'id', required: true, varType: VarType::INT)]
    public function deleteTopic(int $id): ApiResponse
    {
        $this->wfLmsCatalogue->deleteTopic($id);
        return new ApiResponse(['deleted' => true]);
    }

    #[ControllerMethod(name: 'purge_topic', path: 'topics/purge', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::EDIT)]
    #[ControllerParam1(name: 'id', required: true, varType: VarType::INT)]
    public function purgeTopic(int $id): ApiResponse
    {
        $this->wfLmsCatalogue->purgeTopic($id);
        return new ApiResponse(['deleted' => true, 'purged' => true]);
    }

    #[ControllerMethod(name: 'read_lesson', path: 'lessons/read')]
    #[Acl(globalPermission: Permissions::VIEW)]
    #[ControllerParam1(name: 'id', required: true, varType: VarType::INT)]
    public function readLesson(int $id): ApiResponse
    {
        return new ApiResponse($this->wfLmsCatalogue->readLesson($id));
    }

    #[ControllerMethod(name: 'save_lesson', path: 'lessons/save', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::EDIT)]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function saveLesson(object $data): ApiResponse
    {
        return new ApiResponse($this->wfLmsCatalogue->saveLesson($data));
    }

    #[ControllerMethod(name: 'delete_lesson', path: 'lessons/delete', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::EDIT)]
    #[ControllerParam1(name: 'id', required: true, varType: VarType::INT)]
    public function deleteLesson(int $id): ApiResponse
    {
        $this->wfLmsCatalogue->deleteLesson($id);
        return new ApiResponse(['deleted' => true]);
    }

    #[ControllerMethod(name: 'purge_lesson', path: 'lessons/purge', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::EDIT)]
    #[ControllerParam1(name: 'id', required: true, varType: VarType::INT)]
    public function purgeLesson(int $id): ApiResponse
    {
        $this->wfLmsCatalogue->purgeLesson($id);
        return new ApiResponse(['deleted' => true, 'purged' => true]);
    }

    #[ControllerMethod(name: 'acceptances', path: 'acceptances')]
    #[Acl(globalPermission: Permissions::ACCEPTANCES)]
    public function acceptances(): ApiResponse
    {
        // Une liste brute serait convertie en objet par les clés de ApiResponse.
        return new ApiResponse(['items' => $this->wfLmsCatalogue->acceptances()]);
    }
}
