<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\AnnotationsOrm;

use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY)]
class Acl
{
    public function __construct(
        public readonly ?int $spaceId = null,
        public readonly ?string $globalPermission = null,
        public readonly ?int $globalRole = null,
    ) {
    }
}
