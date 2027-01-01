<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionErrorCode;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageComponentRegistry;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageDocumentInput;

/** Socle commun des actions qui enregistrent une page. */
abstract class AbstractPageSaveAction extends CoreAutomationAction
{
    /**
     * Décode le document JSON v3 sans convertir les objets en tableaux.
     *
     * Le langage ne distingue pas un objet vide d'un tableau vide : le
     * document doit donc rester une chaîne JSON jusqu'au serveur, qui
     * reconstruit les objets nécessaires à `PageDocument`.
     */
    protected function decodeDocument(mixed $dataJson, int $type, ActionContext $context): ?object
    {
        if ($type !== 2) {
            return null;
        }

        if (is_array($dataJson)) {
            try {
                /** @var PageComponentRegistry $registry */
                $registry = $this->getSharedExtensionsClass(PageComponentRegistry::class);

                return PageDocumentInput::fromAgentValue($dataJson, $registry);
            } catch (\InvalidArgumentException $exception) {
                throw ActionArguments::error(
                    AutomationActionErrorCode::INVALID_ARGUMENT,
                    $exception->getMessage(),
                    $context->span,
                );
            }
        }

        if (!is_string($dataJson)) {
            throw ActionArguments::error(
                AutomationActionErrorCode::INVALID_ARGUMENT,
                'Document de page attendu : chaîne JSON ou map.',
                $context->span,
            );
        }

        if (trim($dataJson) === '') {
            throw ActionArguments::error(
                AutomationActionErrorCode::INVALID_ARGUMENT,
                'Document de page JSON requis pour une page de type 2.',
                $context->span,
            );
        }

        try {
            $document = json_decode($dataJson, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $this->logException($exception);

            throw ActionArguments::error(
                AutomationActionErrorCode::INVALID_ARGUMENT,
                'Document de page JSON invalide.',
                $context->span,
            );
        }

        if (!is_object($document)) {
            throw ActionArguments::error(
                AutomationActionErrorCode::INVALID_ARGUMENT,
                'Document de page JSON invalide.',
                $context->span,
            );
        }

        return $document;
    }
}
