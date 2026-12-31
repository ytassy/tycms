<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Controllers\Admin;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\AnnotationsController\Acl;
use YTassy\Tycms\CoreExts\Core\Controllers\CoreController;
use YTassy\Tycms\CoreExts\Core\WF\TraitWF;
use YTassy\Tycms\CoreExts\Security\ExtensionApi\V1\AnnotationsController\SecurityDoNotCheckPatterns;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam1;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam2;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam3;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam4;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam5;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;

/**
 * API d'administration des redirections du Space courant.
 *
 * Les chemins et destinations sont des données éditoriales : le WAF ne doit pas
 * confondre une URL interne avec une attaque. Le WF contrôle le Space réel et
 * la permission.
 */
#[Controller(name: 'administrator_api_redirects_', isApi: true, path: 'administrator/api/redirects')]
#[SecurityDoNotCheckPatterns]
final class AdminRedirectController extends CoreController
{
    use TraitWF;

    #[ControllerMethod(name: 'list', path: '')]
    #[Acl(globalPermission: Permissions::REDIRECT_MANAGE)]
    public function list(): ApiResponse
    {
        return new ApiResponse($this->wfRedirect->listForCurrentSpace());
    }

    #[ControllerMethod(name: 'save', path: 'save', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::REDIRECT_MANAGE)]
    #[ControllerParam1(name: 'id', required: false, varType: VarType::INT)]
    #[ControllerParam2(name: 'source', required: true, varType: VarType::STRING)]
    #[ControllerParam3(name: 'target', required: true, varType: VarType::STRING)]
    #[ControllerParam4(name: 'status', required: true, varType: VarType::INT)]
    #[ControllerParam5(name: 'active', required: true, varType: VarType::BOOL)]
    public function save(?int $id, string $source, string $target, int $status, bool $active): ApiResponse
    {
        return new ApiResponse($this->wfRedirect->save(
            $id,
            (object) ['source' => $source, 'target' => $target, 'status' => $status, 'active' => $active],
        ));
    }

    #[ControllerMethod(name: 'delete', path: 'delete', methods: [RequestMethod::POST])]
    #[Acl(globalPermission: Permissions::REDIRECT_MANAGE)]
    #[ControllerParam1(name: 'id', required: true, varType: VarType::INT)]
    public function delete(int $id): ApiResponse
    {
        $this->wfRedirect->delete($id);
        return new ApiResponse(['deleted' => true]);
    }
}
