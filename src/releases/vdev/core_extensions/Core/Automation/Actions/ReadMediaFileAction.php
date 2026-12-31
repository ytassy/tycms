<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\WF\WFMedia;

/**
 * Lecture d'un fichier texte éditable (SCSS ou TXT).
 *
 * La réponse contient une `version` (hash du contenu). Elle doit être renvoyée
 * telle quelle à l'enregistrement : c'est le contrôle qui empêche d'écraser
 * une modification faite entre-temps par un humain.
 */
final class ReadMediaFileAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $spaceId = ActionArguments::assertInt($params['spaceId'] ?? null, $context->span);
        $path = ActionArguments::assertString($params['path'] ?? null, $context->span);

        try {
            /** @var WFMedia $workflow */
            $workflow = $this->getSharedExtensionsClass(WFMedia::class);

            return $workflow->readEditableFile($spaceId, $path);
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
