<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Core\Automation\Support\PageComponentDefinitionPayload;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageComponentRegistry;

/**
 * Liste résumée des définitions de composants de page.
 *
 * L'agent choisit un type dans cette liste, puis demande son contrat détaillé
 * avec `core::getPageComponentDefinitions(types)`.
 */
final class ListPageComponentDefinitionsAction extends CoreAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        try {
            // Le catalogue est rempli par `onPrepareExtensions`, déclenché pour
            // tout parcours, routes ou non.
            $components = $this->getSharedExtensionsClass(PageComponentRegistry::class)->catalogue();
            $definitions = array_map(
                static fn (array $component): array => PageComponentDefinitionPayload::summary($component),
                $components,
            );

            // Tri stable par identifiant : l'ordre du registre dépend du
            // chargement des extensions, pas de l'agent.
            usort(
                $definitions,
                static fn (array $left, array $right): int => strcmp($left['id'], $right['id']),
            );

            return [
                'definitions' => $definitions,
                'count' => count($definitions),
            ];
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
