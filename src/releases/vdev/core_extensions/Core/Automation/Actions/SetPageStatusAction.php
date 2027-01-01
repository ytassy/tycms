<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Core\WF\WFPage;

/** Publication, dépublication, archivage ou mise à la corbeille d’une page. */
final class SetPageStatusAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $pageId = ActionArguments::assertInt($params['pageId'] ?? null, $context->span);
        $status = ActionArguments::assertInt($params['status'] ?? null, $context->span);

        try {
            /** @var WFPage $workflow */
            $workflow = $this->getSharedExtensionsClass(WFPage::class);
            $workflow->changeStatus($pageId, (string) $status);

            return ['pageId' => $pageId, 'status' => $status];
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
