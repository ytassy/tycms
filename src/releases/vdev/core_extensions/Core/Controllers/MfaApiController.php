<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Controllers;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseController;
use YTassy\Tycms\CoreExts\Core\WF\TraitWF;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Response\Response;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam1;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam2;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam3;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;
use YTassy\Tycms\Routing\Annotation\NoTransaction;

#[Controller(name: 'MfaApi', isApi: true, path: 'auth/api/mfa')]
class MfaApiController extends BaseController
{
    use TraitWF;

    #[ControllerMethod(name: 'Verify', path: 'verify', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'method', required: true, varType: VarType::STRING)]
    #[ControllerParam2(name: 'factorId', required: false, varType: VarType::INT)]
    #[ControllerParam3(name: 'code', required: true, varType: VarType::STRING)]
    public function verify(string $method, ?int $factorId, string $code): Response
    {
        try {
            return $this->privateResponse($this->wfMfa->verifyLogin($method, $factorId, $code));
        } catch (ExceptionResponse $error) {
            // Un échec doit valider le compteur de tentatives avant la réponse.
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'Send', path: 'send', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'method', required: true, varType: VarType::STRING)]
    #[ControllerParam2(name: 'factorId', required: true, varType: VarType::INT)]
    public function send(string $method, int $factorId): Response
    {
        try {
            return $this->privateResponse($this->wfMfa->sendLoginCode($method, $factorId));
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'TelegramStart', path: 'telegram/start', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'factorId', required: true, varType: VarType::INT)]
    public function telegramStart(int $factorId): Response
    {
        try {
            return $this->privateResponse($this->wfMfa->startTelegramLogin($factorId));
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'TelegramPoll', path: 'telegram/poll', methods: [RequestMethod::POST])]
    #[NoTransaction]
    public function telegramPoll(): Response
    {
        try {
            return $this->privateResponse($this->wfMfa->telegramPendingPoll());
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'TelegramComplete', path: 'telegram/complete', methods: [RequestMethod::POST])]
    public function telegramComplete(): Response
    {
        try {
            return $this->privateResponse($this->wfMfa->completeTelegramLogin());
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'EnrollStart', path: 'enroll/start', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'method', required: true, varType: VarType::STRING)]
    #[ControllerParam2(name: 'phone', required: false, varType: VarType::STRING)]
    #[ControllerParam3(name: 'label', required: false, varType: VarType::STRING)]
    public function enrollStart(string $method, ?string $phone, ?string $label): Response
    {
        try {
            return $this->privateResponse($this->wfMfa->enrollStart($method, $phone, $label ?? '', true));
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'EnrollConfirm', path: 'enroll/confirm', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'method', required: true, varType: VarType::STRING)]
    #[ControllerParam2(name: 'code', required: false, varType: VarType::STRING)]
    #[ControllerParam3(name: 'label', required: false, varType: VarType::STRING)]
    public function enrollConfirm(string $method, ?string $code, ?string $label): Response
    {
        try {
            return $this->privateResponse($this->wfMfa->enrollConfirm($method, $code ?? '', $label ?? '', true));
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'Cancel', path: 'cancel', methods: [RequestMethod::POST])]
    public function cancel(): ApiResponse
    {
        $loginUrl = $this->coreUserHelper->getLoginUrl();
        $this->wfMfa->cancelPending();
        $this->session->destroy();

        return $this->privateResponse(['url' => $loginUrl]);
    }

    private function privateResponse(array $data): ApiResponse
    {
        $response = new ApiResponse($data);
        $response->httpHeaders['Cache-Control'] = 'private, no-store';

        return $response;
    }
}
