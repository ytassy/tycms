<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Controllers;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseController;
use YTassy\Tycms\CoreExts\Core\Views\ConfirmEmail;
use YTassy\Tycms\CoreExts\Core\WF\TraitWF;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Response\HtmlResponse;
use YTassy\Tycms\Response\RedirectResponse;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam1;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;

#[Controller(name: 'ConfirmEmail', path: '', isApi: false)]
class ConfirmEmailController extends BaseController
{
    use TraitWF;

    #[ControllerMethod(name: 'ConfirmEmailPage', path: 'confirm-email/{token}')]
    public function page(string $token): HtmlResponse
    {
        $response = $this->getViewResponse(new ConfirmEmail(
            $this,
            $token,
            $this->wfEmailChange->isValidToken($token),
            $this->session->getCsrfToken(),
        ));

        return $this->protectPage($response);
    }

    #[ControllerMethod(name: 'ConfirmEmailSave', path: 'confirm-email/{token}', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'csrf_token', required: true, varType: VarType::STRING)]
    public function save(string $token, string $csrf_token): RedirectResponse
    {
        if (!$this->session->verifyCsrfToken($csrf_token)) {
            ExceptionResponse::throwWarning('Jeton de formulaire invalide. Rechargez la page.');
        }

        $this->wfEmailChange->confirm($token);
        $this->pendingMessageQueue->success('Votre adresse e-mail a été confirmée. Vous pouvez vous connecter.');

        return new RedirectResponse($this->coreUserHelper->getLoginUrl());
    }

    private function protectPage(HtmlResponse $response): HtmlResponse
    {
        $response->httpHeaders['Cache-Control'] = 'private, no-store';
        $response->httpHeaders['Referrer-Policy'] = 'no-referrer';
        $response->httpHeaders['X-Robots-Tag'] = 'noindex, nofollow';

        return $response;
    }
}
