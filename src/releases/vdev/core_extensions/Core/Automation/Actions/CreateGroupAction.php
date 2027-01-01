<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\Automation\Support\GroupPayload;
use YTassy\Tycms\CoreExts\Core\WF\WFUserGroup;

/**
 * Création d'un groupe d'utilisateurs.
 *
 * `parentId` organise les groupes en arborescence ; les droits d'un groupe
 * parent s'appliquent à ses enfants. Les rôles se lisent avec `core::listRoles`
 * et doivent appartenir au même Space.
 */
final class CreateGroupAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $spaceId = ActionArguments::assertInt($params['spaceId'] ?? null, $context->span);
        $name = ActionArguments::assertString($params['name'] ?? null, $context->span);
        $description = ActionArguments::assertString($params['description'] ?? '', $context->span);
        $parentId = isset($params['parentId']) ? ActionArguments::assertInt($params['parentId'], $context->span) : 0;
        $roleIds = ActionArguments::assertArray($params['roleIds'] ?? [], $context->span);

        try {
            /** @var WFUserGroup $workflow */
            $workflow = $this->getSharedExtensionsClass(WFUserGroup::class);

            $group = $workflow->createGroup((object) [
                'space_id' => $spaceId,
                'parent_id' => $parentId,
                'name' => $name,
                'description' => $description,
                'role_ids' => $roleIds,
            ]);

            return GroupPayload::map($group);
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
