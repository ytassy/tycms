<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Controller;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseController;
use YTassy\Tycms\CoreExts\DataViz\Traits\TraitDataVizWF;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Routing\Annotation\NoTransaction;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam1;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;

/**
 * API d’administration de Dataviz.
 *
 * Le contrôleur reste une frontière HTTP : il décode les entrées, transmet le
 * jeton par en-tête et délègue au WF. Aucune ACL ni validation métier ici.
 */
#[Controller(name: 'administrator_api_dataviz_', isApi: true, path: 'administrator/api/dataviz')]
final class DataVizAdminController extends BaseController
{
    use TraitDataVizWF;

    #[ControllerMethod(name: 'directory', path: '')]
    public function directory(): ApiResponse
    {
        return new ApiResponse($this->wfDataVizDataset->getEditorDirectory());
    }

    #[NoTransaction]
    #[ControllerMethod(name: 'create_dataset', path: 'datasets', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function createDataset(object $data): ApiResponse
    {
        return new ApiResponse($this->wfDataVizDataset->createSqlDataset($data, $this->sqlToken()));
    }

    #[NoTransaction]
    #[ControllerMethod(name: 'update_dataset', path: 'datasets/{id}/update', methods: [RequestMethod::POST], where: ['id' => '\d+'])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function updateDataset(int $id, object $data): ApiResponse
    {
        return new ApiResponse($this->wfDataVizDataset->updateSqlDataset($id, $data, $this->sqlToken()));
    }

    #[NoTransaction]
    #[ControllerMethod(name: 'delete_dataset', path: 'datasets/{id}/delete', methods: [RequestMethod::POST], where: ['id' => '\d+'])]
    public function deleteDataset(int $id): ApiResponse
    {
        return new ApiResponse($this->wfDataVizDataset->deleteSqlDataset($id, $this->sqlToken()));
    }

    #[NoTransaction]
    #[ControllerMethod(name: 'test_dataset', path: 'test', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function testDataset(object $data): ApiResponse
    {
        return new ApiResponse($this->wfDataVizDataset->testSqlDataset($data, $this->sqlToken()));
    }


    #[ControllerMethod(name: 'charts_directory', path: 'charts')]
    public function chartsDirectory(): ApiResponse
    {
        return new ApiResponse($this->wfDataVizChart->getDirectory());
    }

    #[ControllerMethod(name: 'chart_read', path: 'charts/{id}', where: ['id' => '\d+'])]
    public function chartRead(int $id): ApiResponse
    {
        return new ApiResponse($this->wfDataVizChart->getChart($id));
    }

    #[NoTransaction]
    #[ControllerMethod(name: 'chart_create', path: 'charts', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function chartCreate(object $data): ApiResponse
    {
        return new ApiResponse($this->wfDataVizChart->createChart($data));
    }

    #[NoTransaction]
    #[ControllerMethod(name: 'chart_update', path: 'charts/{id}/update', methods: [RequestMethod::POST], where: ['id' => '\d+'])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function chartUpdate(int $id, object $data): ApiResponse
    {
        return new ApiResponse($this->wfDataVizChart->updateChart($id, $data));
    }

    #[NoTransaction]
    #[ControllerMethod(name: 'chart_delete', path: 'charts/{id}/delete', methods: [RequestMethod::POST], where: ['id' => '\d+'])]
    public function chartDelete(int $id): ApiResponse
    {
        return new ApiResponse($this->wfDataVizChart->deleteChart($id));
    }

    #[NoTransaction]
    #[ControllerMethod(name: 'chart_preview', path: 'charts/preview', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function chartPreview(object $data): ApiResponse
    {
        return new ApiResponse($this->wfDataVizChart->previewChart($data));
    }


    #[ControllerMethod(name: 'dashboards_directory', path: 'dashboards')]
    public function dashboardsDirectory(): ApiResponse
    {
        return new ApiResponse($this->wfDataVizDashboard->getDirectory());
    }

    #[ControllerMethod(name: 'dashboard_read', path: 'dashboards/{id}', where: ['id' => '\d+'])]
    public function dashboardRead(int $id): ApiResponse
    {
        return new ApiResponse($this->wfDataVizDashboard->getDashboard($id));
    }

    #[NoTransaction]
    #[ControllerMethod(name: 'dashboard_create', path: 'dashboards', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function dashboardCreate(object $data): ApiResponse
    {
        return new ApiResponse($this->wfDataVizDashboard->createDashboard($data));
    }

    #[NoTransaction]
    #[ControllerMethod(name: 'dashboard_update', path: 'dashboards/{id}/update', methods: [RequestMethod::POST], where: ['id' => '\d+'])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function dashboardUpdate(int $id, object $data): ApiResponse
    {
        return new ApiResponse($this->wfDataVizDashboard->updateDashboard($id, $data));
    }

    #[NoTransaction]
    #[ControllerMethod(name: 'dashboard_status', path: 'dashboards/{id}/status', methods: [RequestMethod::POST], where: ['id' => '\d+'])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function dashboardStatus(int $id, object $data): ApiResponse
    {
        return new ApiResponse(
            $this->wfDataVizDashboard->changeDashboardStatus($id, (string) ($data->status ?? '')),
        );
    }

    #[NoTransaction]
    #[ControllerMethod(name: 'dashboard_delete', path: 'dashboards/{id}/delete', methods: [RequestMethod::POST], where: ['id' => '\d+'])]
    public function dashboardDelete(int $id): ApiResponse
    {
        return new ApiResponse($this->wfDataVizDashboard->deleteDashboard($id));
    }

    #[NoTransaction]
    #[ControllerMethod(name: 'dashboard_preview', path: 'dashboards/preview', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function dashboardPreview(object $data): ApiResponse
    {
        return new ApiResponse($this->wfDataVizDashboard->previewDashboard($data));
    }

    #[NoTransaction]
    #[ControllerMethod(name: 'dashboard_data', path: 'dashboards/{id}/data', methods: [RequestMethod::POST], where: ['id' => '\d+'])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function dashboardData(int $id, object $data): ApiResponse
    {
        return new ApiResponse($this->wfDataVizDashboard->getData($id, $data));
    }

    /**
     * Le jeton voyage par en-tête pour ne pas être confondu avec un champ
     * métier ni recopié dans un journal de paramètres.
     */
    private function sqlToken(): ?string
    {
        $token = $this->request->header('X-Dataviz-Sql-Token');

        return is_string($token) ? $token : null;
    }
}
