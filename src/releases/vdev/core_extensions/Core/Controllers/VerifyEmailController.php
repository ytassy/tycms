<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Controllers;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseController;
use YTassy\Tycms\CoreExts\Core\Views\VerifyEmail;
use YTassy\Tycms\CoreExts\Core\WF\TraitWF;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Response\HtmlResponse;
use YTassy\Tycms\Response\RedirectResponse;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam1;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;

#[Controller(name: 'VerifyEmail', path: '', isApi: false)]
class VerifyEmailController extends BaseController
{
    use TraitWF;

    #[ControllerMethod(name: 'VerifyEmailPage', path: 'verify-email/{token}')]
    public function page(string $token): HtmlResponse
    {
        $response = $this->getViewResponse(new VerifyEmail(
            $this,
            $token,
            $this->wfEmailVerification->isValidToken($token),
            $this->session->getCsrfToken(),
        ));

        return $this->protectPage($response);
    }

    #[ControllerMethod(name: 'VerifyEmailSave', path: 'verify-email/{token}', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'csrf_token', required: true, varType: VarType::STRING)]
    public function save(string $token, string $csrf_token): RedirectResponse
    {
        if (!$this->session->verifyCsrfToken($csrf_token)) {
            ExceptionResponse::throwWarning('Jeton de formulaire invalide. Rechargez la page.');
        }

        if (!$this->wfEmailVerification->confirm($token)) {
            $this->pendingMessageQueue->warning('Ce lien de validation est invalide ou a expiré.');
        } else {
            $this->pendingMessageQueue->success('Votre adresse e-mail est validée. Vous pouvez vous connecter.');
        }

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
