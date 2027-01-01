<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\Automation\Support\RolePayload;
use YTassy\Tycms\CoreExts\Core\WF\WFRole;

/**
 * Lecture d'un rôle précis.
 *
 * Le WF n'expose pas de lecture isolée : on filtre le répertoire, déjà borné
 * aux Spaces que l'appelant peut lire. Aucun accès privilégié n'est contourné.
 */
final class GetRoleAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $roleId = ActionArguments::assertInt($params['roleId'] ?? null, $context->span);

        try {
            /** @var WFRole $workflow */
            $workflow = $this->getSharedExtensionsClass(WFRole::class);

            foreach ($workflow->getDirectory()['roles'] ?? [] as $role) {
                if ((int) $role['id'] === $roleId) {
                    return RolePayload::map($role);
                }
            }

            throw new \RuntimeException('Rôle introuvable ou non accessible.');
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
