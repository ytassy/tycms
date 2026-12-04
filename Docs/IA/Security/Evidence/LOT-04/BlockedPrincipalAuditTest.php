<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\SecurityAudit\Lot04;

use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\AutomationActionDefinition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\AutomationActionRegistry;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\AutomationTriggerRegistry;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\BaseAutomationAction;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\IAutomationProvider;
use YTassy\Tycms\CoreExts\Automation\Language\DiagnosticCode;
use YTassy\Tycms\CoreExts\Automation\Language\Limits;
use YTassy\Tycms\CoreExts\Automation\Language\SourcePosition;
use YTassy\Tycms\CoreExts\Automation\Language\SourceSpan;
use YTassy\Tycms\CoreExts\Automation\Runtime\Action\RegistryActionDispatcher;
use YTassy\Tycms\CoreExts\Automation\Runtime\AutomationRunExecutor;
use YTassy\Tycms\CoreExts\Automation\Runtime\ExecutionBudget;
use YTassy\Tycms\CoreExts\Automation\Runtime\ExecutionContext;
use YTassy\Tycms\CoreExts\Automation\Runtime\ExecutionException;
use YTassy\Tycms\CoreExts\Automation\Runtime\ExecutionJournal;
use YTassy\Tycms\CoreExts\Automation\Runtime\RuntimeServices;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceHelper;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Session\RunSession;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

/**
 * Sonde de comportement courant, hors suite unitaire normale.
 * L'acceptation d'un compte bloqué est le défaut observé, pas le contrat voulu.
 * Après correction, inverser ce cas pour exiger le refus avant le handler.
 */
final class BlockedPrincipalAuditTest extends FrameworkTestCase
{
    #[DataProvider('accountStates')]
    public function testCurrentAuthorPathDispatchesForBothActiveAndBlockedAccounts(bool $blocked): void
    {
        [$app, $registry, $principal] = $this->fixture($blocked, true);
        $result = (new RegistryActionDispatcher($app, $registry))
            ->dispatch('audit::marker', [], $this->span(), $this->services($principal));

        self::assertSame(42, $principal['id']);
        self::assertSame('handler exécuté', $result);
    }

    public static function accountStates(): iterable
    {
        yield 'témoin actif' => [false];
        yield 'défaut : compte bloqué' => [true];
    }

    public function testPermissionWithdrawalStillRefusesTheSameAction(): void
    {
        [$app, $registry, $principal] = $this->fixture(false, false);

        try {
            (new RegistryActionDispatcher($app, $registry))
                ->dispatch('audit::marker', [], $this->span(), $this->services($principal));
            self::fail('Une permission retirée doit être refusée.');
        } catch (ExecutionException $exception) {
            self::assertSame(DiagnosticCode::ACCESS_DENIED, $exception->diagnostic->code);
        }
    }

    private function fixture(bool $blocked, bool $granted): array
    {
        $app = $this->createApplication();
        $db = $this->createMock(Database::class);
        $db->method('selectOrm')->willReturn([]);
        $db->expects(self::once())->method('selectOneOrNull')
            ->with(self::stringContains('FROM users WHERE id'), [42])
            ->willReturn((object) [
                'id' => 42, 'first_name' => 'Fixture', 'last_name' => 'Audit',
                'email' => 'fixture@example.invalid', 'blocked' => $blocked,
            ]);
        $db->expects(self::once())->method('select')->willReturn([
            (object) ['group_id' => 10, 'space_id' => 7, 'role_id' => 17],
        ]);
        $db->expects(self::never())->method('execute');

        // Session de run et calcul ACL réels ; seule la base utilise des fixtures.
        $spaces = $this->createStub(SpaceHelper::class);
        $spaces->method('getSpaceIdsWithParents')->willReturn([7, 1]);
        new ReflectionProperty(Application::class, 'database')->setValue($app, $db);
        new ReflectionProperty(Application::class, 'session')->setValue($app, new RunSession($app, 42, 7));
        $acl = new AclHelper($app);
        new ReflectionProperty(AclHelper::class, 'allPermissionsByRoles')->setValue(
            $acl, $granted ? [17 => ['plg_core' => ['PAGE_READ']]] : [],
        );
        new ReflectionProperty(Application::class, 'sharedExtensionsClasses')->setValue($app, [
            AclHelper::class => $acl, SpaceHelper::class => $spaces,
        ]);

        $principal = (new AutomationRunExecutor($app))->principalFor(42);
        $registry = new AutomationActionRegistry($app);
        $registry->registerProvider('plg_audit', new class implements IAutomationProvider {
            public function coreOnRegisterAutomationActions(AutomationActionRegistry $registry): void
            {
                $registry->register(new AutomationActionDefinition(
                    'audit::marker', 'Marqueur sans effet', BlockedPrincipalMarker::class,
                    requiredPermissions: [Permissions::PAGE_READ],
                ));
            }

            public function coreOnRegisterAutomationTriggers(AutomationTriggerRegistry $registry): void
            {
            }
        });

        return [$app, $registry, $principal];
    }

    private function services(array $principal): RuntimeServices
    {
        $limits = new Limits();

        return new RuntimeServices(
            ExecutionContext::create([], $principal, ['id' => 7, 'timezone' => 'UTC'], []),
            new ExecutionBudget($limits), new ExecutionJournal(), $limits,
        );
    }

    private function span(): SourceSpan
    {
        $position = new SourcePosition(0, 1, 1);

        return new SourceSpan($position, $position);
    }
}

/** Un effet observable en mémoire, sans réseau, SQL ni donnée réelle. */
final class BlockedPrincipalMarker extends BaseAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        return 'handler exécuté';
    }
}
