<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\WF\WFRole;

/**
 * Suppression d'un rôle.
 *
 * Refusée pour un rôle système, un rôle encore attribué à un groupe, ou un
 * rôle référencé par un menu, une page ou un Space. Ces règles vivent dans le
 * WF et produisent un message explicite.
 */
final class DeleteRoleAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $roleId = ActionArguments::assertInt($params['roleId'] ?? null, $context->span);

        try {
            /** @var WFRole $workflow */
            $workflow = $this->getSharedExtensionsClass(WFRole::class);

            return ['deleted' => $workflow->deleteRole($roleId)];
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
