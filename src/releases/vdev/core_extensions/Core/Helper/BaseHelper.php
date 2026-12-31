<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper;

use YTassy\Tycms\WF\BaseHelper as WFBaseHelper;

/** Base interne des helpers Core, avec accès aux helpers historiques. */
class BaseHelper extends WFBaseHelper
{
    use TraitCoreSharedHelpers;
}
