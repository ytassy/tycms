<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Role;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Spaces\Space;

/** Lecture des Spaces accessibles à la requête courante. */
interface Spaces
{
    public function getCurrentSpace(): Space;

    public function getSpace(?int $spaceId = null): ?Space;

    /** @return list<int> */
    public function getSpaceIdsWithParents(?int $spaceId = null): array;

    /** @return array<int, ?int> */
    public function getSpaceParentIds(): array;

    /** @return array<int, Role> */
    public function getRolesForSpace(?int $spaceId = null): array;

    /** @param array<int> $spaceIds
     *  @return array<int, Space> */
    public function getSpacesByIds(array $spaceIds): array;

    /** @return array<int, Space> */
    public function getAllSpacesByIds(): array;

    public function getMediasDir(int $spaceId): ?string;

    /** @return list<int> */
    public function getAllSpaceIds(): array;
}
