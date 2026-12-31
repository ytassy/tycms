<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationActionDefinition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1\AutomationActionRegistry;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationTriggerDefinition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1\AutomationTriggerRegistry;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\BaseAutomationAction;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\IAutomationProvider;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationTriggers;
use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationLanguageActions;
use YTassy\Tycms\CoreExts\Automation\Language\Action\IAutomationLanguageProvider;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\IAutomationAction;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class AutomationExtensionApiTest extends FrameworkTestCase
{
    #[Test]
    public function actionsAreRegisteredWithTheirOwnerAndInstanciatedLazily(): void
    {
        $app = $this->createApplication();
        $registry = new AutomationActionRegistry($app);

        $provider = new TestAutomationProvider([
            new AutomationActionDefinition('test::action', 'Test', TestAutomationHandler::class),
        ]);

        $registry->registerProvider('plg_test', $provider);

        self::assertTrue($registry->has('test::action'));
        self::assertSame('plg_test', $registry->ownerOf('test::action'));
        self::assertInstanceOf(TestAutomationHandler::class, $registry->createHandler('test::action'));
    }

    #[Test]
    public function duplicateActionIdentifierIsRejected(): void
    {
        $registry = new AutomationActionRegistry($this->createApplication());
        $definition = new AutomationActionDefinition('test::action', 'Test', TestAutomationHandler::class);

        $registry->registerProvider('plg_test', new TestAutomationProvider([$definition]));

        $this->expectException(\LogicException::class);
        $registry->registerProvider('plg_test', new TestAutomationProvider([$definition]));
    }

    #[Test]
    public function invalidActionIdentifierAndHandlerAreRejected(): void
    {
        $registry = new AutomationActionRegistry($this->createApplication());

        $this->expectException(\LogicException::class);
        $registry->registerProvider('plg_test', new TestAutomationProvider([
            new AutomationActionDefinition('bad', 'Test', TestAutomationHandler::class),
        ]));
    }

    #[Test]
    public function handlerMustImplementTheActionContract(): void
    {
        $registry = new AutomationActionRegistry($this->createApplication());

        $this->expectException(\LogicException::class);
        $registry->registerProvider('plg_test', new TestAutomationProvider([
            new AutomationActionDefinition('test::action', 'Test', \stdClass::class),
        ]));
    }

    #[Test]
    public function handlerCanImplementTheActionContractWithoutTheInternalBase(): void
    {
        $registry = new AutomationActionRegistry($this->createApplication());
        $registry->registerProvider('plg_test', new TestAutomationProvider([
            new AutomationActionDefinition(
                'test::contract',
                'Contract',
                ContractOnlyAutomationHandler::class,
            ),
        ]));

        self::assertInstanceOf(
            ContractOnlyAutomationHandler::class,
            $registry->createHandler('test::contract'),
        );
    }

    #[Test]
    public function triggersAreRegisteredWithOwnerAndValidated(): void
    {
        $registry = new AutomationTriggerRegistry($this->createApplication());
        $provider = new TestAutomationProvider([], [
            new AutomationTriggerDefinition('core.user.created', 'Création d’utilisateur'),
        ]);

        $registry->registerProvider('plg_core', $provider);

        self::assertTrue($registry->has('core.user.created'));
        self::assertSame('plg_core', $registry->ownerOf('core.user.created'));
    }

    #[Test]
    public function invalidTriggerIdentifierIsRejected(): void
    {
        $registry = new AutomationTriggerRegistry($this->createApplication());

        $this->expectException(\LogicException::class);
        $registry->registerProvider('plg_core', new TestAutomationProvider([], [
            new AutomationTriggerDefinition('bad', 'Test'),
        ]));
    }
}

final class TestAutomationProvider implements IAutomationProvider, IAutomationLanguageProvider
{
    /**
     * @param list<AutomationActionDefinition> $actions
     * @param list<AutomationTriggerDefinition> $triggers
     */
    public function __construct(
        private readonly array $actions = [],
        private readonly array $triggers = [],
    ) {
    }

    public function coreOnRegisterLanguageActions(int $languageVersion, AutomationLanguageActions $actions): void
    {
        foreach ($this->actions as $action) {
            $actions->register($action);
        }
    }

    public function coreOnRegisterAutomationTriggers(AutomationTriggers $triggers): void
    {
        foreach ($this->triggers as $trigger) {
            $triggers->register($trigger);
        }
    }
}

final class TestAutomationHandler extends BaseAutomationAction implements IAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        return ['ok' => true];
    }
}

final class ContractOnlyAutomationHandler implements IAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        return null;
    }
}
