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
use YTassy\Tycms\CoreExts\Core\Automation\Actions\GetGroupAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\GetRoleAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\GetUserAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\ListGroupsAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\ListMediaSpaceAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\ListPermissionsAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\ListRolesAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\ListUsersAction;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\WF\WFAdminUser;
use YTassy\Tycms\CoreExts\Core\WF\WFRole;
use YTassy\Tycms\CoreExts\Core\WF\WFUserGroup;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Automation\ReturnSchemaAssertions;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Actions de lecture des rôles, groupes, comptes et permissions.
 */
final class AccessActionsIntegrationTest extends TestCase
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
    public function listsAndReadsRolesGroupsUsersAndPermissions(): void
    {
        $roles = (new ListRolesAction($this->app))->execute($this->context(), []);
        $this->assertActionOutputMatchesSchema('core::listRoles', $roles);
        self::assertNotEmpty($roles['roles']);

        $role = (new GetRoleAction($this->app))->execute($this->context(), [
            'roleId' => (int) $roles['roles'][0]['id'],
        ]);
        $this->assertActionOutputMatchesSchema('core::getRole', $role);

        $permissions = (new ListPermissionsAction($this->app))->execute($this->context(), []);
        $this->assertActionOutputMatchesSchema('core::listPermissions', $permissions);

        $groups = (new ListGroupsAction($this->app))->execute($this->context(), []);
        $this->assertActionOutputMatchesSchema('core::listGroups', $groups);
        self::assertNotEmpty($groups['groups']);

        $group = (new GetGroupAction($this->app))->execute($this->context(), [
            'groupId' => (int) $groups['groups'][0]['id'],
        ]);
        $this->assertActionOutputMatchesSchema('core::getGroup', $group);

        $users = (new ListUsersAction($this->app))->execute($this->context(), [
            'page' => 1,
            'perPage' => 20,
            'search' => '',
            'type' => 'all',
        ]);
        $this->assertActionOutputMatchesSchema('core::listUsers', $users);
        self::assertNotEmpty($users['users']);

        $user = (new GetUserAction($this->app))->execute($this->context(), [
            'userId' => (int) $users['users'][0]['id'],
        ]);
        $this->assertActionOutputMatchesSchema('core::getUser', $user);

        $media = (new ListMediaSpaceAction($this->app))->execute($this->context(), []);
        $this->assertActionOutputMatchesSchema('core::listMediaSpace', $media);
    }

    private function createServiceAccount(): int
    {
        $suffix = bin2hex(random_bytes(6));

        $this->db->execute(
            "INSERT INTO users (space_id, type, first_name, last_name, email, password, params, register_date)
             VALUES (%, 'service', 'Accès', 'Test', %, '', '{}', current_timestamp())",
            [TestFixtures::ROOT_SPACE_ID, 'access-mcp-' . $suffix . '@integration.test'],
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
            [TestFixtures::ROOT_SPACE_ID, 'Rôle accès ' . $suffix],
        );
        $roleId = (int) $this->db->getLastInsertId();

        foreach (['USERS_READ', 'USER_ROLES_READ', 'USER_GROUPS_READ', 'ROLE_READ', 'MEDIA_READ'] as $permission) {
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
        unset($helpers[AclHelper::class], $helpers[WFRole::class], $helpers[WFUserGroup::class], $helpers[WFAdminUser::class]);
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
