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
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam2;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam3;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam4;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam5;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerParam6;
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
    #[ControllerParam2(name: 'title', required: false, varType: VarType::STRING)]
    public function saveDraft(int $formId, string $content, ?string $title = null): ApiResponse
    {
        $result = $this->wfFormDefinition->saveDraft($formId, $this->decodeContent($content), $title);

        return new ApiResponse($result, ($result['saved'] ?? false) === true ? 200 : 422);
    }

    #[ControllerMethod(name: 'draft_from_published', path: '{formId}/draft/from-published', methods: [RequestMethod::POST], where: ['formId' => '\d+'])]
    public function draftFromPublished(int $formId): ApiResponse
    {
        return new ApiResponse($this->wfFormDefinition->createDraftFromPublished($formId));
    }

    #[ControllerMethod(name: 'preflight', path: '{formId}/publish/preflight', methods: [RequestMethod::POST], where: ['formId' => '\d+'])]
    public function preflight(int $formId): ApiResponse
    {
        return new ApiResponse($this->wfFormDefinition->preflight($formId));
    }

    #[ControllerMethod(name: 'publish', path: '{formId}/publish', methods: [RequestMethod::POST], where: ['formId' => '\d+'])]
    #[ControllerParam1(name: 'contentHash', required: true, varType: VarType::STRING)]
    #[ControllerParam3(name: 'mode', required: false, varType: VarType::STRING)]
    #[ControllerParam4(name: 'confirmations', required: false, varType: VarType::STRING)]
    public function publish(
        int $formId,
        string $contentHash,
        ?string $mode = null,
        ?string $confirmations = null,
    ): ApiResponse {
        $result = $this->wfFormDefinition->publish(
            $formId,
            $contentHash,
            $mode ?? 'keep',
            $this->decodeConfirmations($confirmations),
        );

        // Un contenu invalide reste une erreur de validation ; un conflit de
        // preflight, une publication identique ou une migration refusée sont
        // des résultats métier.
        $code = match ($result['code'] ?? null) {
            'FORM_CONTENT_INVALID' => 422,
            'FORM_PREFLIGHT_STALE',
            'FORM_VERSION_UNCHANGED',
            'FORM_PUBLISH_OPTIONS_INVALID',
            'FORM_MIGRATION_VOLUME_LIMIT',
            'FORM_MIGRATION_CONTEXT_UNSUPPORTED',
            'FORM_MIGRATION_EVALUATION_UNSUPPORTED',
            'FORM_MIGRATION_INCOMPATIBLE',
            'FORM_MIGRATION_REQUIRED_DEFAULT',
            'FORM_MIGRATION_VERSION_UNAVAILABLE',
            'FORM_MIGRATION_CONFIRMATION_REQUIRED' => 409,
            default => 200,
        };

        return new ApiResponse($result, $code);
    }

    /**
     * Décode la liste des identifiants de pertes confirmées.
     *
     * @return list<string>
     */
    private function decodeConfirmations(?string $encoded): array
    {
        if ($encoded === null || trim($encoded) === '') {
            return [];
        }

        $decoded = json_decode($encoded, true);

        if (!is_array($decoded) || !array_is_list($decoded) || count($decoded) > 1_000) {
            ExceptionResponse::throwWarning('Les confirmations de migration sont invalides.');
        }

        $confirmations = [];

        foreach ($decoded as $value) {
            if (!is_string($value) || $value === '') {
                ExceptionResponse::throwWarning('Les confirmations de migration sont invalides.');
            }

            $confirmations[$value] = $value;
        }

        return array_values($confirmations);
    }

    #[ControllerMethod(name: 'responses', path: '{formId}/responses', where: ['formId' => '\d+'])]
    #[ControllerParam1(name: 'status', required: false, varType: VarType::STRING)]
    #[ControllerParam2(name: 'respondentId', required: false, varType: VarType::INT)]
    #[ControllerParam3(name: 'dateFrom', required: false, varType: VarType::STRING)]
    #[ControllerParam4(name: 'dateTo', required: false, varType: VarType::STRING)]
    #[ControllerParam5(name: 'page', required: false, varType: VarType::INT)]
    #[ControllerParam6(name: 'perPage', required: false, varType: VarType::INT)]
    public function responses(
        int $formId,
        ?string $status = null,
        ?int $respondentId = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        ?int $page = null,
        ?int $perPage = null,
    ): ApiResponse {
        return new ApiResponse($this->wfFormResponse->list(
            $formId,
            [
                'status' => $status,
                'respondent_id' => $respondentId,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
            $page ?? 1,
            $perPage ?? 20,
        ));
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
