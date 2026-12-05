<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Controller;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseController;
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
