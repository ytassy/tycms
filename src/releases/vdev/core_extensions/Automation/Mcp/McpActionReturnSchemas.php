<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Mcp;

/**
 * Schémas de retour des actions exposées par le serveur MCP.
 *
 * Le format est un sous-ensemble de JSON Schema : `object` désigne une map du
 * langage, `array` une liste. Il décrit la forme documentaire du retour, pas
 * une validation runtime : les handlers restent la source d’exécution.
 */
final class McpActionReturnSchemas
{
    /** @return array<string, mixed>|null */
    public static function for(string $actionId): ?array
    {
        return match ($actionId) {
            'core::listPageComponents' => self::listPageComponents(),
            'core::listPageHistory' => self::listPageHistory(),
            'core::readPageVersion' => self::pageVersion(),
            'core::listPages' => self::listPages(),
            'core::getPage' => self::getPage(),
            'core::createPage', 'core::updatePage' => self::pageSave(),
            'core::setPageStatus' => self::object([
                'pageId' => self::int(),
                'status' => self::int(),
            ]),
            'core::deletePage' => self::object([
                'pageId' => self::int(),
                'deleted' => self::bool(),
            ]),
            'core::listMenuTypes' => self::listMenuTypes(),
            'core::getUser' => self::user(),
            'core::listPermissions' => self::listPermissions(),
            'core::listRoles' => self::object([
                'roles' => self::list(self::role()),
                'count' => self::int(),
            ]),
            'core::getRole', 'core::createRole', 'core::updateRole' => self::role(),
            'core::deleteRole' => self::object(['deleted' => self::bool()]),
            'core::listGroups' => self::object([
                'groups' => self::list(self::group()),
                'count' => self::int(),
                'spaces' => self::list(self::groupSpace()),
            ]),
            'core::getGroup', 'core::createGroup', 'core::updateGroup', 'core::setGroupRoles' => self::group(),
            'core::deleteGroup' => self::object(['deleted' => self::bool()]),
            'core::createUser' => self::object([
                'id' => self::int(),
                'spaceId' => self::int(),
                'firstName' => self::string(),
                'lastName' => self::string(),
                'email' => self::string(),
                'blocked' => self::bool(),
                'welcomeEmailSent' => self::nullable(self::bool()),
            ]),
            'core::updateUser', 'core::addRole', 'core::removeRole',
            'core::addToGroup', 'core::removeFromGroup' => self::user(),
            'core::deleteUser' => self::object(['deleted' => self::bool()]),
            'core::listMediaSpace' => self::mediaDirectory(),
            'core::listMedia' => self::listMedia(),
            'core::readMediaFile' => self::object([
                'content' => self::string(),
                'version' => self::string(),
            ]),
            'core::createMediaDirectory' => self::object(['created' => self::bool()]),
            'core::createMediaFile' => self::object(['path' => self::string()]),
            'core::saveMediaFile' => self::object(['version' => self::string()]),
            'core::renameMedia' => self::object(['renamed' => self::bool()]),
            'core::moveMedia' => self::object(['moved' => self::bool()]),
            'core::deleteMedia' => self::object(['deleted' => self::bool()]),
            'core::listMenus' => self::object([
                'spaces' => self::list(self::menuSpace()),
                'count' => self::int(),
                'spaceCount' => self::int(),
            ]),
            'core::createMenu' => self::object([
                'created' => self::bool(),
                'id' => self::int(),
            ]),
            'core::updateMenu' => self::object([
                'updated' => self::bool(),
                'id' => self::int(),
            ]),
            'core::createPageMenuItem', 'core::createTextMenuItem',
            'core::createSeparatorMenuItem', 'core::updateMenuItem' => self::menuItem(),
            'core::deleteMenuItem' => self::object(['deleted' => self::bool()]),
            'core::setMenuItemStatus' => self::object([
                'menuItemId' => self::int(),
                'status' => self::int(),
                'updated' => self::bool(),
            ]),
            'core::moveMenuItem' => self::object([
                'menuItemId' => self::int(),
                'direction' => self::string(),
                'moved' => self::bool(),
            ]),
            'core::listUsers' => self::object([
                'users' => self::list(self::user()),
                'total' => self::int(),
                'page' => self::int(),
                'perPage' => self::int(),
            ]),
            'core::sessionRead', 'form::getAnswer' => self::mixed(),
            'core::sessionWrite', 'core::sessionRemove' => self::bool(),
            'google_sheets::readRange', 'google_sheets::readSheet' => self::list(self::list(self::cell())),
            'google_sheets::listSheets' => self::list(self::sheet()),
            'google_sheets::findRows' => self::list(self::object([
                'row' => self::int(),
                'values' => self::list(self::cell()),
            ])),
            'google_calendar::listEvents' => self::list(self::calendarEvent()),
            'google_calendar::getEvent' => self::calendarEvent(),
            'ical::listEvents' => self::list(self::icalEvent()),
            'form::getAnswers' => self::map(self::mixed()),
            default => null,
        };
    }

    /** @return array<string, mixed> */
    private static function listPages(): array
    {
        return self::object([
            'spaces' => self::list(self::object([
                'id' => self::int(),
                'title' => self::string(),
                'canEdit' => self::bool(),
            ])),
            'pages' => self::list(self::pageMetadata()),
            'count' => self::int(),
            'spaceCount' => self::int(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function getPage(): array
    {
        return self::object([
            'page' => self::object([
                'id' => self::int(),
                'spaceId' => self::int(),
                'name' => self::string(),
                'description' => self::string(),
                'type' => self::int(),
                'status' => self::int(),
                'accessEditRoleId' => self::nullable(self::int()),
                'updated' => self::nullable(self::string()),
                'canEdit' => self::bool(),
            ]),
            'revision' => self::string(),
            'rawHtml' => self::string(),
            'rawScss' => self::string(),
            'dataJson' => self::nullable(self::string()),
        ]);
    }

    /** @return array<string, mixed> */
    private static function pageSave(): array
    {
        return self::object([
            'page' => self::pageMetadata(),
            'revision' => self::string(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function pageMetadata(): array
    {
        return self::object([
            'id' => self::int(),
            'space_id' => self::int(),
            'user_defined' => self::bool(),
            'name' => self::string(),
            'description' => self::string(),
            'type' => self::int(),
            'status' => self::int(),
            'access_edit_role_id' => self::nullable(self::int()),
            'updated' => self::nullable(self::string()),
            'canEdit' => self::bool(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function listPageHistory(): array
    {
        return self::object([
            'page' => self::pageMetadata(),
            'versions' => self::list(self::object([
                'id' => self::int(),
                'userId' => self::nullable(self::int()),
                'userName' => self::string(),
                'userType' => self::string(),
                'name' => self::string(),
                'description' => self::string(),
                'type' => self::int(),
                'dataSize' => self::int(),
                'created' => self::string(),
            ])),
            'retention' => self::object([
                'currentDayVersions' => self::int(),
                'days' => self::int(),
                'pastDayVersions' => self::int(),
            ]),
        ]);
    }

    /** @return array<string, mixed> */
    private static function pageVersion(): array
    {
        return self::object([
            'id' => self::int(),
            'pageId' => self::int(),
            'userId' => self::nullable(self::int()),
            'created' => self::string(),
            'name' => self::string(),
            'description' => self::string(),
            'type' => self::int(),
            'rawHtml' => self::string(),
            'rawScss' => self::string(),
            'data' => self::map(),
            'accessEditRoleId' => self::nullable(self::int()),
        ]);
    }

    /** @return array<string, mixed> */
    private static function listPageComponents(): array
    {
        return self::object([
            'components' => self::list(self::object([
                'id' => self::string(),
                'label' => self::string(),
                'category' => self::string(),
                'defaults' => self::map(),
                'propsSchema' => self::nullable(self::map()),
                'zones' => self::map(),
                'nodeReferenceFields' => self::map(),
                'exclusiveReferenceFields' => self::map(),
                'formVue' => self::nullable(self::string()),
                'canvasVue' => self::nullable(self::string()),
                'canvasMode' => self::string(),
                'publicVueId' => self::nullable(self::string()),
                'editorFields' => self::list(self::map()),
            ])),
            'count' => self::int(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function role(): array
    {
        return self::object([
            'id' => self::int(),
            'space_id' => self::int(),
            'space_title' => self::string(),
            'name' => self::string(),
            'description' => self::string(),
            'type' => self::int(),
            'user_defined' => self::bool(),
            'technical_name' => self::nullable(self::string()),
            'permissions' => self::list(self::string()),
            'can_edit_details' => self::bool(),
            'assignment_notice' => self::nullable(self::string()),
            'can_edit' => self::bool(),
            'can_delete' => self::bool(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function group(): array
    {
        return self::object([
            'id' => self::int(),
            'space_id' => self::int(),
            'space_title' => self::string(),
            'parent_id' => self::nullable(self::int()),
            'name' => self::string(),
            'description' => self::string(),
            'technical_name' => self::nullable(self::string()),
            'roles' => self::list(self::object([
                'id' => self::int(),
                'name' => self::string(),
                'space_id' => self::int(),
                'type' => self::int(),
            ])),
            'role_ids' => self::list(self::int()),
            'can_edit' => self::bool(),
            'can_assign_roles' => self::bool(),
            'assignment_notice' => self::nullable(self::string()),
            'can_delete' => self::bool(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function groupSpace(): array
    {
        return self::object([
            'id' => self::int(),
            'title' => self::string(),
            'can_create' => self::bool(),
            'can_assign_roles' => self::bool(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function user(): array
    {
        return self::object([
            'id' => self::int(),
            'spaceId' => self::int(),
            'firstName' => self::string(),
            'lastName' => self::string(),
            'email' => self::string(),
            'timezone' => self::string(),
            'blocked' => self::bool(),
            'groups' => self::list(self::object([
                'id' => self::int(),
                'name' => self::string(),
                'space_id' => self::int(),
            ])),
            'roles' => self::list(self::object([
                'id' => self::int(),
                'name' => self::string(),
                'space_id' => self::int(),
                'target_space_id' => self::int(),
                'type' => self::int(),
            ])),
        ]);
    }

    /** @return array<string, mixed> */
    private static function listPermissions(): array
    {
        return self::object([
            'permissions' => self::list(self::object([
                'id' => self::string(),
                'label' => self::string(),
                'description' => self::string(),
                'group' => self::string(),
                'tab' => self::string(),
                'requires' => self::list(self::string()),
                'spaceIds' => self::list(self::int()),
            ])),
            'count' => self::int(),
            'spaces' => self::list(self::object([
                'id' => self::int(),
                'title' => self::string(),
                'canCreateRole' => self::bool(),
            ])),
        ]);
    }

    /** @return array<string, mixed> */
    private static function listMenuTypes(): array
    {
        return self::object([
            'types' => self::list(self::object([
                'key' => self::string(),
                'extension' => self::string(),
                'type' => self::string(),
                'label' => self::string(),
                'action' => self::string(),
                'doc' => self::string(),
                'params' => self::map(self::object([
                    'type' => self::string(),
                    'required' => self::bool(),
                    'label' => self::string(),
                    'fieldType' => self::string(),
                ])),
            ])),
            'count' => self::int(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function listMedia(): array
    {
        return self::object([
            'path' => self::string(),
            'parentPath' => self::nullable(self::string()),
            'entries' => self::list(self::mediaEntry()),
            'tree' => self::list(self::mediaFolder()),
        ]);
    }

    /** @return array<string, mixed> */
    private static function mediaDirectory(): array
    {
        return self::object([
            'spaces' => self::list(self::object([
                'id' => self::int(),
                'title' => self::string(),
                'canCrud' => self::bool(),
            ])),
            'maxUploadSize' => self::int(),
            'allowedExtensions' => self::list(self::string()),
            'editableExtensions' => self::list(self::string()),
            'maxEditableSize' => self::int(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function mediaEntry(): array
    {
        return self::object([
            'name' => self::string(),
            'path' => self::string(),
            'type' => self::string(),
            'size' => self::nullable(self::int()),
            'modified' => self::int(),
            'extension' => self::string(),
            'url' => self::nullable(self::string()),
            'mime' => self::nullable(self::string()),
        ]);
    }

    /** @return array<string, mixed> */
    private static function mediaFolder(): array
    {
        return self::object([
            'name' => self::string(),
            'path' => self::string(),
            'children' => self::list(self::map()),
        ]);
    }

    /** @return array<string, mixed> */
    private static function menuItem(): array
    {
        return self::object([
            'id' => self::int(),
            'menuId' => self::int(),
            'parentId' => self::nullable(self::int()),
            'title' => self::string(),
            'extension' => self::string(),
            'type' => self::string(),
            'params' => self::map(),
            'alias' => self::string(),
            'icon' => self::string(),
            'css' => self::string(),
            'status' => self::int(),
            'ordering' => self::int(),
            'displayInMenu' => self::bool(),
            'browserTitle' => self::string(),
            'metaDescription' => self::string(),
            'metaRobots' => self::string(),
            'pageTitle' => self::string(),
            'accessRoleId' => self::nullable(self::int()),
        ]);
    }

    /** @return array<string, mixed> */
    private static function menuSpace(): array
    {
        return self::object([
            'spaceId' => self::int(),
            'menus' => self::list(self::object([
                'id' => self::int(),
                'spaceId' => self::int(),
                'name' => self::string(),
                'items' => self::list(self::menuItem()),
            ])),
        ]);
    }

    /** @return array<string, mixed> */
    private static function sheet(): array
    {
        return self::object([
            'id' => self::int(),
            'title' => self::string(),
            'index' => self::int(),
            'row_count' => self::nullable(self::int()),
            'column_count' => self::nullable(self::int()),
        ]);
    }

    /** @return array<string, mixed> */
    private static function calendarEvent(): array
    {
        return self::object([
            'id' => self::string(),
            'summary' => self::string(),
            'status' => self::string(),
            'html_link' => self::nullable(self::string()),
            'location' => self::nullable(self::string()),
            'start' => self::nullable(self::string()),
            'end' => self::nullable(self::string()),
        ]);
    }

    /** @return array<string, mixed> */
    private static function icalEvent(): array
    {
        return self::object([
            'uid' => self::string(),
            'summary' => self::string(),
            'description' => self::string(),
            'location' => self::string(),
            'start' => ['type' => 'date'],
            'end' => ['type' => 'date'],
            'all_day' => self::bool(),
            'recurring' => self::bool(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function cell(): array
    {
        return ['type' => ['string', 'number', 'boolean', 'null']];
    }

    /** @return array<string, mixed> */
    private static function mixed(): array
    {
        return ['type' => 'mixed'];
    }

    /** @return array<string, mixed> */
    private static function nullable(array $schema): array
    {
        $type = $schema['type'] ?? null;

        if (is_string($type)) {
            $schema['type'] = [$type, 'null'];
        } elseif (is_array($type) && !in_array('null', $type, true)) {
            $schema['type'][] = 'null';
        }

        return $schema;
    }

    /** @param array<string, mixed> $properties @return array<string, mixed> */
    private static function object(array $properties, bool $additional = false): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'additionalProperties' => $additional,
        ];
    }

    /** @return array<string, mixed> */
    private static function map(mixed $additional = null): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => $additional ?? true,
        ];
    }

    /** @return array<string, mixed> */
    private static function list(mixed $items): array
    {
        return [
            'type' => 'array',
            'items' => $items,
        ];
    }

    /** @return array<string, mixed> */
    private static function int(): array
    {
        return ['type' => 'integer'];
    }

    /** @return array<string, mixed> */
    private static function string(): array
    {
        return ['type' => 'string'];
    }

    /** @return array<string, mixed> */
    private static function bool(): array
    {
        return ['type' => 'boolean'];
    }
}
