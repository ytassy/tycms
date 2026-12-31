<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionArguments;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionErrorCode;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionException;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\BaseAutomationAction;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourcePosition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourceSpan;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class AutomationActionSdkTest extends FrameworkTestCase
{
    #[Test]
    public function wrongArgumentTypesRaiseThePublicActionException(): void
    {
        try {
            ActionArguments::assertInt('5', $this->span());
            self::fail('Un entier sous forme de chaîne doit être refusé.');
        } catch (AutomationActionException $exception) {
            self::assertSame(AutomationActionErrorCode::TYPE_ERROR, $exception->errorCode);
            self::assertSame('Type int attendu, string fourni.', $exception->getMessage());
        }
    }

    #[Test]
    public function aControlledErrorKeepsItsCodeAndMessage(): void
    {
        $exception = ActionArguments::error('custom_code', 'Message contrôlé.', $this->span());

        self::assertSame('custom_code', $exception->errorCode);
        self::assertSame('Message contrôlé.', $exception->getMessage());
    }

    #[Test]
    public function thePublicBaseConvertsUnexpectedFailures(): void
    {
        $action = new class($this->createApplication()) extends BaseAutomationAction {
            public function execute(ActionContext $context, array $params): mixed
            {
                return null;
            }

            public function failure(\Throwable $exception, ActionContext $context): AutomationActionException
            {
                return $this->actionException($exception, $context);
            }
        };

        $failure = $action->failure(new \RuntimeException('Échec de test.'), $this->context());

        self::assertSame(AutomationActionErrorCode::ACTION_FAILED, $failure->errorCode);
        self::assertSame('Échec de test.', $failure->getMessage());
    }

    private function context(): ActionContext
    {
        $span = $this->span();

        return new ActionContext(
            'user',
            1,
            1,
            null,
            1,
            1,
            $span,
        );
    }

    private function span(): SourceSpan
    {
        $position = new SourcePosition(0, 1, 1);

        return new SourceSpan($position, $position);
    }
}
