<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Role;

/** Contrôles ACL exposés aux extensions. */
interface Acl
{
    public function isRoot(): bool;

    public function hasGlobalPermission(string $permissionFullName, ?int $spaceId = null): bool;

    public function hasGlobalRole(int $roleId, ?int $spaceId = null): bool;

    /** @return list<int> */
    public function getSpacesHavingGlobalPermission(string|array $permissionsFullNames): array;

    /** @return array<int, Role> */
    public function getRoles(): array;

    public function userHasPermission(int $userId, string $permissionFullName, ?int $spaceId = null): bool;

    /** @return array<int, list<int>> */
    public function getUserGlobalRoles(): array;

    /** @return array<int, array<string, list<string>>> */
    public function getUserGlobalPermissions(bool $flat = false): array;
}
