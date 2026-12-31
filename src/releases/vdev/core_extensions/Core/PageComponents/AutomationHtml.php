<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\PageComponents;

use YTassy\Tycms\CoreExts\Automation\Permissions as AutomationPermissions;
use YTassy\Tycms\CoreExts\Core\Automation\CoreAutomationTriggers;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageEditContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageNormalizationContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderMode;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageScenarioHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageScenarioHtmlHelper;
use YTassy\Tycms\CoreExts\Core\PageComponents\Support\ScenarioOptions;
use YTassy\Tycms\Lib\Forms\Form;

/**
 * Contenu HTML produit par un scénario, sans historique d'exécution.
 *
 * Le scénario est résolu dans le Space de la page, exécuté avec les droits de
 * son auteur et son HTML est purifié au rendu. Le canevas de l'éditeur affiche
 * un repère pour ne pas exécuter le scénario à chaque interaction.
 */
final class AutomationHtml extends CorePageComponent
{
    public static function getId(): string
    {
        return 'core.automation-html';
    }

    public static function getLabel(): string
    {
        return 'HTML de scénario';
    }

    public static function getCategory(): string
    {
        return 'Contenu';
    }

    public static function getPropsSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'scenario_key' => ['type' => 'string'],
            ],
            'additionalProperties' => false,
        ];
    }

    public static function getDefaultData(): array
    {
        return ['scenario_key' => ''];
    }

    public function getEditContext(PageEditContext $context): array
    {
        // Sans l'extension, aucune requête SQL ni session n'est nécessaire.
        if (!$this->scenarios->automationEnabled()) {
            return ['plg_core_page_scenarios' => []];
        }

        $userId = $this->session->getUserId();

        if ($userId === null
            || $userId <= 0
            || !$this->coreAclHelper->userHasGlobalPermission(
                $userId,
                AutomationPermissions::VIEW,
                $context->spaceId,
            )) {
            return ['plg_core_page_scenarios' => []];
        }

        return [
            'plg_core_page_scenarios' => $this->scenarios->choices(
                $context->spaceId,
                CoreAutomationTriggers::PAGE_COMPONENT_RENDER,
            ),
        ];
    }

    public function getGeneralForm(PageEditContext $context): Form
    {
        $available = $context->get('plg_core_page_scenarios', []);

        $description = 'Le scénario doit être publié avec le déclencheur '
            . '« Rendu d’un composant de page » et le mode Auteur. '
            . 'Il s’exécute à chaque affichage, sans historique.';

        if (!is_array($available) || $available === []) {
            $description .= ' Aucun scénario n’est disponible : vérifiez qu’un scénario '
                . 'est publié avec ce déclencheur et que vous pouvez voir les automatisations.';
        }

        return (new Form($this))->setId('core.page.automation-html')->setHideSingleSectionTab()
            ->addSection('general', 'Général')
            ->addField('general', 'scenario_key', 'core.select', [
                'label' => 'Scénario',
                'default' => '',
                'optionsProvider' => new ScenarioOptions(),
                'description' => $description,
            ]);
    }

    public function normalizeData(object $data, PageNormalizationContext $context): object
    {
        $data = clone $data;
        $key = $data->scenario_key ?? '';
        $data->scenario_key = is_string($key) ? trim($key) : '';

        return $data;
    }

    public function validateData(object $data, PageNormalizationContext $context): void
    {
        $key = $data->scenario_key ?? '';

        if (!is_string($key) || $key === '') {
            return;
        }

        $this->scenarios->assertScenarioKey(
            $context->spaceId,
            $key,
            CoreAutomationTriggers::PAGE_COMPONENT_RENDER,
            'Rendu d’un composant de page',
            true,
        );
    }

    public function render(object $node, PageRenderContext $context): string
    {
        $key = is_string($node->props->scenario_key ?? null)
            ? trim($node->props->scenario_key)
            : '';

        if ($context->mode === PageRenderMode::CANVAS) {
            return '<div class="text-muted small">'
                . ($key === ''
                    ? 'Aucun scénario sélectionné.'
                    : 'Contenu du scénario, visible dans l’aperçu.')
                . '</div>';
        }

        if ($key === '') {
            return '';
        }

        return $this->scenarioHtml->render($context, $node, $key);
    }

    private PageScenarioHelper $scenarios {
        get => $this->getSharedExtensionsClass(PageScenarioHelper::class);
    }

    private PageScenarioHtmlHelper $scenarioHtml {
        get => $this->getSharedExtensionsClass(PageScenarioHtmlHelper::class);
    }
}
