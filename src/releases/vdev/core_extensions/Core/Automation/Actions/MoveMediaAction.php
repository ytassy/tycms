<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\WF\WFMedia;

/** Déplacement d'un fichier ou dossier de médias. */
final class MoveMediaAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $spaceId = ActionArguments::assertInt($params['spaceId'] ?? null, $context->span);
        $path = ActionArguments::assertString($params['path'] ?? null, $context->span);
        $destination = ActionArguments::assertString($params['destinationPath'] ?? null, $context->span);

        try {
            /** @var WFMedia $workflow */
            $workflow = $this->getSharedExtensionsClass(WFMedia::class);

            $workflow->move($spaceId, $path, $destination);

            return ['moved' => true];
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
