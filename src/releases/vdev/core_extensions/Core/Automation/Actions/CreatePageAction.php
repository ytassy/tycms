<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Core\WF\WFPage;

/** Création d’une page, avec le même parcours que l’éditeur. */
final class CreatePageAction extends AbstractPageSaveAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $spaceId = ActionArguments::assertInt($params['spaceId'] ?? null, $context->span);
        $name = ActionArguments::assertString($params['name'] ?? null, $context->span);
        $description = ActionArguments::assertString($params['description'] ?? '', $context->span);
        $type = ActionArguments::assertInt($params['type'] ?? 2, $context->span);
        $rawHtml = ActionArguments::assertString($params['rawHtml'] ?? '', $context->span);
        $rawScss = ActionArguments::assertString($params['rawScss'] ?? '', $context->span);
        $dataJson = ActionArguments::assertString($params['dataJson'] ?? '', $context->span);

        $input = (object) [
            'space_id' => $spaceId,
            'name' => $name,
            'description' => $description,
            'type' => $type,
            'raw_html' => $rawHtml,
            'raw_scss' => $rawScss,
            'data' => $this->decodeDocument($dataJson, $type, $context),
        ];

        try {
            /** @var WFPage $workflow */
            $workflow = $this->getSharedExtensionsClass(WFPage::class);

            return $workflow->save(null, $input);
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
