<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Core\Automation\Support\UserPayload;
use YTassy\Tycms\CoreExts\Core\WF\WFAdminUser;

final class ListUsersAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $page = ActionArguments::assertInt($params['page'] ?? 1, $context->span);
        $perPage = ActionArguments::assertInt($params['perPage'] ?? 20, $context->span);
        $search = ActionArguments::assertString($params['search'] ?? '', $context->span);

        // Sans type précisé, seuls les comptes ordinaires sont listés ; « all »
        // demande les deux types.
        $type = $params['type'] ?? 'user';
        $accountType = ($type === 'all') ? null : ActionArguments::assertString($type, $context->span);

        try {
            /** @var WFAdminUser $workflow */
            $workflow = $this->getSharedExtensionsClass(WFAdminUser::class);
            $result = $workflow->listUsers($page, $perPage, $search, $accountType);

            return [
                'users' => array_map(
                    static fn (array $user): array => UserPayload::map($user),
                    $result['users'] ?? [],
                ),
                'total' => (int) ($result['total'] ?? 0),
                'page' => (int) ($result['page'] ?? $page),
                'perPage' => (int) ($result['per_page'] ?? $perPage),
            ];
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
