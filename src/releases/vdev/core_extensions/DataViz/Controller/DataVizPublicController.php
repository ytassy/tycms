<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Controller;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseController;
use YTassy\Tycms\CoreExts\DataViz\Traits\TraitDataVizWF;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Routing\Annotation\NoTransaction;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam1;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;

/**
 * Rafraîchissement public d’un dashboard affiché dans une page.
 *
 * L’affichage public cumule la publication du dashboard et son rôle requis.
 * Aucune permission d’administration Dataviz n’est demandée ; l’identifiant
 * vient du composant de page, et le serveur ne fait jamais confiance au
 * filtrage du navigateur.
 */
#[Controller(name: 'dataviz_public_', isApi: true, path: 'dataviz')]
final class DataVizPublicController extends BaseController
{
    use TraitDataVizWF;

    #[NoTransaction]
    #[ControllerMethod(name: 'dashboard_data', path: 'api/dashboard', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function dashboardData(object $data): ApiResponse
    {
        $dashboardId = (int) ($data->dashboard_id ?? 0);

        if ($dashboardId <= 0) {
            ExceptionResponse::throwWarning('Dashboard introuvable.');
        }

        // La lecture ne retient que les dashboards publiés ; le rôle est
        // revérifié dans le workflow à partir du Space réel du dashboard.
        $dashboard = $this->wfDataVizDashboard->findPublic($dashboardId);

        if ($dashboard === null) {
            ExceptionResponse::throwWarning('Dashboard introuvable.');
        }

        // Le JSON décode « values » en objet : le convertir avant de le
        // transmettre au WF, sinon le rafraîchissement paraît vide.
        $values = $data->values ?? [];
        if (is_object($values)) {
            $values = (array) $values;
        }
        $values = is_array($values) ? $values : [];

        return new ApiResponse(
            $this->wfDataVizDashboard->getPublicDataForDashboard($dashboard, $values, false),
        );
    }
}
