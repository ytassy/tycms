<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionErrorCode;
use YTassy\Tycms\CoreExts\Core\WF\WFMenu;

/**
 * Modification partielle d’une entrée de menu.
 *
 * Les champs fournis sont fusionnés avec l’entrée courante, puis le WorkFlow
 * applique la même validation que l’éditeur : type, parent, page publiée,
 * alias, métadonnées et droits. Les champs absents restent inchangés.
 */
final class UpdateMenuItemAction extends CoreAutomationAction
{
    private const FIELDS = [
        'title', 'alias', 'parentId', 'pageId', 'displayInMenu', 'metaRobots',
        'metaDescription', 'browserTitle', 'pageTitle', 'icon', 'css', 'accessRoleId',
    ];

    public function execute(ActionContext $context, array $params): mixed
    {
        $menuItemId = ActionArguments::assertInt($params['menuItemId'] ?? null, $context->span);
        $fields = ActionArguments::assertArray($params['fields'] ?? null, $context->span);

        foreach (array_keys($fields) as $key) {
            if (!is_string($key) || !in_array($key, self::FIELDS, true)) {
                throw ActionArguments::error(
                    AutomationActionErrorCode::INVALID_ARGUMENT,
                    'Champ de menu inconnu : ' . (string) $key . '.',
                    $context->span,
                );
            }
        }

        try {
            /** @var WFMenu $workflow */
            $workflow = $this->getSharedExtensionsClass(WFMenu::class);
            $item = $this->findItem($workflow, $menuItemId, $context);
            $isPage = (string) $item->extension === 'plg_core' && (string) $item->type === 'page';

            if (array_key_exists('pageId', $fields) && !$isPage) {
                throw ActionArguments::error(
                    AutomationActionErrorCode::INVALID_ARGUMENT,
                    'Le champ pageId ne s’applique qu’à une entrée de type page.',
                    $context->span,
                );
            }

            $itemParams = $this->params($item);

            if (array_key_exists('pageId', $fields)) {
                $itemParams->page_id = ActionArguments::assertInt($fields['pageId'], $context->span);
            }

            $parentId = array_key_exists('parentId', $fields)
                ? ($fields['parentId'] === null ? null : ActionArguments::assertInt($fields['parentId'], $context->span))
                : ($item->parent_id === null ? null : (int) $item->parent_id);

            $accessRoleId = array_key_exists('accessRoleId', $fields)
                ? ($fields['accessRoleId'] === null ? 0 : ActionArguments::assertInt($fields['accessRoleId'], $context->span))
                : ($item->access_role_id === null ? 0 : (int) $item->access_role_id);

            $updated = $workflow->updateMenuItem($menuItemId, (object) [
                'definitionKey' => (string) $item->extension . '__' . (string) $item->type,
                'title' => $this->stringField($fields, 'title', (string) $item->title, $context),
                'alias' => $this->stringField($fields, 'alias', (string) $item->alias, $context),
                'parent_id' => $parentId,
                'params' => $itemParams,
                'status' => (int) $item->status,
                'display_in_menu' => array_key_exists('displayInMenu', $fields)
                    ? ActionArguments::assertBool($fields['displayInMenu'], $context->span)
                    : (bool) $item->display_in_menu,
                'access_role_id' => $accessRoleId,
                'icon' => $this->stringField($fields, 'icon', (string) $item->icon, $context),
                'css' => $this->stringField($fields, 'css', (string) $item->css, $context),
                'page_title' => $this->stringField($fields, 'pageTitle', (string) $item->page_title, $context),
                'browser_title' => $this->stringField($fields, 'browserTitle', (string) $item->browser_title, $context),
                'meta_robots' => $this->stringField($fields, 'metaRobots', (string) $item->meta_robots, $context),
                'meta_description' => $this->stringField($fields, 'metaDescription', (string) $item->meta_description, $context),
            ]);

            return ListMenusAction::item($updated);
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }

    private function findItem(WFMenu $workflow, int $menuItemId, ActionContext $context): object
    {
        foreach ($workflow->getMenus() as $menus) {
            foreach ($menus as $menu) {
                foreach ($menu->items as $item) {
                    if ((int) $item->id === $menuItemId) {
                        return $item;
                    }
                }
            }
        }

        throw ActionArguments::error(
            AutomationActionErrorCode::INVALID_ARGUMENT,
            'Élément de menu introuvable.',
            $context->span,
        );
    }

    private function params(object $item): object
    {
        if (is_object($item->params)) {
            return clone $item->params;
        }

        return (object) (is_array($item->params) ? $item->params : []);
    }

    /** @param array<string, mixed> $fields */
    private function stringField(array $fields, string $key, string $current, ActionContext $context): string
    {
        return array_key_exists($key, $fields)
            ? ActionArguments::assertString($fields[$key], $context->span)
            : $current;
    }
}
