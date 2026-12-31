<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Traits;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\ExtensionServices;

/** Accès protégé aux services de l’API d’extension. */
trait TraitExtensionServices
{
    abstract protected function getExtensionService(string $contract): object;

    protected ExtensionServices $extensionServices {
        get => $this->getExtensionService(ExtensionServices::class);
    }
}
