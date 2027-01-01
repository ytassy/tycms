<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Support;

/** Projection stable d'un rôle pour le langage de scénarios. */
final class RolePayload
{
    /**
     * @param array<string, mixed> $role
     * @return array<string, mixed>
     */
    public static function map(array $role): array
    {
        return [
            'id' => (int) ($role['id'] ?? 0),
            'spaceId' => (int) ($role['space_id'] ?? 0),
            'spaceTitle' => (string) ($role['space_title'] ?? ''),
            'name' => (string) ($role['name'] ?? ''),
            'description' => (string) ($role['description'] ?? ''),
            'type' => (int) ($role['type'] ?? 0),
            'userDefined' => (bool) ($role['user_defined'] ?? false),
            'technicalName' => $role['technical_name'] ?? null,
            'permissions' => is_array($role['permissions'] ?? null) ? $role['permissions'] : [],
            'canEditDetails' => (bool) ($role['can_edit_details'] ?? false),
            'assignmentNotice' => $role['assignment_notice'] ?? null,
            'canEdit' => (bool) ($role['can_edit'] ?? false),
            'canDelete' => (bool) ($role['can_delete'] ?? false),
        ];
    }
}
