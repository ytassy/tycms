<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Users;

/** Projection publique d’un compte utilisateur. */
final readonly class User
{
    public function __construct(
        public int $id,
        public int $space_id,
        public string $type,
        public string $first_name,
        public string $last_name,
        public string $email,
        public bool $email_verified,
        public ?string $timezone,
        public bool $blocked,
    ) {
    }
}
