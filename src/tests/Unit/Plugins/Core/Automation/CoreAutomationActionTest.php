<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionErrorCode;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionException;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourcePosition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourceSpan;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\CoreAutomationAction;
use YTassy\Tycms\Exceptions\AccessDeniedException;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class CoreAutomationActionTest extends FrameworkTestCase
{
    #[Test]
    public function controlledExceptionsKeepASafeCodeAndMessage(): void
    {
        $action = $this->action();

        $denied = $action->failure(new AccessDeniedException(), $this->context());
        self::assertSame(AutomationActionErrorCode::ACTION_FAILED, $denied->errorCode);
        self::assertSame('Accès refusé.', $denied->getMessage());

        $invalid = $action->failure(new \InvalidArgumentException('Rôle introuvable.'), $this->context());
        self::assertSame(AutomationActionErrorCode::INVALID_ARGUMENT, $invalid->errorCode);
        self::assertSame('Rôle introuvable.', $invalid->getMessage());
    }

    #[Test]
    public function unexpectedExceptionsDoNotExposeTheirInternalMessage(): void
    {
        $failure = $this->action()->failure(
            new \RuntimeException('Détail SQL interne.'),
            $this->context(),
        );

        self::assertSame(AutomationActionErrorCode::ACTION_FAILED, $failure->errorCode);
        self::assertSame('L’action a échoué.', $failure->getMessage());
        self::assertStringNotContainsString('SQL', $failure->getMessage());
    }

    private function action(): CoreAutomationAction
    {
        return new class($this->createApplication()) extends CoreAutomationAction {
            public function execute(ActionContext $context, array $params): mixed
            {
                return null;
            }

            public function failure(
                \Throwable $exception,
                ActionContext $context,
            ): AutomationActionException {
                return $this->actionException($exception, $context);
            }
        };
    }

    private function context(): ActionContext
    {
        $position = new SourcePosition(0, 1, 1);

        return new ActionContext(
            principalType: 'user',
            principalId: 1,
            spaceId: 1,
            runId: null,
            scenarioId: 1,
            versionId: 1,
            span: new SourceSpan($position, $position),
        );
    }
}
