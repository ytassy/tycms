<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\Automation\Support\GroupPayload;
use YTassy\Tycms\CoreExts\Core\WF\WFUserGroup;

/**
 * Attribution des rôles d'un groupe.
 *
 * Remplace l'ensemble des rôles du groupe. Les groupes Invité et Utilisateurs
 * ont des rôles fixes : leurs droits se modifient via les permissions du rôle
 * système correspondant. L'anti-escalade est appliquée par le WF.
 */
final class SetGroupRolesAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $groupId = ActionArguments::assertInt($params['groupId'] ?? null, $context->span);
        $roleIds = ActionArguments::assertArray($params['roleIds'] ?? [], $context->span);

        try {
            /** @var WFUserGroup $workflow */
            $workflow = $this->getSharedExtensionsClass(WFUserGroup::class);

            $group = $workflow->updateRoleAssignments($groupId, $roleIds);

            return GroupPayload::map($group);
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
