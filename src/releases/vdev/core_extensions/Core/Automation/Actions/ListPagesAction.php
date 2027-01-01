<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Core\Automation\Support\PagePayload;
use YTassy\Tycms\CoreExts\Core\WF\WFPage;

/** Index léger des pages lisibles, sans catalogue ni formulaires d’édition. */
final class ListPagesAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $spaceId = ActionArguments::assertInt($params['spaceId'] ?? 0, $context->span);

        try {
            /** @var WFPage $workflow */
            $workflow = $this->getSharedExtensionsClass(WFPage::class);

            $result = $workflow->listPages($spaceId);
            $result['pages'] = array_map(
                static fn (array $page): array => PagePayload::map($page),
                $result['pages'],
            );

            return $result;
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
