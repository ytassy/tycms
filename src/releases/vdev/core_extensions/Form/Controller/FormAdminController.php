<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Controller;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseController;
use YTassy\Tycms\CoreExts\Form\Traits\TraitFormWF;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam1;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam2;
use YTassy\Tycms\Routing\Annotation\Doc\VarType;

/**
 * API d'administration des formulaires.
 *
 * Le contrôleur reste une frontière HTTP : il décode les entrées, appelle le
 * workflow et transforme le résultat. Toute ACL dépendant du Space réel est
 * vérifiée par `WFFormDefinition`.
 */
#[Controller(name: 'administrator_api_forms_', isApi: true, path: 'administrator/api/forms')]
final class FormAdminController extends BaseController
{
    use TraitFormWF;

    #[ControllerMethod(name: 'directory', path: '')]
    public function directory(): ApiResponse
    {
        return new ApiResponse($this->wfFormDefinition->getDirectory());
    }

    #[ControllerMethod(name: 'create', path: '', methods: [RequestMethod::POST])]
    #[ControllerParam1(name: 'spaceId', required: true, varType: VarType::INT)]
    #[ControllerParam2(name: 'title', required: true, varType: VarType::STRING)]
    public function create(int $spaceId, string $title): ApiResponse
    {
        return new ApiResponse($this->wfFormDefinition->create($spaceId, $title));
    }

    #[ControllerMethod(name: 'types', path: 'types')]
    public function types(): ApiResponse
    {
        return new ApiResponse($this->wfFormDefinition->getQuestionTypes());
    }

    #[ControllerMethod(name: 'read', path: '{formId}', where: ['formId' => '\d+'])]
    public function read(int $formId): ApiResponse
    {
        return new ApiResponse($this->wfFormDefinition->getForm($formId));
    }

    #[ControllerMethod(name: 'save_draft', path: '{formId}/draft', methods: [RequestMethod::POST], where: ['formId' => '\d+'])]
    #[ControllerParam1(name: 'content', required: true, varType: VarType::STRING)]
    public function saveDraft(int $formId, string $content): ApiResponse
    {
        $result = $this->wfFormDefinition->saveDraft($formId, $this->decodeContent($content));

        return new ApiResponse($result, ($result['saved'] ?? false) === true ? 200 : 422);
    }

    #[ControllerMethod(name: 'draft_from_published', path: '{formId}/draft/from-published', methods: [RequestMethod::POST], where: ['formId' => '\d+'])]
    public function draftFromPublished(int $formId): ApiResponse
    {
        return new ApiResponse($this->wfFormDefinition->createDraftFromPublished($formId));
    }

    #[ControllerMethod(name: 'preview', path: '{formId}/preview', where: ['formId' => '\d+'])]
    public function preview(int $formId): ApiResponse
    {
        return new ApiResponse($this->wfFormDefinition->preview($formId));
    }

    #[ControllerMethod(name: 'preflight', path: '{formId}/publish/preflight', methods: [RequestMethod::POST], where: ['formId' => '\d+'])]
    public function preflight(int $formId): ApiResponse
    {
        return new ApiResponse($this->wfFormDefinition->preflight($formId));
    }

    #[ControllerMethod(name: 'publish', path: '{formId}/publish', methods: [RequestMethod::POST], where: ['formId' => '\d+'])]
    #[ControllerParam1(name: 'contentHash', required: true, varType: VarType::STRING)]
    public function publish(int $formId, string $contentHash): ApiResponse
    {
        $result = $this->wfFormDefinition->publish($formId, $contentHash);

        // Un contenu invalide reste une erreur de validation ; un conflit de
        // preflight ou une publication identique est un résultat métier.
        $code = match ($result['code'] ?? null) {
            'FORM_CONTENT_INVALID' => 422,
            'FORM_PREFLIGHT_STALE', 'FORM_VERSION_UNCHANGED' => 409,
            default => 200,
        };

        return new ApiResponse($result, $code);
    }

    #[ControllerMethod(name: 'archive', path: '{formId}/archive', methods: [RequestMethod::POST], where: ['formId' => '\d+'])]
    public function archive(int $formId): ApiResponse
    {
        return new ApiResponse($this->wfFormDefinition->archive($formId));
    }

    /** @return array<string, mixed> */
    private function decodeContent(string $content): array
    {
        $decoded = json_decode($content, true);

        if (!is_array($decoded) || array_is_list($decoded)) {
            ExceptionResponse::throwWarning('Le contenu du formulaire doit être un objet JSON.');
        }

        return $decoded;
    }
}
