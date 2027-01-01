<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceHelper;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Role;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Spaces;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Spaces\Space;

final class SpacesService extends BaseApplicationItem implements Spaces
{
    public function getCurrentSpace(): Space
    {
        return $this->toSpace($this->helper()->getCurrentSpace());
    }

    public function getSpace(?int $spaceId = null): ?Space
    {
        $space = $this->helper()->getSpace($spaceId);

        return $space === null ? null : $this->toSpace($space);
    }

    public function getSpaceIdsWithParents(?int $spaceId = null): array
    {
        return $this->helper()->getSpaceIdsWithParents($spaceId);
    }

    public function getSpaceParentIds(): array
    {
        return $this->helper()->getSpaceParentIds();
    }

    public function getRolesForSpace(?int $spaceId = null): array
    {
        $roles = [];

        foreach ($this->helper()->getRolesForSpace($spaceId) as $roleId => $role) {
            $roles[(int) $roleId] = $this->toRole($role);
        }

        return $roles;
    }

    public function getSpacesByIds(array $spaceIds): array
    {
        $spaces = [];

        foreach ($this->helper()->getSpacesByIds($spaceIds) as $spaceId => $space) {
            $spaces[(int) $spaceId] = $this->toSpace($space);
        }

        return $spaces;
    }

    public function getAllSpacesByIds(): array
    {
        $spaces = [];

        foreach ($this->helper()->getAllSpacesByIds() as $spaceId => $space) {
            $spaces[(int) $spaceId] = $this->toSpace($space);
        }

        return $spaces;
    }

    public function getMediasDir(int $spaceId): ?string
    {
        return $this->helper()->getSpace($spaceId)?->getMediasDir();
    }

    public function getAllSpaceIds(): array
    {
        return $this->helper()->getAllSpaceIds();
    }

    private function helper(): SpaceHelper
    {
        return $this->getSharedExtensionsClass(SpaceHelper::class);
    }

    private function toSpace(object $space): Space
    {
        $data = get_object_vars($space);
        $params = $data['params'] ?? [];
        if (is_string($params)) {
            $decoded = json_decode($params, true);
            $params = is_array($decoded) ? $decoded : [];
        }
        $timezone = $data['timezone'] ?? (is_array($params) ? ($params['timezone'] ?? null) : null);
        if (!is_string($timezone) || !in_array($timezone, timezone_identifiers_list(), true)) {
            $timezone = null;
        }
        $params = is_array($params) ? $params : [];

        return new Space(
            (int) ($data['id'] ?? 0),
            (string) ($data['title'] ?? ''),
            isset($data['parent_id']) ? (int) $data['parent_id'] : null,
            isset($data['template']) ? (string) $data['template'] : null,
            $timezone,
            is_string($params['page_browser_title'] ?? null) ? $params['page_browser_title'] : null,
            is_string($params['page_browser_description'] ?? null) ? $params['page_browser_description'] : null,
            is_string($params['page_meta_robots'] ?? null) ? $params['page_meta_robots'] : null,
        );
    }

    private function toRole(object $role): Role
    {
        $data = get_object_vars($role);

        return new Role(
            (int) ($data['id'] ?? 0),
            (string) ($data['name'] ?? ''),
            (int) ($data['space_id'] ?? 0),
        );
    }
}
