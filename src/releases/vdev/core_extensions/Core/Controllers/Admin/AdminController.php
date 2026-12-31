<?php

namespace YTassy\Tycms\CoreExts\Core\Controllers\Admin;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\AnnotationsController\Acl;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\CoreExts\Core\Controllers\CoreController;
use YTassy\Tycms\CoreExts\Core\Views\Admin\AdminView;
use YTassy\Tycms\CoreExts\Core\WF\TraitWF;

#[Controller(name: "Administrator", isApi: false, path: "administrator")]
class AdminController extends CoreController
{
    use TraitWF;


    #[ControllerMethod(name: "Home", path: "")]
    public function home()
    {
        return $this->getViewResponse(new AdminView(
            $this,
            $this->wfAdminExtensions->canEditAnyConfiguration(),
        ));
    }

}
