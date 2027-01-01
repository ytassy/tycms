<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Support;

/** Projection stable d'un utilisateur pour le langage de scénarios. */
final class UserPayload
{
    /** @param array<string, mixed> $user @return array<string, mixed> */
    public static function map(array $user): array
    {
        $groups = [];

        foreach (is_array($user['groups'] ?? null) ? $user['groups'] : [] as $group) {
            if (!is_array($group)) {
                continue;
            }

            $groups[] = [
                'id' => (int) ($group['id'] ?? 0),
                'name' => (string) ($group['name'] ?? ''),
                'spaceId' => (int) ($group['space_id'] ?? 0),
            ];
        }

        $roles = [];

        foreach (is_array($user['roles'] ?? null) ? $user['roles'] : [] as $role) {
            if (!is_array($role)) {
                continue;
            }

            $roles[] = [
                'id' => (int) ($role['id'] ?? 0),
                'name' => (string) ($role['name'] ?? ''),
                'spaceId' => (int) ($role['space_id'] ?? 0),
                'targetSpaceId' => (int) ($role['target_space_id'] ?? 0),
                'type' => (int) ($role['type'] ?? 0),
            ];
        }

        return [
            'id' => (int) ($user['id'] ?? 0),
            'spaceId' => (int) ($user['space_id'] ?? 0),
            'firstName' => (string) ($user['first_name'] ?? ''),
            'lastName' => (string) ($user['last_name'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'timezone' => (string) ($user['timezone'] ?? ''),
            'blocked' => (bool) ($user['blocked'] ?? false),
            'groups' => $groups,
            'roles' => $roles,
        ];
    }
}
