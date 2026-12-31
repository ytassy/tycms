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
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam2;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;

/**
 * API d'administration des commandes LMS.
 *
 * Chaque action exige la permission `plg_lms__ORDERS` dans le Space courant ;
 * le WF refait le contrôle et borne les statuts acceptés.
 */
#[Controller(name: 'administrator_api_lms_orders_', isApi: true, path: 'administrator/api/lms/orders')]
#[SecurityDoNotCheckPatterns]
class LmsOrdersApiController extends BaseController
{
    use TraitLmsWF;

    #[ControllerMethod(name: 'list', path: 'list')]
    #[Acl(globalPermission: Permissions::ORDERS)]
    #[ControllerParam1(name: 'status', required: false, varType: VarType::STRING)]
    #[ControllerParam2(name: 'course_id', required: false, varType: VarType::INT)]
    public function list(?string $status = null, ?int $course_id = null): ApiResponse
    {
        // Une liste brute serait convertie en objet par les clés de ApiResponse.
        return new ApiResponse(['items' => $this->wfLmsOrders->listOrders($status, $course_id)]);
    }

    #[ControllerMethod(name: 'create', path: 'create', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::ORDERS)]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function create(object $data): ApiResponse
    {
        return new ApiResponse($this->wfLmsOrders->create($data));
    }

    #[ControllerMethod(name: 'status', path: 'status', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::ORDERS)]
    #[ControllerParam1(name: 'id', required: true, varType: VarType::INT)]
    #[ControllerParam2(name: 'status', required: true, varType: VarType::STRING)]
    public function status(int $id, string $status): ApiResponse
    {
        return new ApiResponse($this->wfLmsOrders->setStatus($id, $status));
    }
}
