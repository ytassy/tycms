<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\WF\WFMedia;

/**
 * Création d'un dossier dans les médias d'un Space.
 *
 * Le chemin est relatif à la racine du Space ; une chaîne vide désigne cette
 * racine. Le helper refuse un nom invalide ou un dossier parent introuvable.
 */
final class CreateMediaDirectoryAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $spaceId = ActionArguments::assertInt($params['spaceId'] ?? null, $context->span);
        $path = ActionArguments::assertString($params['path'] ?? '', $context->span);
        $name = ActionArguments::assertString($params['name'] ?? null, $context->span);

        try {
            /** @var WFMedia $workflow */
            $workflow = $this->getSharedExtensionsClass(WFMedia::class);

            $workflow->createDirectory($spaceId, $path, $name);

            return ['created' => true];
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
