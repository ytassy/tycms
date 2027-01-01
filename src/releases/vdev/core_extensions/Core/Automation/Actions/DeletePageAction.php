<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Core\WF\WFPage;

/** Suppression définitive d’une page placée dans la corbeille. */
final class DeletePageAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $pageId = ActionArguments::assertInt($params['pageId'] ?? null, $context->span);

        try {
            /** @var WFPage $workflow */
            $workflow = $this->getSharedExtensionsClass(WFPage::class);
            $workflow->delete($pageId);

            return ['pageId' => $pageId, 'deleted' => true];
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
