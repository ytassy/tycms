<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Job;

use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreSharedHelpers;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Job\BaseJobHandler as PublicBaseJobHandler;

/** Base interne des handlers de job Core, avec accès aux helpers historiques. */
abstract class BaseJobHandler extends PublicBaseJobHandler
{
    use TraitCoreSharedHelpers;
}
