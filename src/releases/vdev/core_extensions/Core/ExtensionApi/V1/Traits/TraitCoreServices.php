<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Traits;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\CoreServices;

/** Accès protégé aux services de l’API d’extension. */
trait TraitCoreServices
{
    abstract protected function getExtensionService(string $contract): object;

    protected CoreServices $coreServices {
        get => $this->getExtensionService(CoreServices::class);
    }
}
