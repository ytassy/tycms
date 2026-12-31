<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Job;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Traits\TraitCoreServices;

/**
 * Base publique des handlers de job.
 *
 * Un handler n'est pas un helper de couche : c'est l'exécution différée d'une
 * opération métier fournie par une extension. Il reçoit les services publics
 * par TraitCoreServices.
 */
abstract class BaseJobHandler extends BaseApplicationItem implements IJobHandler
{
    use TraitCoreServices;
}
