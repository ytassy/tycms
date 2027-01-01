<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Support;

/**
 * Formes de retour partagées par les définitions d'action.
 *
 * Les schémas sont portés par les définitions elles-mêmes ; cette classe
 * regroupe seulement les formes répétées (pages, rôles, groupes, médias,
 * menus). Les noms de champs suivent le contrat d'action en camelCase.
 */
final class CoreActionSchemas
{
    /** @return array<string, mixed> */
    public static function listPagesResult(): array
    {
        return self::map([
            'spaces' => self::listOf(self::map([
                'id' => self::type('int'),
                'title' => self::type('string'),
                'canEdit' => self::type('bool'),
            ])),
            'pages' => self::listOf(self::pageMetadata()),
            'count' => self::type('int'),
            'spaceCount' => self::type('int'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function getPageResult(): array
    {
        return self::map([
            'page' => self::pageSummary(),
            'revision' => self::type('string'),
            'rawHtml' => self::type('string'),
            'rawScss' => self::type('string'),
            'dataJson' => self::type('string|null'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function pageSaveResult(): array
    {
        return self::map([
            'page' => self::pageMetadata(),
            'revision' => self::type('string'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function pageMetadata(): array
    {
        return self::map([
            'id' => self::type('int'),
            'spaceId' => self::type('int'),
            'userDefined' => self::type('bool'),
            'name' => self::type('string'),
            'description' => self::type('string'),
            'type' => self::type('int'),
            'status' => self::type('int'),
            'accessEditRoleId' => self::type('int|null'),
            'updated' => self::type('string|null'),
            'canEdit' => self::type('bool'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function pageSummary(): array
    {
        return self::map([
            'id' => self::type('int'),
            'spaceId' => self::type('int'),
            'name' => self::type('string'),
            'description' => self::type('string'),
            'type' => self::type('int'),
            'status' => self::type('int'),
            'accessEditRoleId' => self::type('int|null'),
            'updated' => self::type('string|null'),
            'canEdit' => self::type('bool'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function pageHistoryResult(): array
    {
        return self::map([
            'page' => self::pageMetadata(),
            'versions' => self::listOf(self::map([
                'id' => self::type('int'),
                'userId' => self::type('int|null'),
                'userName' => self::type('string'),
                'userType' => self::type('string'),
                'name' => self::type('string'),
                'description' => self::type('string'),
                'type' => self::type('int'),
                'dataSize' => self::type('int'),
                'created' => self::type('string'),
            ])),
            'retention' => self::map([
                'currentDayVersions' => self::type('int'),
                'days' => self::type('int'),
                'pastDayVersions' => self::type('int'),
            ]),
        ]);
    }

    /** @return array<string, mixed> */
    public static function pageVersionResult(): array
    {
        return self::map([
            'id' => self::type('int'),
            'pageId' => self::type('int'),
            'userId' => self::type('int|null'),
            'created' => self::type('string'),
            'name' => self::type('string'),
            'description' => self::type('string'),
            'type' => self::type('int'),
            'rawHtml' => self::type('string|null'),
            'rawScss' => self::type('string|null'),
            'data' => self::type('map|null'),
            'accessEditRoleId' => self::type('int|null'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function listPageComponentDefinitionsResult(): array
    {
        return self::map([
            'definitions' => self::listOf(self::componentDefinitionSummary()),
            'count' => self::type('int'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function getPageComponentDefinitionsResult(): array
    {
        return self::map([
            'commonPropsSchema' => self::type('map'),
            'definitions' => self::listOf(self::componentDefinitionDetail()),
            'missing' => self::listOf(self::type('string')),
        ]);
    }

    /** @return array<string, mixed> */
    private static function componentDefinitionSummary(): array
    {
        return self::map([
            'id' => self::type('string'),
            'label' => self::type('string'),
            'category' => self::type('string'),
        ]);
    }

    /** @return array<string, mixed> */
    private static function componentDefinitionDetail(): array
    {
        return self::map([
            'id' => self::type('string'),
            'label' => self::type('string'),
            'category' => self::type('string'),
            'propsSchema' => self::type('map|null'),
            'defaults' => self::type('map'),
            'zones' => self::type('map'),
            'nodeReferenceFields' => self::type('map'),
            'exclusiveReferenceFields' => self::type('map'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function listMenuTypesResult(): array
    {
        return self::map([
            'types' => self::listOf(self::map([
                'key' => self::type('string'),
                'extension' => self::type('string'),
                'type' => self::type('string'),
                'label' => self::type('string'),
                'action' => self::type('string'),
                'doc' => self::type('string'),
                'params' => self::mapValues(self::map([
                    'type' => self::type('string'),
                    'required' => self::type('bool'),
                    'label' => self::type('string'),
                    'fieldType' => self::type('string'),
                ])),
            ])),
            'count' => self::type('int'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function role(): array
    {
        return self::map([
            'id' => self::type('int'),
            'spaceId' => self::type('int'),
            'spaceTitle' => self::type('string'),
            'name' => self::type('string'),
            'description' => self::type('string'),
            'type' => self::type('int'),
            'userDefined' => self::type('bool'),
            'technicalName' => self::type('string|null'),
            'permissions' => self::listOf(self::type('string')),
            'canEditDetails' => self::type('bool'),
            'assignmentNotice' => self::type('string|null'),
            'canEdit' => self::type('bool'),
            'canDelete' => self::type('bool'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function listRolesResult(): array
    {
        return self::map([
            'roles' => self::listOf(self::role()),
            'count' => self::type('int'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function group(): array
    {
        return self::map([
            'id' => self::type('int'),
            'spaceId' => self::type('int'),
            'spaceTitle' => self::type('string'),
            'parentId' => self::type('int|null'),
            'name' => self::type('string'),
            'description' => self::type('string'),
            'technicalName' => self::type('string|null'),
            'roles' => self::listOf(self::map([
                'id' => self::type('int'),
                'name' => self::type('string'),
                'spaceId' => self::type('int'),
                'type' => self::type('int'),
            ])),
            'roleIds' => self::listOf(self::type('int')),
            'canEdit' => self::type('bool'),
            'canAssignRoles' => self::type('bool'),
            'assignmentNotice' => self::type('string|null'),
            'canDelete' => self::type('bool'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function groupSpace(): array
    {
        return self::map([
            'id' => self::type('int'),
            'title' => self::type('string'),
            'canCreate' => self::type('bool'),
            'canAssignRoles' => self::type('bool'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function listGroupsResult(): array
    {
        return self::map([
            'groups' => self::listOf(self::group()),
            'count' => self::type('int'),
            'spaces' => self::listOf(self::groupSpace()),
        ]);
    }

    /** @return array<string, mixed> */
    public static function user(): array
    {
        return self::map([
            'id' => self::type('int'),
            'spaceId' => self::type('int'),
            'firstName' => self::type('string'),
            'lastName' => self::type('string'),
            'email' => self::type('string'),
            'timezone' => self::type('string'),
            'blocked' => self::type('bool'),
            'groups' => self::listOf(self::map([
                'id' => self::type('int'),
                'name' => self::type('string'),
                'spaceId' => self::type('int'),
            ])),
            'roles' => self::listOf(self::map([
                'id' => self::type('int'),
                'name' => self::type('string'),
                'spaceId' => self::type('int'),
                'targetSpaceId' => self::type('int'),
                'type' => self::type('int'),
            ])),
        ]);
    }

    /** @return array<string, mixed> */
    public static function createUserResult(): array
    {
        return self::map([
            'id' => self::type('int'),
            'spaceId' => self::type('int'),
            'firstName' => self::type('string'),
            'lastName' => self::type('string'),
            'email' => self::type('string'),
            'blocked' => self::type('bool'),
            'welcomeEmailSent' => self::type('bool|null'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function listPermissionsResult(): array
    {
        return self::map([
            'permissions' => self::listOf(self::map([
                'id' => self::type('string'),
                'label' => self::type('string'),
                'description' => self::type('string'),
                'group' => self::type('string'),
                'tab' => self::type('string'),
                'requires' => self::listOf(self::type('string')),
                'spaceIds' => self::listOf(self::type('int')),
            ])),
            'count' => self::type('int'),
            'spaces' => self::listOf(self::map([
                'id' => self::type('int'),
                'title' => self::type('string'),
                'canCreateRole' => self::type('bool'),
            ])),
        ]);
    }

    /** @return array<string, mixed> */
    public static function listUsersResult(): array
    {
        return self::map([
            'users' => self::listOf(self::user()),
            'total' => self::type('int'),
            'page' => self::type('int'),
            'perPage' => self::type('int'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function mediaDirectoryResult(): array
    {
        return self::map([
            'spaces' => self::listOf(self::map([
                'id' => self::type('int'),
                'title' => self::type('string'),
                'canCrud' => self::type('bool'),
            ])),
            'maxUploadSize' => self::type('int'),
            'allowedExtensions' => self::listOf(self::type('string')),
            'editableExtensions' => self::listOf(self::type('string')),
            'maxEditableSize' => self::type('int'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function listMediaResult(): array
    {
        return self::map([
            'path' => self::type('string'),
            'parentPath' => self::type('string|null'),
            'entries' => self::listOf(self::mediaEntry()),
            'tree' => self::listOf(self::mediaFolder()),
        ]);
    }

    /** @return array<string, mixed> */
    public static function mediaEntry(): array
    {
        return self::map([
            'name' => self::type('string'),
            'path' => self::type('string'),
            'type' => self::type('string'),
            'size' => self::type('int|null'),
            'modified' => self::type('int'),
            'extension' => self::type('string'),
            'url' => self::type('string|null'),
            'mime' => self::type('string|null'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function mediaFolder(): array
    {
        return self::map([
            'name' => self::type('string'),
            'path' => self::type('string'),
            'children' => self::listOf(self::map([
                'name' => self::type('string'),
                'path' => self::type('string'),
                'children' => self::listOf(self::type('map')),
            ])),
        ]);
    }

    /** @return array<string, mixed> */
    public static function menuItem(): array
    {
        return self::map([
            'id' => self::type('int'),
            'menuId' => self::type('int'),
            'parentId' => self::type('int|null'),
            'title' => self::type('string'),
            'extension' => self::type('string'),
            'type' => self::type('string'),
            'params' => self::type('map'),
            'alias' => self::type('string'),
            'icon' => self::type('string'),
            'css' => self::type('string'),
            'status' => self::type('int'),
            'ordering' => self::type('int'),
            'displayInMenu' => self::type('bool'),
            'browserTitle' => self::type('string'),
            'metaDescription' => self::type('string'),
            'metaRobots' => self::type('string'),
            'pageTitle' => self::type('string'),
            'accessRoleId' => self::type('int|null'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function listMenusResult(): array
    {
        return self::map([
            'spaces' => self::listOf(self::map([
                'spaceId' => self::type('int'),
                'menus' => self::listOf(self::map([
                    'id' => self::type('int'),
                    'spaceId' => self::type('int'),
                    'name' => self::type('string'),
                    'alias' => self::type('string'),
                    'description' => self::type('string'),
                    'items' => self::listOf(self::menuItem()),
                ])),
            ])),
            'count' => self::type('int'),
            'spaceCount' => self::type('int'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function sheet(): array
    {
        return self::map([
            'id' => self::type('int'),
            'title' => self::type('string'),
            'index' => self::type('int'),
            'rowCount' => self::type('int|null'),
            'columnCount' => self::type('int|null'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function googleRows(): array
    {
        return self::listOf(self::listOf(self::type('string|int|float|bool|null')));
    }

    /** @return array<string, mixed> */
    public static function googleFindRowsResult(): array
    {
        return self::listOf(self::map([
            'row' => self::type('int'),
            'values' => self::listOf(self::type('string|int|float|bool|null')),
        ]));
    }

    /** @return array<string, mixed> */
    public static function googleUpsertResult(): array
    {
        return self::map([
            'action' => self::type('string'),
            'row' => self::type('int|null'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function calendarEvent(): array
    {
        return self::map([
            'id' => self::type('string'),
            'summary' => self::type('string'),
            'status' => self::type('string'),
            'htmlLink' => self::type('string|null'),
            'location' => self::type('string|null'),
            'start' => self::type('string|null'),
            'end' => self::type('string|null'),
        ]);
    }

    /** @return array<string, mixed> */
    public static function icalEvent(): array
    {
        return self::map([
            'uid' => self::type('string'),
            'summary' => self::type('string'),
            'description' => self::type('string'),
            'location' => self::type('string'),
            'start' => self::type('date'),
            'end' => self::type('date'),
            'allDay' => self::type('bool'),
            'recurring' => self::type('bool'),
        ]);
    }

    /** @param array<string, mixed> $fields @return array<string, mixed> */
    private static function map(array $fields): array
    {
        return [
            'type' => 'map',
            'fields' => $fields,
        ];
    }

    /** @param array<string, mixed> $valueSchema @return array<string, mixed> */
    private static function mapValues(array $valueSchema): array
    {
        return [
            'type' => 'map',
            'values' => $valueSchema,
        ];
    }

    /** @param array<string, mixed> $items @return array<string, mixed> */
    private static function listOf(array $items): array
    {
        return [
            'type' => 'list',
            'items' => $items,
        ];
    }

    /** @return array<string, mixed> */
    private static function type(string $type): array
    {
        return ['type' => $type];
    }
}
