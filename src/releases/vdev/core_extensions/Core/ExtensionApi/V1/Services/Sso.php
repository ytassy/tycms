<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Sso\LoginProvider;

/** Fournisseurs de connexion SSO disponibles pour un Space. */
interface Sso
{
    /** @return list<LoginProvider> */
    public function getLoginProviders(int $spaceId): array;
}
