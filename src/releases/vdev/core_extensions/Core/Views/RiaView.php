<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Views;

use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreSharedHelpers;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\RiaView as PublicRiaView;

/** Base interne des vues RIA Core, avec accès aux helpers historiques. */
class RiaView extends PublicRiaView
{
    use TraitCoreSharedHelpers;

    protected function translate(?string $code = null): string
    {
        return $this->_($code);
    }
}
