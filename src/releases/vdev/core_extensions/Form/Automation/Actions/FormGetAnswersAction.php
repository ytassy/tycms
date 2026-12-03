<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\BaseAutomationAction;
use YTassy\Tycms\CoreExts\Automation\Runtime\ValueTools;
use YTassy\Tycms\CoreExts\Form\Automation\FormAnswerReader;
use YTassy\Tycms\CoreExts\Form\Helper\FormResponseHelper;

/** Lit au plus cinquante réponses ciblées d'un formulaire. */
final class FormGetAnswersAction extends BaseAutomationAction
{
    private const MAX_QUESTIONS = 50;

    public function execute(ActionContext $context, array $params): mixed
    {
        $responseId = ValueTools::assertInt($params['responseId'] ?? null, $context->span);
        $questionIds = $params['questionIds'] ?? null;

        if (!is_array($questionIds) || !array_is_list($questionIds)
            || count($questionIds) < 1 || count($questionIds) > self::MAX_QUESTIONS) {
            throw $this->actionException(
                new \InvalidArgumentException('Liste de questions invalide ou trop longue.'),
                $context,
            );
        }

        $unique = [];

        foreach ($questionIds as $questionId) {
            if (!is_string($questionId) || $questionId === '' || isset($unique[$questionId])) {
                throw $this->actionException(new \InvalidArgumentException('Identifiant de question invalide.'), $context);
            }

            $unique[$questionId] = true;
        }

        try {
            $response = $this->getSharedExtensionsClass(FormResponseHelper::class)->findById($responseId);

            if ($response === null) {
                throw new \RuntimeException('Réponse introuvable.');
            }

            return $this->getSharedExtensionsClass(FormAnswerReader::class)
                ->readMany($response, $context->spaceId, array_keys($unique));
        } catch (\Throwable $exception) {
            throw $this->actionException($exception, $context);
        }
    }
}
