<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Core\Automation\Support\PagePayload;
use YTassy\Tycms\CoreExts\Core\WF\WFPage;

/** Mise à jour complète d’une page, sous contrôle de la révision lue. */
final class UpdatePageAction extends AbstractPageSaveAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $pageId = ActionArguments::assertInt($params['pageId'] ?? null, $context->span);
        $revision = ActionArguments::assertString($params['revision'] ?? null, $context->span);
        $name = ActionArguments::assertString($params['name'] ?? null, $context->span);
        $description = ActionArguments::assertString($params['description'] ?? null, $context->span);
        $type = ActionArguments::assertInt($params['type'] ?? null, $context->span);
        $rawHtml = ActionArguments::assertString($params['rawHtml'] ?? null, $context->span);
        $rawScss = ActionArguments::assertString($params['rawScss'] ?? null, $context->span);
        $dataJson = $params['dataJson'] ?? null;

        $input = (object) [
            'revision' => $revision,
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

            $result = $workflow->save($pageId, $input);

            return [
                'page' => PagePayload::map($result['page'] ?? []),
                'revision' => $result['revision'] ?? '',
            ];
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
