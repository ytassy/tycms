<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Core\WF\WFPage;

/** Lecture de la page courante, avec sa révision et son document JSON. */
final class GetPageAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $pageId = ActionArguments::assertInt($params['pageId'] ?? null, $context->span);

        try {
            /** @var WFPage $workflow */
            $workflow = $this->getSharedExtensionsClass(WFPage::class);
            $result = $workflow->read($pageId, false);
            $page = $result['page'];
            $dataJson = null;

            if ((int) ($page['type'] ?? 0) === 2) {
                $dataJson = json_encode(
                    $page['data'] ?? null,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
                );
            }

            return [
                'page' => [
                    'id' => (int) $page['id'],
                    'spaceId' => (int) $page['space_id'],
                    'name' => (string) $page['name'],
                    'description' => (string) $page['description'],
                    'type' => (int) $page['type'],
                    'status' => (int) $page['status'],
                    'accessEditRoleId' => $page['access_edit_role_id'] ?? null,
                    'updated' => $page['updated'] ?? null,
                    'canEdit' => (bool) ($page['canEdit'] ?? false),
                ],
                'revision' => (string) $page['revision'],
                'rawHtml' => (string) $page['raw_html'],
                'rawScss' => (string) $page['raw_scss'],
                'dataJson' => $dataJson,
            ];
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
