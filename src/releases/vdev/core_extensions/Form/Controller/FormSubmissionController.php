<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Controller;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseController;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeException;
use YTassy\Tycms\CoreExts\Form\Traits\TraitFormWF;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam1;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam2;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam3;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam4;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;

/**
 * Soumission publique d'un formulaire.
 *
 * Le contrôleur ne choisit ni le formulaire, ni la version, ni l'hôte : tout
 * vient du jeton signé. Les erreurs de saisie attendues sont renvoyées en 422
 * avec des codes stables ; les refus de sécurité restent génériques.
 */
#[Controller(name: 'form_api_', isApi: true, path: 'form/api')]
final class FormSubmissionController extends BaseController
{
    use TraitFormWF;

    #[ControllerMethod(name: 'submit', path: 'submissions', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'token', required: true, varType: VarType::STRING)]
    #[ControllerParam2(name: 'answers', required: true, varType: VarType::STRING)]
    #[ControllerParam3(name: 'captcha_challenge_id', required: false, varType: VarType::STRING)]
    #[ControllerParam4(name: 'captcha_nonce', required: false, varType: VarType::STRING)]
    public function submit(
        string $token,
        string $answers,
        ?string $captcha_challenge_id = null,
        ?string $captcha_nonce = null,
    ): ApiResponse {
        $decoded = json_decode($answers, true);

        if (!is_array($decoded) || (array_is_list($decoded) && $decoded !== [])) {
            return new ApiResponse(['submitted' => false, 'message' => 'Requête invalide.'], 400);
        }

        try {
            $result = $this->wfFormSubmission->submit(
                $token,
                $decoded,
                $captcha_challenge_id,
                $captcha_nonce,
            );
        } catch (FormRuntimeException $exception) {
            return new ApiResponse([
                'submitted' => false,
                'code' => $exception->errorCode,
                'message' => 'Le formulaire est indisponible.',
            ], $this->statusFor($exception->errorCode));
        }

        return new ApiResponse($result, ($result['submitted'] ?? false) === true ? 200 : 422);
    }

    private function statusFor(string $code): int
    {
        return match ($code) {
            'payload_too_large' => 413,
            'throttled' => 429,
            'captcha_required', 'captcha_invalid' => 422,
            'preparation_failed', 'preparation_unavailable' => 503,
            default => 400,
        };
    }
}
