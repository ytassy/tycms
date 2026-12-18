<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Controllers;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseController;
use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreAdditionalHelpers;
use YTassy\Tycms\CoreExts\Core\Views\Mfa;
use YTassy\Tycms\CoreExts\Core\WF\TraitWF;
use YTassy\Tycms\Response\HtmlResponse;
use YTassy\Tycms\Response\RedirectResponse;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;

#[Controller(name: 'Mfa', path: '', isApi: false)]
class MfaController extends BaseController
{
    use TraitCoreAdditionalHelpers;
    use TraitWF;

    #[ControllerMethod(name: 'MfaPage', path: 'mfa')]
    public function page(): HtmlResponse|RedirectResponse
    {
        if ($this->session->getUserId() !== null) {
            return new RedirectResponse($this->coreAuthenticationHelper->destination());
        }

        if (!$this->wfMfa->hasPendingLogin()) {
            $this->session->initialize();
            $this->session->setSpaceId($this->coreSpaceHelper->getCurrentSpace()->id);
            $this->pendingMessageQueue->warning('Votre vérification a expiré. Reconnectez-vous.');

            return new RedirectResponse($this->coreUserHelper->getLoginUrl());
        }

        $response = $this->getViewResponse(new Mfa($this));
        $response->httpHeaders['Cache-Control'] = 'private, no-store';
        $response->httpHeaders['Referrer-Policy'] = 'no-referrer';
        $response->httpHeaders['X-Robots-Tag'] = 'noindex, nofollow';

        return $response;
    }
}
