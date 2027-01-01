<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\Automation\Support\RolePayload;
use YTassy\Tycms\CoreExts\Core\WF\WFRole;

/**
 * Création d'un rôle dans un Space.
 *
 * `type` : 0 = rôle global, 1 = rôle propre au Space, 2 = rôle système. Les
 * permissions se lisent avec `core::listPermissions` ; le WF refuse un
 * identifiant inconnu ou une dépendance manquante.
 */
final class CreateRoleAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $spaceId = ActionArguments::assertInt($params['spaceId'] ?? null, $context->span);
        $type = ActionArguments::assertInt($params['type'] ?? null, $context->span);
        $name = ActionArguments::assertString($params['name'] ?? null, $context->span);
        $description = ActionArguments::assertString($params['description'] ?? '', $context->span);
        $permissions = ActionArguments::assertArray($params['permissions'] ?? [], $context->span);

        try {
            /** @var WFRole $workflow */
            $workflow = $this->getSharedExtensionsClass(WFRole::class);

            $role = $workflow->createRole((object) [
                'space_id' => $spaceId,
                'type' => $type,
                'name' => $name,
                'description' => $description,
                'permissions' => $permissions,
            ]);

            return RolePayload::map($role);
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
