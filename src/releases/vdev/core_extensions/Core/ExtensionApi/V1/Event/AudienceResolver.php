<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event;

/** Résolution bornée d'une audience d'événement. */
interface AudienceResolver
{
    /** @return list<int> */
    public function usersWithGlobalPermission(string $permission, int $spaceId, int $limit): array;

    /** @return list<int> */
    public function usersWithPermissionOnObject(
        string $permission,
        string $extension,
        string $object,
        int $objectId,
        int $spaceId,
        int $limit,
    ): array;

    /** @return list<int> */
    public function usersWithGlobalRole(int $roleId, int $spaceId, int $limit): array;

    /** @return list<int> */
    public function usersWithRoleOnObject(
        int $roleId,
        string $extension,
        string $object,
        int $objectId,
        int $spaceId,
        int $limit,
    ): array;
}
