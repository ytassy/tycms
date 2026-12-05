<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Controller;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseController;
use YTassy\Tycms\CoreExts\DataViz\Dashboard\DashboardPublicToken;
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
 * Le jeton signé atteste seulement que la page a rendu ce dashboard ; le rôle
 * du dashboard est revérifié à chaque appel. Aucune permission d’administration
 * Dataviz n’est requise.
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
        $claims = $this->token()->verify((string) ($data->token ?? ''));

        if ($claims === null) {
            ExceptionResponse::throwDanger('Lien expiré. Rechargez la page.');
        }

        $dashboard = $this->wfDataVizDashboard->findPublic($claims['dashboard_id']);

        if ($dashboard === null || $dashboard->spaceId !== $claims['space_id']) {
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

    private function token(): DashboardPublicToken
    {
        return new DashboardPublicToken((string) ($this->app->getConf()->secret ?? ''));
    }
}
