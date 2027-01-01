<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationPrincipalType;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourcePosition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourceSpan;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\CreatePageMenuItemAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\DeleteMenuItemAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\ListMenuTypesAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\ListMenusAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\MoveMenuItemAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\SetMenuItemStatusAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\UpdateMenuItemAction;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\WF\WFMenu;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Automation\ReturnSchemaAssertions;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Entrées de menu : création, modification partielle, réordonnancement,
 * corbeille et suppression, avec le compte de service comme identité.
 */
final class MenuItemActionsIntegrationTest extends TestCase
{
    use ReturnSchemaAssertions;

    private Application $app;
    private Database $db;
    private int $userId;

    protected function setUp(): void
    {
        $environment = TestEnvironment::load();
        TestFixtures::assertPrepared(new TestDatabase($environment));
        $this->app = new Application($environment->configuration());

        $session = $this->createStub(Session::class);
        $session->method('getUserId')->willReturn(1);
        $session->method('getSpaceId')->willReturn(TestFixtures::ROOT_SPACE_ID);

        $this->app->initialiseOrThrow(
            new Request(method: RequestMethod::GET, uri: '/'),
            initializeSession: false,
            session: $session,
            registerRoutes: false,
        );

        $this->db = $this->app->getDatabase();
        $this->db->execute('START TRANSACTION');
        $this->userId = $this->createServiceAccount();
        $this->actAs($this->userId);
        $this->resetSharedHelpers();
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->execute('ROLLBACK');
        }
    }

    #[Test]
    public function updatesMovesTrashesAndDeletesAMenuItem(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $created = (new CreatePageMenuItemAction($this->app))->execute($this->context(), [
            'menuId' => 1,
            'title' => 'MCP menu ' . $suffix,
            'pageId' => 1,
            'parentId' => null,
            'alias' => 'mcp-menu-' . $suffix,
        ]);
        $this->assertActionOutputMatchesSchema('core::createPageMenuItem', $created);
        $menuItemId = (int) $created['id'];

        $menus = (new ListMenusAction($this->app))->execute($this->context(), []);
        $this->assertActionOutputMatchesSchema('core::listMenus', $menus);

        $menu = null;
        foreach ($menus['spaces'] as $space) {
            foreach ($space['menus'] as $candidate) {
                if ((int) $candidate['id'] === 1) {
                    $menu = $candidate;
                    break 2;
                }
            }
        }
        self::assertIsArray($menu);
        self::assertArrayHasKey('alias', $menu);
        self::assertArrayHasKey('description', $menu);

        $menuTypes = (new ListMenuTypesAction($this->app))->execute($this->context(), []);
        $this->assertActionOutputMatchesSchema('core::listMenuTypes', $menuTypes);
        self::assertContains('core::createPageMenuItem', array_column($menuTypes['types'], 'action'));

        $updated = (new UpdateMenuItemAction($this->app))->execute($this->context(), [
            'menuItemId' => $menuItemId,
            'fields' => [
                'title' => 'MCP menu modifié ' . $suffix,
                'alias' => 'mcp-menu-' . $suffix,
                'pageId' => 1,
                'displayInMenu' => false,
                'metaRobots' => 'noindex, follow',
            ],
        ]);
        $this->assertActionOutputMatchesSchema('core::updateMenuItem', $updated);

        self::assertSame('MCP menu modifié ' . $suffix, $updated['title']);
        self::assertFalse($updated['displayInMenu']);
        self::assertSame('noindex, follow', $updated['metaRobots']);

        $moved = (new MoveMenuItemAction($this->app))->execute($this->context(), [
            'menuItemId' => $menuItemId,
            'direction' => 'up',
        ]);
        $this->assertActionOutputMatchesSchema('core::moveMenuItem', $moved);
        self::assertTrue($moved['moved']);

        $status = (new SetMenuItemStatusAction($this->app))->execute($this->context(), [
            'menuItemId' => $menuItemId,
            'status' => -2,
        ]);
        $this->assertActionOutputMatchesSchema('core::setMenuItemStatus', $status);
        self::assertSame(
            -2,
            (int) $this->db->selectOneOrNull('SELECT status FROM menu_items WHERE id = %', [$menuItemId])?->status,
        );

        $deleted = (new DeleteMenuItemAction($this->app))->execute($this->context(), [
            'menuItemId' => $menuItemId,
        ]);
        $this->assertActionOutputMatchesSchema('core::deleteMenuItem', $deleted);
        self::assertNull(
            $this->db->selectOneOrNull('SELECT id FROM menu_items WHERE id = %', [$menuItemId]),
        );
    }

    private function createServiceAccount(): int
    {
        $suffix = bin2hex(random_bytes(6));

        $this->db->execute(
            "INSERT INTO users (space_id, type, first_name, last_name, email, password, params, register_date)
             VALUES (%, 'service', 'Menu', 'MCP', %, '', '{}', current_timestamp())",
            [TestFixtures::ROOT_SPACE_ID, 'menu-mcp-' . $suffix . '@integration.test'],
        );
        $userId = (int) $this->db->getLastInsertId();

        $this->db->execute(
            'INSERT INTO user_groups (space_id, parent_id, type, name) VALUES (%, 2, 1, %)',
            [TestFixtures::ROOT_SPACE_ID, 'service-' . $userId],
        );
        $groupId = (int) $this->db->getLastInsertId();
        $this->db->execute('INSERT INTO user_groups_map (user_id, group_id) VALUES (%, %)', [$userId, $groupId]);

        $this->db->execute(
            "INSERT INTO acl_roles (space_id, user_defined, name, description, type)
             VALUES (%, 1, %, '', 0)",
            [TestFixtures::ROOT_SPACE_ID, 'Rôle menu ' . $suffix],
        );
        $roleId = (int) $this->db->getLastInsertId();

        foreach (['PAGE_READ', 'MENU_READ', 'MENU_CRUD'] as $permission) {
            $this->db->execute(
                "INSERT INTO acl_permissions (role_id, extension, name) VALUES (%, 'plg_core', %)",
                [$roleId, $permission],
            );
        }

        $this->db->execute(
            'INSERT INTO acl_map (role_id, group_id, space_id) VALUES (%, %, %)',
            [$roleId, $groupId, TestFixtures::ROOT_SPACE_ID],
        );

        return $userId;
    }

    private function actAs(int $userId): void
    {
        $session = $this->createStub(Session::class);
        $session->method('getUserId')->willReturn($userId);
        $session->method('getSpaceId')->willReturn(TestFixtures::ROOT_SPACE_ID);
        (new \ReflectionProperty(Application::class, 'session'))->setValue($this->app, $session);
    }

    private function resetSharedHelpers(): void
    {
        $property = new \ReflectionProperty(Application::class, 'sharedExtensionsClasses');
        $helpers = $property->getValue($this->app);
        unset($helpers[AclHelper::class], $helpers[WFMenu::class]);
        $property->setValue($this->app, $helpers);
    }

    private function context(): ActionContext
    {
        $position = new SourcePosition(0, 1, 1);

        return new ActionContext(
            principalType: AutomationPrincipalType::SERVICE,
            principalId: $this->userId,
            spaceId: TestFixtures::ROOT_SPACE_ID,
            runId: 10,
            scenarioId: 0,
            versionId: 0,
            span: new SourceSpan($position, $position),
        );
    }
}
