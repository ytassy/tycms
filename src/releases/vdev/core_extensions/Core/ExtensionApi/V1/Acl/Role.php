<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl;

/** Projection publique d’un rôle ACL. */
final readonly class Role
{
    public function __construct(
        public int $id,
        public string $name,
        public int $space_id,
        public ?string $space_title = null,
    ) {
    }
}
