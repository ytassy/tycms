<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionException;
use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationActionDefinition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1\AutomationActionRegistry;
use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationParameterDefinition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationPrincipalType;
use YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1\AutomationTriggerRegistry;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\BaseAutomationAction;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\IAutomationAction;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\IAutomationProvider;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationTriggers;
use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationLanguageActions;
use YTassy\Tycms\CoreExts\Automation\Language\Action\IAutomationLanguageProvider;
use YTassy\Tycms\CoreExts\Automation\Language\DiagnosticCode;
use YTassy\Tycms\CoreExts\Automation\Language\Limits;
use YTassy\Tycms\CoreExts\Automation\Language\Registry\FunctionEffect;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourcePosition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourceSpan;
use YTassy\Tycms\CoreExts\Automation\Runtime\Action\RegistryActionDispatcher;
use YTassy\Tycms\CoreExts\Automation\Runtime\ExecutionBudget;
use YTassy\Tycms\CoreExts\Automation\Runtime\ExecutionException;
use YTassy\Tycms\CoreExts\Automation\Runtime\ExecutionContext;
use YTassy\Tycms\CoreExts\Automation\Runtime\ExecutionJournal;
use YTassy\Tycms\CoreExts\Automation\Runtime\RuntimeServices;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class RegistryActionDispatcherTest extends FrameworkTestCase
{
    #[Test]
    public function dispatchesToTheDeclaredHandlerWithAnExplicitContext(): void
    {
        $app = $this->applicationWithAccount();
        $registry = new AutomationActionRegistry($app);
        $registry->registerProvider('plg_test', new DispatcherTestProvider([
            new AutomationActionDefinition(
                'test::action',
                'Test',
                DispatcherTestAction::class,
                parameters: [new AutomationParameterDefinition('a', 'int')],
            ),
        ]));

        $services = $this->services();
        $dispatcher = new RegistryActionDispatcher($app, $registry);

        $result = $dispatcher->dispatch('test::action', [1], $this->span(), $services);

        self::assertSame(['ok' => true], $result);
        self::assertSame(42, DispatcherTestAction::$lastContext?->principalId);
        self::assertSame(7, DispatcherTestAction::$lastContext?->spaceId);
        self::assertSame(99, DispatcherTestAction::$lastContext?->runId);
        self::assertSame(['a' => 1], DispatcherTestAction::$lastParams);
    }

    #[Test]
    public function mapsPositionalArgumentsToParameterNames(): void
    {
        $app = $this->applicationWithAccount();
        $registry = new AutomationActionRegistry($app);
        $registry->registerProvider('plg_test', new DispatcherTestProvider([
            new AutomationActionDefinition(
                'test::params',
                'Test params',
                DispatcherTestAction::class,
                parameters: [
                    new AutomationParameterDefinition('first', 'int'),
                    new AutomationParameterDefinition('second', 'string'),
                ],
            ),
        ]));

        $dispatcher = new RegistryActionDispatcher($app, $registry);
        $result = $dispatcher->dispatch('test::params', [1, 'x'], $this->span(), $this->services());

        self::assertSame(['ok' => true], $result);
        self::assertSame(['first' => 1, 'second' => 'x'], DispatcherTestAction::$lastParams);
    }

    #[Test]
    public function unknownActionIsRejected(): void
    {
        $app = $this->createApplication();
        $dispatcher = new RegistryActionDispatcher($app, new AutomationActionRegistry($app));

        $this->expectException(ExecutionException::class);
        $dispatcher->dispatch('test::missing', [], $this->span(), $this->services());
    }

    #[Test]
    public function controlledActionFailureKeepsItsCodeAndMessage(): void
    {
        $app = $this->applicationWithAccount();
        $registry = new AutomationActionRegistry($app);
        $registry->registerProvider('plg_test', new DispatcherTestProvider([
            new AutomationActionDefinition(
                'test::failure',
                'Failure',
                DispatcherFailingAction::class,
            ),
        ]));
        $dispatcher = new RegistryActionDispatcher($app, $registry);

        try {
            $dispatcher->dispatch('test::failure', [], $this->span(), $this->services());
            self::fail('Une action en échec doit échouer.');
        } catch (ExecutionException $exception) {
            self::assertSame('test_controlled', $exception->diagnostic->code);
            self::assertSame('Message contrôlé.', $exception->diagnostic->message);
        }
    }

    #[Test]
    public function unknownActionUsesActionUnavailableCode(): void
    {
        $app = $this->createApplication();
        $dispatcher = new RegistryActionDispatcher($app, new AutomationActionRegistry($app));

        try {
            $dispatcher->dispatch('test::missing', [], $this->span(), $this->services());
            self::fail('Une action inconnue doit échouer.');
        } catch (ExecutionException $exception) {
            self::assertSame(DiagnosticCode::ACTION_UNAVAILABLE, $exception->diagnostic->code);
        }
    }

    #[Test]
    public function excludedEffectIsUnavailable(): void
    {
        $app = $this->createApplication();
        $registry = new AutomationActionRegistry($app);
        $registry->registerProvider('plg_test', new DispatcherTestProvider([
            new AutomationActionDefinition(
                'test::mail',
                'Mail',
                DispatcherTestAction::class,
                effect: FunctionEffect::EXTERNAL,
            ),
        ]));

        $dispatcher = new RegistryActionDispatcher($app, $registry, [FunctionEffect::EXTERNAL]);

        try {
            $dispatcher->dispatch('test::mail', [], $this->span(), $this->services());
            self::fail('Une action à effet exclu doit être indisponible.');
        } catch (ExecutionException $exception) {
            self::assertSame(DiagnosticCode::ACTION_UNAVAILABLE, $exception->diagnostic->code);
        }
    }

    #[Test]
    public function dispatchesForAServicePrincipal(): void
    {
        $app = $this->applicationWithAccount();
        $registry = new AutomationActionRegistry($app);
        $registry->registerProvider('plg_test', new DispatcherTestProvider([
            new AutomationActionDefinition('test::action', 'Test', DispatcherTestAction::class),
        ]));

        $dispatcher = new RegistryActionDispatcher($app, $registry);
        $dispatcher->dispatch('test::action', [], $this->span(), $this->services(AutomationPrincipalType::SERVICE));

        self::assertSame(AutomationPrincipalType::SERVICE, DispatcherTestAction::$lastContext?->principalType);
    }

    #[Test]
    #[Group('SEC-013')]
    public function rechecksTheAccountBeforeAnActionWithoutRequiredPermissions(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects(self::exactly(2))->method('selectOneOrNull')
            ->with(self::stringContains('blocked = 0'), [42])
            ->willReturn((object) ['id' => 42], null);
        $app = $this->applicationWithAccount($db);
        $registry = new AutomationActionRegistry($app);
        $registry->registerProvider('plg_test', new DispatcherTestProvider([
            new AutomationActionDefinition('test::action', 'Test', DispatcherTestAction::class),
        ]));
        $dispatcher = new RegistryActionDispatcher($app, $registry);
        $services = $this->services();

        self::assertSame(['ok' => true], $dispatcher->dispatch('test::action', [], $this->span(), $services));

        DispatcherTestAction::$lastContext = null;
        try {
            $dispatcher->dispatch('test::action', [], $this->span(), $services);
            self::fail('Un compte devenu indisponible ne doit plus lancer d’action.');
        } catch (ExecutionException $exception) {
            self::assertSame(DiagnosticCode::ACCESS_DENIED, $exception->diagnostic->code);
            self::assertNull(DispatcherTestAction::$lastContext);
        }
    }

    #[Test]
    #[Group('SEC-013')]
    public function activeAccountStillNeedsTheActionPermissionInTheExecutionSpace(): void
    {
        $app = $this->applicationWithAccount();
        $acl = $this->createMock(AclHelper::class);
        $acl->expects(self::once())->method('userHasGlobalPermission')
            ->with(42, 'plg_test__EXECUTE', 7)->willReturn(false);
        new ReflectionProperty(Application::class, 'sharedExtensionsClasses')->setValue($app, [AclHelper::class => $acl]);

        $registry = new AutomationActionRegistry($app);
        $registry->registerProvider('plg_test', new DispatcherTestProvider([
            new AutomationActionDefinition(
                'test::action',
                'Test',
                DispatcherTestAction::class,
                requiredPermissions: ['plg_test__EXECUTE'],
            ),
        ]));
        $dispatcher = new RegistryActionDispatcher($app, $registry);

        DispatcherTestAction::$lastContext = null;
        try {
            $dispatcher->dispatch('test::action', [], $this->span(), $this->services());
            self::fail('Un compte actif reste soumis à la permission de l’action.');
        } catch (ExecutionException $exception) {
            self::assertSame(DiagnosticCode::ACCESS_DENIED, $exception->diagnostic->code);
            self::assertNull(DispatcherTestAction::$lastContext);
        }
    }

    private function applicationWithAccount(?Database $db = null): Application
    {
        if ($db === null) {
            $db = $this->createStub(Database::class);
            $db->method('selectOneOrNull')->willReturn((object) ['id' => 42]);
        }

        $app = $this->createApplication();
        new ReflectionProperty(Application::class, 'database')->setValue($app, $db);

        return $app;
    }

    private function services(?string $principalType = 'user'): RuntimeServices
    {
        $limits = new Limits();
        $context = ExecutionContext::create(
            ['team' => 3],
            ['id' => 42, 'type' => $principalType],
            ['id' => 7, 'timezone' => 'UTC'],
            ['id' => 99, 'scenarioId' => 1, 'versionId' => 2, 'trigger' => 'manual'],
        );

        return new RuntimeServices(
            $context,
            new ExecutionBudget($limits),
            new ExecutionJournal(),
            $limits,
        );
    }

    private function span(): SourceSpan
    {
        $position = new SourcePosition(0, 1, 1);

        return new SourceSpan($position, $position);
    }
}

final class DispatcherTestProvider implements IAutomationProvider, IAutomationLanguageProvider
{
    /** @param list<AutomationActionDefinition> $actions */
    public function __construct(private readonly array $actions)
    {
    }

    public function coreOnRegisterLanguageActions(int $languageVersion, AutomationLanguageActions $actions): void
    {
        foreach ($this->actions as $action) {
            $actions->register($action);
        }
    }

    public function coreOnRegisterAutomationTriggers(AutomationTriggers $triggers): void
    {
    }
}

final class DispatcherTestAction extends BaseAutomationAction implements IAutomationAction
{
    public static ?ActionContext $lastContext = null;

    /** @var array<string, mixed> */
    public static array $lastParams = [];

    public function execute(ActionContext $context, array $params): mixed
    {
        self::$lastContext = $context;
        self::$lastParams = $params;

        return ['ok' => true];
    }
}

final class DispatcherFailingAction extends BaseAutomationAction implements IAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        throw new AutomationActionException(
            'test_controlled',
            'Message contrôlé.',
            $context->span,
        );
    }
}
