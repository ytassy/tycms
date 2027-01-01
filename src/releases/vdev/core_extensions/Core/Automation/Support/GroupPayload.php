<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Support;

/** Projection stable d'un groupe et de ses espaces pour le langage de scénarios. */
final class GroupPayload
{
    /**
     * @param array<string, mixed> $group
     * @return array<string, mixed>
     */
    public static function map(array $group): array
    {
        $roles = [];

        foreach (is_array($group['roles'] ?? null) ? $group['roles'] : [] as $role) {
            if (!is_array($role)) {
                continue;
            }

            $roles[] = [
                'id' => (int) ($role['id'] ?? 0),
                'name' => (string) ($role['name'] ?? ''),
                'spaceId' => (int) ($role['space_id'] ?? 0),
                'type' => (int) ($role['type'] ?? 0),
            ];
        }

        return [
            'id' => (int) ($group['id'] ?? 0),
            'spaceId' => (int) ($group['space_id'] ?? 0),
            'spaceTitle' => (string) ($group['space_title'] ?? ''),
            'parentId' => isset($group['parent_id']) ? (int) $group['parent_id'] : null,
            'name' => (string) ($group['name'] ?? ''),
            'description' => (string) ($group['description'] ?? ''),
            'technicalName' => $group['technical_name'] ?? null,
            'roles' => $roles,
            'roleIds' => array_map(
                static fn (mixed $roleId): int => (int) $roleId,
                is_array($group['role_ids'] ?? null) ? $group['role_ids'] : [],
            ),
            'canEdit' => (bool) ($group['can_edit'] ?? false),
            'canAssignRoles' => (bool) ($group['can_assign_roles'] ?? false),
            'assignmentNotice' => $group['assignment_notice'] ?? null,
            'canDelete' => (bool) ($group['can_delete'] ?? false),
        ];
    }

    /**
     * @param list<array<string, mixed>> $spaces
     * @return list<array<string, mixed>>
     */
    public static function spaces(array $spaces): array
    {
        return array_map(static fn (array $space): array => [
            'id' => (int) ($space['id'] ?? 0),
            'title' => (string) ($space['title'] ?? ''),
            'canCreate' => (bool) ($space['can_create'] ?? false),
            'canAssignRoles' => (bool) ($space['can_assign_roles'] ?? false),
        ], $spaces);
    }
}
