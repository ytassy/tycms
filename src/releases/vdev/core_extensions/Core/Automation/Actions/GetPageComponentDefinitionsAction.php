<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionErrorCode;
use YTassy\Tycms\CoreExts\Core\Automation\Support\PageComponentDefinitionPayload;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageCommonSchema;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageComponentRegistry;

/**
 * Détail des définitions de composants de page.
 *
 * Renvoie le schéma des propriétés, les valeurs par défaut et les zones des
 * types demandés, ainsi que le schéma commun de `props.common`.
 */
final class GetPageComponentDefinitionsAction extends CoreAutomationAction
{
    private const MAX_TYPES = 20;

    public function execute(ActionContext $context, array $params): mixed
    {
        $types = $this->types($params, $context);

        try {
            $components = $this->getSharedExtensionsClass(PageComponentRegistry::class)->catalogue();
            $byId = [];

            foreach ($components as $component) {
                $byId[(string) ($component['id'] ?? '')] = $component;
            }

            $definitions = [];
            $missing = [];

            foreach ($types as $type) {
                if (!isset($byId[$type])) {
                    $missing[] = $type;
                    continue;
                }

                $definitions[] = PageComponentDefinitionPayload::detail($byId[$type]);
            }

            return [
                'commonPropsSchema' => PageCommonSchema::props(),
                'definitions' => $definitions,
                'missing' => $missing,
            ];
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }

    /**
     * @return list<string>
     */
    private function types(array $params, ActionContext $context): array
    {
        $types = $params['types'] ?? null;

        if (!is_array($types) || $types === [] || !array_is_list($types)) {
            throw ActionArguments::error(
                AutomationActionErrorCode::INVALID_ARGUMENT,
                'Le paramètre « types » doit être une liste non vide.',
                $context->span,
            );
        }

        if (count($types) > self::MAX_TYPES) {
            throw ActionArguments::error(
                AutomationActionErrorCode::INVALID_ARGUMENT,
                'Demandez au maximum ' . self::MAX_TYPES . ' définitions par appel.',
                $context->span,
            );
        }

        $unique = [];
        $seen = [];

        foreach ($types as $type) {
            if (!is_string($type) || trim($type) === '') {
                throw ActionArguments::error(
                    AutomationActionErrorCode::INVALID_ARGUMENT,
                    'Chaque type de composant doit être une chaîne non vide.',
                    $context->span,
                );
            }

            if (!isset($seen[$type])) {
                $seen[$type] = true;
                $unique[] = $type;
            }
        }

        return $unique;
    }
}
