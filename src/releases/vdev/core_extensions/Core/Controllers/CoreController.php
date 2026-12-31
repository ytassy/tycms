<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Controllers;

use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreSharedHelpers;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseController as PublicBaseController;

/** Base interne des contrôleurs Core, avec accès aux helpers historiques. */
class CoreController extends PublicBaseController
{
    use TraitCoreSharedHelpers;
}
