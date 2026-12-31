<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Automation\Actions;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionErrorCode;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionException;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\BaseAutomationAction;
use YTassy\Tycms\Response\ExceptionResponse;

/** Base des actions Form : conserve le message métier des réponses du CMS. */
abstract class FormAutomationAction extends BaseAutomationAction
{
    protected function actionException(\Throwable $exception, ActionContext $context): AutomationActionException
    {
        if ($exception instanceof AutomationActionException) {
            return $exception;
        }

        if ($exception instanceof ExceptionResponse) {
            return new AutomationActionException(
                AutomationActionErrorCode::ACTION_FAILED,
                self::exceptionMessage($exception),
                $context->span,
                $exception,
            );
        }

        $this->logException($exception);

        return new AutomationActionException(
            AutomationActionErrorCode::ACTION_FAILED,
            'L’action a échoué.',
            $context->span,
            $exception,
        );
    }

    private static function exceptionMessage(ExceptionResponse $exception): string
    {
        $message = $exception->getResponse()->getMessage();

        if (is_string($message) && trim($message) !== '') {
            return $message;
        }

        $cause = $exception->exception?->getMessage();

        return is_string($cause) && trim($cause) !== '' ? $cause : 'L’action a échoué.';
    }
}
