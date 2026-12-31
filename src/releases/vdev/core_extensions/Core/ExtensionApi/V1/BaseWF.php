<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Traits\TraitCoreServices;
use YTassy\Tycms\WF\BaseWF as WFBaseWF;

/** Base des workflows d’extension, avec accès aux services versionnés. */
class BaseWF extends WFBaseWF
{
    use TraitCoreServices;
}
