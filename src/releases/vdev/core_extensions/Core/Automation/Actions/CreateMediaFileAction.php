<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\WF\WFMedia;

/**
 * Création d'un fichier texte éditable dans les médias.
 *
 * Seules les extensions éditables (.scss et .txt) sont acceptées ; les autres
 * formats demanderaient un envoi binaire, hors du langage de scénario.
 */
final class CreateMediaFileAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $spaceId = ActionArguments::assertInt($params['spaceId'] ?? null, $context->span);
        $path = ActionArguments::assertString($params['path'] ?? '', $context->span);
        $name = ActionArguments::assertString($params['name'] ?? null, $context->span);
        $content = ActionArguments::assertString($params['content'] ?? '', $context->span);

        try {
            /** @var WFMedia $workflow */
            $workflow = $this->getSharedExtensionsClass(WFMedia::class);

            return ['path' => $workflow->createEditableFile($spaceId, $path, $name, $content)];
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
