<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Controller;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseController;
use YTassy\Tycms\CoreExts\Form\Traits\TraitFormWF;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam1;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;

/**
 * Lecture, modification et suppression d'une réponse.
 *
 * Toute ACL et tout contrôle de Space sont faits par le WF.
 */
#[Controller(name: 'administrator_api_form_responses_', isApi: true, path: 'administrator/api/form-responses')]
final class FormResponseAdminController extends BaseController
{
    use TraitFormWF;

    #[ControllerMethod(name: 'read', path: '{responseId}', where: ['responseId' => '\d+'])]
    public function read(int $responseId): ApiResponse
    {
        return new ApiResponse($this->wfFormResponse->read($responseId));
    }

    #[ControllerMethod(name: 'update', path: '{responseId}', methods: [RequestMethod::POST], where: ['responseId' => '\d+'])]
    #[ControllerParam1(name: 'answers', required: true, varType: VarType::STRING)]
    public function update(int $responseId, string $answers): ApiResponse
    {
        $decoded = json_decode($answers, true);

        if (!is_array($decoded) || (array_is_list($decoded) && $decoded !== [])) {
            ExceptionResponse::throwWarning('Les réponses doivent être un objet JSON.');
        }

        $result = $this->wfFormResponse->update($responseId, $decoded);
        $code = match ($result['code'] ?? null) {
            'FORM_RESPONSE_EVALUATION_UNAVAILABLE', 'FORM_RESPONSE_CONTEXT_UNAVAILABLE' => 409,
            default => ($result['saved'] ?? false) === true ? 200 : 422,
        };

        return new ApiResponse($result, $code);
    }

    #[ControllerMethod(name: 'delete', path: '{responseId}/delete', methods: [RequestMethod::POST], where: ['responseId' => '\d+'])]
    public function delete(int $responseId): ApiResponse
    {
        return new ApiResponse($this->wfFormResponse->delete($responseId));
    }
}
