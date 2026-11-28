<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Controllers;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseController;
use YTassy\Tycms\CoreExts\Core\WF\TraitWF;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Routing\Annotation\Doc\{Controller, ControllerMethod, ControllerParam1, ControllerParam2, ControllerParam3, VarType};
use YTassy\Tycms\Routing\Annotation\NoTransaction;

/**
 * API personnelle de la boîte de réception.
 *
 * Le compte vient de la session : aucune route n’accepte d’identifiant
 * d’utilisateur. Les lectures ne portent pas de transaction ; les mutations en
 * gardent une, le temps de mettre à jour la ligne et de relire les compteurs.
 */
#[Controller(name: 'Notification', isApi: true, path: 'notifications/api')]
final class NotificationController extends BaseController
{
    use TraitWF;

    #[ControllerMethod(name: 'List', path: '')]
    #[NoTransaction]
    #[ControllerParam1(name: 'before', required: false, varType: VarType::STRING)]
    #[ControllerParam2(name: 'beforeId', required: false, varType: VarType::INT)]
    #[ControllerParam3(name: 'limit', required: false, varType: VarType::INT)]
    public function list(?string $before = null, ?int $beforeId = null, ?int $limit = null): ApiResponse
    {
        return $this->privateResponse($this->wfNotification->list($before, $beforeId, $limit));
    }

    #[ControllerMethod(name: 'Count', path: 'count')]
    #[NoTransaction]
    public function count(): ApiResponse
    {
        return $this->privateResponse($this->wfNotification->count());
    }

    #[ControllerMethod(name: 'MarkSeen', path: 'seen', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'ids', required: true, varType: VarType::JSON_ARRAY)]
    public function seen(array $ids): ApiResponse
    {
        return $this->privateResponse($this->wfNotification->markSeen($ids));
    }

    #[ControllerMethod(name: 'MarkHandled', path: 'handled', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'id', required: true, varType: VarType::INT)]
    public function handled(int $id): ApiResponse
    {
        return $this->privateResponse($this->wfNotification->markHandled($id));
    }

    #[ControllerMethod(name: 'MarkAllHandled', path: 'handled-all', methods: [RequestMethod::POST])]
    public function handledAll(): ApiResponse
    {
        return $this->privateResponse($this->wfNotification->markAllHandled());
    }

    #[ControllerMethod(name: 'Preferences', path: 'preferences')]
    public function preferences(): ApiResponse
    {
        return $this->privateResponse($this->wfNotificationPreferences->read());
    }

    #[ControllerMethod(name: 'SavePreferences', path: 'preferences/save', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'rows', required: true, varType: VarType::JSON_ARRAY)]
    public function savePreferences(array $rows): ApiResponse
    {
        return $this->privateResponse($this->wfNotificationPreferences->savePreferences($rows));
    }

    #[ControllerMethod(name: 'SaveConnection', path: 'preferences/connections/save', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function saveConnection(mixed $data): ApiResponse
    {
        return $this->privateResponse($this->wfNotificationPreferences->saveConnection($data));
    }

    #[ControllerMethod(name: 'DeleteConnection', path: 'preferences/connections/delete', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'id', required: true, varType: VarType::INT)]
    public function deleteConnection(int $id): ApiResponse
    {
        return $this->privateResponse($this->wfNotificationPreferences->deleteConnection($id));
    }

    #[ControllerMethod(name: 'TestConnection', path: 'preferences/test', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'id', required: true, varType: VarType::INT)]
    public function testConnection(int $id): ApiResponse
    {
        return $this->privateResponse($this->wfNotificationPreferences->testConnection($id));
    }

    private function privateResponse(array $data): ApiResponse
    {
        // La boîte personnelle ne doit être ni mise en cache ni partagée.
        $response = new ApiResponse($data);
        $response->httpHeaders['Cache-Control'] = 'private, no-store';

        return $response;
    }
}
