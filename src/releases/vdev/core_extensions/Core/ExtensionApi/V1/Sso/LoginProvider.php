<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Sso;

/** Projection publique d’un fournisseur de connexion SSO. */
final readonly class LoginProvider
{
    public function __construct(
        public int $id,
        public string $name,
        public string $protocol,
        public ?string $authorizationEndpoint,
    ) {
    }
}
