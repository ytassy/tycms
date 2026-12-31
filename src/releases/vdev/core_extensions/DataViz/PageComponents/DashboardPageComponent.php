<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\PageComponents;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageComponent;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageEditContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageNormalizationContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderMode;
use YTassy\Tycms\CoreExts\DataViz\Permissions;
use YTassy\Tycms\CoreExts\DataViz\Traits\TraitDataVizHelpers;
use YTassy\Tycms\CoreExts\DataViz\Traits\TraitDataVizWF;
use Throwable;
use YTassy\Tycms\Lib\Forms\Form;

/**
 * Composant de page « Tableau de bord ».
 *
 * Le PHP applique la visibilité de la page, la publication du dashboard puis
 * son rôle requis. Le composant Vue recharge les données avec l’identifiant du
 * dashboard ; le serveur revérifie publication et rôle à chaque appel.
 */
final class DashboardPageComponent extends PageComponent
{
    use TraitDataVizHelpers;
    use TraitDataVizWF;

    public static function getId(): string
    {
        return 'dataviz.dashboard';
    }

    public static function getLabel(): string
    {
        return 'Tableau de bord Dataviz';
    }

    public static function getCategory(): string
    {
        return 'Dataviz';
    }

    public static function getDefaultData(): array
    {
        return ['dashboard_id' => null];
    }

    public static function getPropsSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'dashboard_id' => ['type' => ['integer', 'null']],
            ],
        ];
    }

    public static function getPublicVueComponentName(): string
    {
        return 'dataviz/dashboard';
    }

    public function getGeneralForm(PageEditContext $context): Form
    {
        return new Form($this, [
            'id' => 'page.component.dataviz.dashboard',
            'version' => 1,
            'sections' => [[
                'id' => 'general',
                'label' => 'Tableau de bord',
                'fields' => [[
                    'name' => 'dashboard_id',
                    'type' => 'core.select',
                    'label' => 'Dashboard',
                    // Facultatif à l’ajout : le choix est validé dès qu’il est renseigné.
                    'required' => false,
                    'options' => $this->dashboardChoices($context->spaceId),
                ]],
            ]],
        ]);
    }

    public function getEditContext(PageEditContext $context): array
    {
        return ['plg_dataviz_dashboards' => $this->dashboardChoices($context->spaceId)];
    }

    public function validateData(object $data, PageNormalizationContext $context): void
    {
        $dashboardId = (int) ($data->dashboard_id ?? 0);

        // Le composant est ajouté avec un select vide ; le choix est validé
        // dès qu’un dashboard est renseigné, sans bloquer l’insertion.
        if ($dashboardId <= 0) {
            return;
        }

        $dashboard = $this->datavizDashboardRepository->find($dashboardId, $context->spaceId);

        // Une page publique ne pointe que vers un dashboard publié du Space.
        $this->assert(
            $dashboard !== null && $dashboard->isPublished(),
            'Le dashboard choisi doit être publié dans cet espace.',
        );
    }

    public function getPublicProps(object $node, PageRenderContext $context): object
    {
        $spaceId = $context->spaceId;
        $dashboardId = (int) ($node->props->dashboard_id ?? 0);

        if ($dashboardId <= 0) {
            return (object) ['can_view' => false, 'message' => 'Aucun dashboard sélectionné.'];
        }

        $dashboard = $this->datavizDashboardRepository->find($dashboardId, $spaceId);

        if ($dashboard === null) {
            return (object) ['can_view' => false, 'message' => 'Dashboard introuvable.'];
        }

        $public = $context->mode === PageRenderMode::PUBLIC;
        $allowAdminPreview = !$public
            && $this->coreServices->acl()->hasGlobalPermission(Permissions::VIEW, $spaceId);

        if ($public && !$dashboard->isPublished()) {
            return (object) [
                'can_view' => false,
                'message' => 'Ce tableau de bord n’est pas publié.',
            ];
        }

        if (!$this->wfDataVizDashboard->canViewPublicDashboard($dashboard, $allowAdminPreview)) {
            return (object) [
                'can_view' => false,
                'message' => 'Ce dashboard est réservé à un rôle.',
            ];
        }

        try {
            $rendered = $this->wfDataVizDashboard->getPublicDataForDashboard(
                $dashboard,
                [],
                $allowAdminPreview,
            );
        } catch (Throwable $exception) {
            $this->logException($exception);
            return (object) [
                'can_view' => false,
                'message' => 'Le tableau de bord est momentanément indisponible.',
            ];
        }

        return (object) [
            'can_view' => true,
            'message' => '',
            'dashboard_id' => $dashboard->id,
            'title' => $dashboard->title,
            'config' => $rendered['config'],
            'values' => $rendered['values'],
            'widgets' => $rendered['widgets'],
            'refresh_enabled' => $public,
        ];
    }

    public function render(object $node, PageRenderContext $context): string
    {
        if ($context->mode === PageRenderMode::PUBLIC) {
            return '<div class="dataviz-dashboard-loading" role="status">Chargement du tableau de bord…</div>';
        }

        return '<p class="text-body-secondary mb-0">Tableau de bord Dataviz</p>';
    }

    /** @return list<array{value: int, label: string}> */
    private function dashboardChoices(int $spaceId): array
    {
        $choices = [];

        // Seuls les dashboards publiés peuvent être choisis dans une page.
        foreach ($this->datavizDashboardRepository->listForSpace($spaceId, true) as $dashboard) {
            $choices[] = ['value' => $dashboard->id, 'label' => $dashboard->title];
        }

        return $choices;
    }
}
