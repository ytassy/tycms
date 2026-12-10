<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\BaseAutomationAction;
use YTassy\Tycms\CoreExts\Automation\Runtime\ValueTools;
use YTassy\Tycms\CoreExts\Form\Automation\FormAnswerReader;
use YTassy\Tycms\CoreExts\Form\Helper\FormResponseHelper;

/** Lit une réponse ciblée d'un formulaire. */
final class FormGetAnswerAction extends BaseAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        $responseId = ValueTools::assertInt($params['responseId'] ?? null, $context->span);
        $questionId = $params['questionId'] ?? null;

        if (!is_string($questionId) || $questionId === '') {
            throw $this->actionException(new \InvalidArgumentException('Identifiant de question invalide.'), $context);
        }

        try {
            $response = $this->getSharedExtensionsClass(FormResponseHelper::class)->findById($responseId);

            $reader = $this->getSharedExtensionsClass(FormAnswerReader::class);

            if ($response === null) {
                return $reader->readTransient($context->input, $questionId);
            }

            return $reader->read($response, $context->spaceId, $questionId);
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
