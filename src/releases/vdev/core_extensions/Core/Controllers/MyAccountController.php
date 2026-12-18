<?php

namespace YTassy\Tycms\CoreExts\Core\Controllers;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseController;
use YTassy\Tycms\CoreExts\Core\WF\TraitWF;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Response\Response;
use YTassy\Tycms\Routing\Annotation\Doc\{Controller, ControllerMethod, ControllerParam1, ControllerParam2, ControllerParam3, ControllerParam4, VarType};
use YTassy\Tycms\Routing\Annotation\NoTransaction;

#[Controller(name: 'MyAccount', isApi: true, path: 'account/api')]
class MyAccountController extends BaseController
{
    use TraitWF;

    #[ControllerMethod(name: 'Read', path: '')]
    public function read(): ApiResponse
    {
        return $this->privateResponse($this->wfMyAccount->read());
    }

    #[ControllerMethod(name: 'Save', path: 'save', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'data', required: true, varType: VarType::JSON)]
    public function save(mixed $data): ApiResponse
    {
        return $this->privateResponse($this->wfMyAccount->save($data));
    }

    #[ControllerMethod(name: 'Password', path: 'password', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'current', required: true, varType: VarType::STRING)]
    #[ControllerParam2(name: 'password', required: true, varType: VarType::STRING)]
    #[ControllerParam3(name: 'confirmation', required: true, varType: VarType::STRING)]
    public function password(string $current, string $password, string $confirmation): ApiResponse
    {
        return $this->privateResponse($this->wfMyAccount->changePassword($current, $password, $confirmation));
    }

    #[ControllerMethod(name: 'Unlink', path: 'sso/unlink', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'linkId', required: true, varType: VarType::INT)]
    public function unlink(int $linkId): ApiResponse
    {
        return $this->privateResponse($this->wfMyAccount->unlink($linkId));
    }

    #[ControllerMethod(name: 'StartSso', path: 'sso/start', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'providerId', required: true, varType: VarType::INT)]
    #[ControllerParam2(name: 'returnPath', required: true, varType: VarType::STRING)]
    public function startSso(int $providerId, string $returnPath): ApiResponse
    {
        return $this->privateResponse(['url' => $this->wfSso->startLink($providerId, $returnPath)]);
    }

    #[ControllerMethod(name: 'StartIntegration', path: 'integrations/start', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'providerId', required: true, varType: VarType::INT)]
    #[ControllerParam2(name: 'returnPath', required: true, varType: VarType::STRING)]
    public function startIntegration(int $providerId, string $returnPath): ApiResponse
    {
        return $this->privateResponse(['url' => $this->wfOAuthIntegration->start($providerId, $returnPath)]);
    }

    #[ControllerMethod(name: 'DisconnectIntegration', path: 'integrations/disconnect', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'providerId', required: true, varType: VarType::INT)]
    public function disconnectIntegration(int $providerId): ApiResponse
    {
        $this->wfMyAccount->requireAccount();
        $this->wfOAuthIntegration->disconnect($providerId);
        return $this->privateResponse($this->wfMyAccount->read());
    }

    #[ControllerMethod(name: 'MfaRead', path: 'mfa')]
    public function mfaRead(): ApiResponse
    {
        $user = $this->wfMyAccount->requireAccount();

        return $this->privateResponse($this->wfMfa->accountState((int) $user->id));
    }

    #[ControllerMethod(name: 'MfaStart', path: 'mfa/start', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'method', required: true, varType: VarType::STRING)]
    #[ControllerParam2(name: 'phone', required: false, varType: VarType::STRING)]
    #[ControllerParam3(name: 'label', required: false, varType: VarType::STRING)]
    public function mfaStart(string $method, ?string $phone, ?string $label): Response
    {
        $user = $this->wfMyAccount->requireAccount();
        try {
            return $this->privateResponse($this->wfMfa->enrollStart($method, $phone, $label ?? '', false));
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'MfaConfirm', path: 'mfa/confirm', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'method', required: true, varType: VarType::STRING)]
    #[ControllerParam2(name: 'code', required: false, varType: VarType::STRING)]
    #[ControllerParam3(name: 'label', required: false, varType: VarType::STRING)]
    public function mfaConfirm(string $method, ?string $code, ?string $label): Response
    {
        $user = $this->wfMyAccount->requireAccount();
        try {
            return $this->privateResponse($this->wfMfa->enrollConfirm($method, $code ?? '', $label ?? '', false));
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'MfaTelegramPoll', path: 'mfa/telegram/poll', methods: [RequestMethod::POST])]
    #[NoTransaction]
    public function mfaTelegramPoll(): Response
    {
        $user = $this->wfMyAccount->requireAccount();
        try {
            return $this->privateResponse($this->wfMfa->telegramAccountEnrollmentPoll((int) $user->id));
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'MfaRemove', path: 'mfa/remove', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'factorId', required: true, varType: VarType::INT)]
    public function mfaRemove(int $factorId): Response
    {
        $user = $this->wfMyAccount->requireAccount();
        try {
            return $this->privateResponse($this->wfMfa->removeFactor((int) $user->id, $factorId));
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'MfaBackupCodes', path: 'mfa/backup-codes', methods: [RequestMethod::POST])]
    public function mfaBackupCodes(): Response
    {
        $user = $this->wfMyAccount->requireAccount();
        try {
            return $this->privateResponse($this->wfMfa->regenerateBackupCodes((int) $user->id));
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'Reauth', path: 'reauth', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'method', required: true, varType: VarType::STRING)]
    #[ControllerParam2(name: 'password', required: false, varType: VarType::STRING)]
    #[ControllerParam3(name: 'factorId', required: false, varType: VarType::INT)]
    #[ControllerParam4(name: 'code', required: false, varType: VarType::STRING)]
    public function reauth(string $method, ?string $password, ?int $factorId, ?string $code): Response
    {
        $user = $this->wfMyAccount->requireAccount();
        try {
            return $this->privateResponse($this->wfMfa->reauth((int) $user->id, $method, $password, $factorId, $code));
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'ReauthSend', path: 'reauth/send', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'factorId', required: true, varType: VarType::INT)]
    public function reauthSend(int $factorId): Response
    {
        $user = $this->wfMyAccount->requireAccount();
        try {
            return $this->privateResponse($this->wfMfa->reauthSend((int) $user->id, $factorId));
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'ReauthTelegramStart', path: 'reauth/telegram/start', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'factorId', required: true, varType: VarType::INT)]
    public function reauthTelegramStart(int $factorId): Response
    {
        $user = $this->wfMyAccount->requireAccount();
        try {
            return $this->privateResponse($this->wfMfa->startTelegramReauth((int) $user->id, $factorId));
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'ReauthTelegramPoll', path: 'reauth/telegram/poll', methods: [RequestMethod::POST])]
    #[NoTransaction]
    public function reauthTelegramPoll(): Response
    {
        $user = $this->wfMyAccount->requireAccount();
        try {
            return $this->privateResponse($this->wfMfa->telegramReauthPoll((int) $user->id));
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'ReauthTelegramComplete', path: 'reauth/telegram/complete', methods: [RequestMethod::POST])]
    public function reauthTelegramComplete(): Response
    {
        $user = $this->wfMyAccount->requireAccount();
        try {
            return $this->privateResponse($this->wfMfa->completeTelegramReauth((int) $user->id));
        } catch (ExceptionResponse $error) {
            return $error->getResponse();
        }
    }

    #[ControllerMethod(name: 'ReauthSso', path: 'reauth/sso', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'providerId', required: true, varType: VarType::INT)]
    #[ControllerParam2(name: 'returnPath', required: true, varType: VarType::STRING)]
    public function reauthSso(int $providerId, string $returnPath): ApiResponse
    {
        $this->wfMyAccount->requireAccount();

        return $this->privateResponse(['url' => $this->wfSso->startReauth($providerId, $returnPath)]);
    }

    #[ControllerMethod(name: 'ReauthLogout', path: 'reauth/logout', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'returnPath', required: true, varType: VarType::STRING)]
    public function reauthLogout(string $returnPath): ApiResponse
    {
        $user = $this->wfMyAccount->requireAccount();
        try {
            $intent = $this->wfMfa->createReauthIntent((int) $user->id, $returnPath);
        } catch (\InvalidArgumentException) {
            ExceptionResponse::throwWarning('La destination de retour est invalide.');
        }

        $loginUrl = $this->coreUserHelper->getLoginUrl();
        $separator = str_contains($loginUrl, '?') ? '&' : '?';
        $url = $loginUrl . $separator . 'reauth=' . rawurlencode($intent);
        $this->session->destroy();

        return $this->privateResponse(['url' => $url]);
    }

    #[ControllerMethod(name: 'EmailCancel', path: 'email/cancel', methods: [RequestMethod::POST])]
    public function emailCancel(): ApiResponse
    {
        $user = $this->wfMyAccount->requireAccount();
        $this->wfEmailChange->cancel((int) $user->id);

        return $this->privateResponse($this->wfMyAccount->read());
    }

    private function privateResponse(array $data): ApiResponse
    {
        // Les réponses POST contiennent elles aussi le profil ou une URL d'autorisation sensible.
        $response = new ApiResponse($data);
        $response->httpHeaders['Cache-Control'] = 'private, no-store';
        return $response;
    }
}
