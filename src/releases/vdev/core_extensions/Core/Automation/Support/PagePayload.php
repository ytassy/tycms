<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Support;

/** Projection stable d'une page pour le langage de scénarios. */
final class PagePayload
{
    /**
     * @param array<string, mixed> $page
     * @return array<string, mixed>
     */
    public static function map(array $page): array
    {
        return [
            'id' => (int) ($page['id'] ?? 0),
            'spaceId' => (int) ($page['space_id'] ?? 0),
            'userDefined' => (bool) ($page['user_defined'] ?? false),
            'name' => (string) ($page['name'] ?? ''),
            'description' => (string) ($page['description'] ?? ''),
            'type' => (int) ($page['type'] ?? 0),
            'status' => (int) ($page['status'] ?? 0),
            'accessEditRoleId' => isset($page['access_edit_role_id'])
                ? (int) $page['access_edit_role_id']
                : null,
            'updated' => $page['updated'] ?? null,
            'canEdit' => (bool) ($page['canEdit'] ?? false),
        ];
    }
}
