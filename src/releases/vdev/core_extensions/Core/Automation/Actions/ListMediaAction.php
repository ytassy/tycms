<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\WF\WFMedia;

/**
 * Contenu d'un dossier de médias.
 *
 * Le chemin est relatif à la racine du Space ; une chaîne vide désigne cette
 * racine. La réponse contient le dossier demandé, son parent, ses entrées et
 * l'arborescence des sous-dossiers du dossier demandé.
 */
final class ListMediaAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $spaceId = ActionArguments::assertInt($params['spaceId'] ?? null, $context->span);
        $path = ActionArguments::assertString($params['path'] ?? '', $context->span);

        try {
            /** @var WFMedia $workflow */
            $workflow = $this->getSharedExtensionsClass(WFMedia::class);

            return $workflow->listDirectory($spaceId, $path, true);
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
