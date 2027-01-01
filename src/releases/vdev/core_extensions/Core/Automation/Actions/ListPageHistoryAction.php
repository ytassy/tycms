<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\Automation\Support\PagePayload;
use YTassy\Tycms\CoreExts\Core\WF\WFPage;

/**
 * Versions conservées d'une page.
 *
 * L'agent choisit une version à partir de cette liste, puis demande son
 * contenu par `core::readPageVersion`. La liste ne transporte pas les
 * documents : seules les métadonnées et les dates sont renvoyées.
 */
final class ListPageHistoryAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $pageId = ActionArguments::assertInt($params['pageId'] ?? null, $context->span);

        try {
            /** @var WFPage $workflow */
            $workflow = $this->getSharedExtensionsClass(WFPage::class);

            $history = $workflow->history($pageId);
            $history['page'] = PagePayload::map($history['page'] ?? []);

            return $history;
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
