<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionErrorCode;
use YTassy\Tycms\CoreExts\Core\WF\WFMenu;

/** Déplacement d’une entrée de menu parmi ses frères. */
final class MoveMenuItemAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $menuItemId = ActionArguments::assertInt($params['menuItemId'] ?? null, $context->span);
        $direction = ActionArguments::assertString($params['direction'] ?? null, $context->span);

        if (!in_array($direction, ['up', 'down'], true)) {
            throw ActionArguments::error(
                AutomationActionErrorCode::INVALID_ARGUMENT,
                'Le sens de déplacement doit être « up » ou « down ».',
                $context->span,
            );
        }

        try {
            /** @var WFMenu $workflow */
            $workflow = $this->getSharedExtensionsClass(WFMenu::class);
            $moved = $direction === 'up'
                ? $workflow->moveMenuItemUp($menuItemId)
                : $workflow->moveMenuItemDown($menuItemId);

            return ['menuItemId' => $menuItemId, 'direction' => $direction, 'moved' => $moved];
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
