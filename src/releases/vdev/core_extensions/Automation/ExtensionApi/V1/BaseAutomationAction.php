<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;

/** Base des handlers d'action d'automation. */
abstract class BaseAutomationAction extends BaseHelper implements IAutomationAction
{
    protected function actionException(\Throwable $exception, ActionContext $context): AutomationActionException
    {
        if ($exception instanceof AutomationActionException) {
            return $exception;
        }

        $this->logException($exception);

        return new AutomationActionException(
            AutomationActionErrorCode::ACTION_FAILED,
            $this->actionExceptionMessage($exception),
            $context->span,
            $exception,
        );
    }

    protected function actionExceptionMessage(\Throwable $exception): string
    {
        $message = trim($exception->getMessage());

        return $message === '' ? 'L’action a échoué.' : $message;
    }
}
