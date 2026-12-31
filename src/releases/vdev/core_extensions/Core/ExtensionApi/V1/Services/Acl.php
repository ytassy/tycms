<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

/** Contrôles ACL exposés aux extensions. */
interface Acl
{
    public function isRoot(): bool;

    public function hasGlobalPermission(string $permissionFullName, int $spaceId): bool;

    public function hasGlobalRole(int $roleId, int $spaceId): bool;

    /** @return list<int> */
    public function getSpacesHavingGlobalPermission(string|array $permissionsFullNames): array;
}
