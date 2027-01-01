<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Core\WF\WFMenu;

/** Publication, dépublication, archivage ou mise à la corbeille d’une entrée de menu. */
final class SetMenuItemStatusAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $menuItemId = ActionArguments::assertInt($params['menuItemId'] ?? null, $context->span);
        $status = ActionArguments::assertInt($params['status'] ?? null, $context->span);

        try {
            /** @var WFMenu $workflow */
            $workflow = $this->getSharedExtensionsClass(WFMenu::class);
            $updated = $workflow->changeMenuItemStatus($menuItemId, (string) $status);

            return ['menuItemId' => $menuItemId, 'status' => $status, 'updated' => $updated];
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
