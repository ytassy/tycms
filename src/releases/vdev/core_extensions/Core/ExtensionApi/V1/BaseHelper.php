<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Traits\TraitExtensionServices;
use YTassy\Tycms\WF\BaseHelper as WFBaseHelper;

/** Base des helpers d’extension, avec accès aux services versionnés. */
class BaseHelper extends WFBaseHelper
{
    use TraitExtensionServices;
}
