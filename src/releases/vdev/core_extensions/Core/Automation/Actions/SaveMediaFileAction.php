<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\WF\WFMedia;

/**
 * Enregistrement d'un fichier texte éditable (SCSS ou TXT).
 *
 * `version` doit correspondre à celle reçue à la lecture : si un humain a
 * modifié le fichier entre-temps, le helper refuse l'écriture plutôt que de
 * l'écraser silencieusement.
 */
final class SaveMediaFileAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $spaceId = ActionArguments::assertInt($params['spaceId'] ?? null, $context->span);
        $path = ActionArguments::assertString($params['path'] ?? null, $context->span);
        $content = ActionArguments::assertString($params['content'] ?? '', $context->span);
        $version = ActionArguments::assertString($params['version'] ?? null, $context->span);

        try {
            /** @var WFMedia $workflow */
            $workflow = $this->getSharedExtensionsClass(WFMedia::class);

            return ['version' => $workflow->saveEditableFile($spaceId, $path, $content, $version)];
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
