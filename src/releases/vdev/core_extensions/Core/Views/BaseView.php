<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Views;

use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreSharedHelpers;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseView as PublicBaseView;

/** Base interne des vues Core, avec accès aux helpers historiques. */
class BaseView extends PublicBaseView
{
    use TraitCoreSharedHelpers;

    protected function translate(?string $code = null): string
    {
        return $this->_($code);
    }
}
