<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;

/**
 * Entrée de menu ouvrant une page.
 *
 * `pageId` doit désigner une page du même Space que le menu ; le WorkFlow
 * vérifie cette appartenance et refuse une page absente.
 */
final class CreatePageMenuItemAction extends AbstractCreateMenuItemAction
{
    protected function extension(): string
    {
        return 'plg_core';
    }

    protected function type(): string
    {
        return 'page';
    }

    protected function typeParams(ActionContext $context, array $params): array
    {
        return ['page_id' => ActionArguments::assertInt($params['pageId'] ?? null, $context->span)];
    }
}
