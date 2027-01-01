<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationActionException;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationPrincipalType;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourcePosition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\SourceSpan;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\CreatePageAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\DeletePageAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\GetPageAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\GetPageComponentDefinitionsAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\ListPageComponentDefinitionsAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\ListPageHistoryAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\ListPagesAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\ReadPageVersionAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\SetPageStatusAction;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\UpdatePageAction;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageComponentRegistry;
use YTassy\Tycms\CoreExts\Core\WF\WFPage;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Lib\ObjectValidator\ObjectValidator;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Automation\ReturnSchemaAssertions;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Actions de pages : liste, lecture, création, modification, statut et
 * suppression, avec le compte de service comme identité d’exécution.
 */
final class PageActionsIntegrationTest extends TestCase
{
    use ReturnSchemaAssertions;

    private Application $app;
    private Database $db;
    private int $userId;
    private int $pageId;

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

        $page = $this->db->selectOneOrNull(
            'SELECT id FROM pages WHERE space_id = % AND type = 2 ORDER BY id LIMIT 1',
            [TestFixtures::ROOT_SPACE_ID],
        );
        self::assertNotNull($page, 'Une page visuelle ROOT est nécessaire.');
        $this->pageId = (int) $page->id;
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
    public function listsReadsCreatesUpdatesChangesStatusAndDeletesPages(): void
    {
        $listed = (new ListPagesAction($this->app))->execute($this->context(), [
            'spaceId' => TestFixtures::ROOT_SPACE_ID,
        ]);
        $this->assertActionOutputMatchesSchema('core::listPages', $listed);

        $components = (new ListPageComponentDefinitionsAction($this->app))->execute($this->context(), []);
        $this->assertActionOutputMatchesSchema('core::listPageComponentDefinitions', $components);
        self::assertContains('core.row', array_column($components['definitions'], 'id'));

        $details = (new GetPageComponentDefinitionsAction($this->app))->execute($this->context(), [
            'types' => ['core.row', 'core.html', 'test.unknown'],
        ]);
        $this->assertActionOutputMatchesSchema('core::getPageComponentDefinitions', $details);
        self::assertCount(2, $details['definitions']);
        self::assertSame(['test.unknown'], $details['missing']);
        self::assertSame('core.row', $details['definitions'][0]['id']);
        self::assertArrayHasKey('propsSchema', $details['definitions'][0]);
        self::assertArrayHasKey('defaults', $details['definitions'][0]);
        self::assertArrayHasKey('zones', $details['definitions'][0]);
        self::assertArrayNotHasKey('editorFields', $details['definitions'][0]);
        self::assertArrayHasKey('visible', $details['commonPropsSchema']['properties'] ?? []);
        self::assertArrayHasKey('style', $details['commonPropsSchema']['properties'] ?? []);

        self::assertContains(
            $this->pageId,
            array_map(static fn (array $page): int => (int) $page['id'], $listed['pages']),
        );
        $pageId = $this->pageId;
        $listedPage = array_values(array_filter(
            $listed['pages'],
            static fn (array $page): bool => (int) $page['id'] === $pageId,
        ))[0];
        self::assertArrayHasKey('spaceId', $listedPage);
        self::assertArrayHasKey('userDefined', $listedPage);
        self::assertArrayHasKey('accessEditRoleId', $listedPage);
        self::assertArrayNotHasKey('space_id', $listedPage);

        $read = (new GetPageAction($this->app))->execute($this->context(), ['pageId' => $this->pageId]);
        $this->assertActionOutputMatchesSchema('core::getPage', $read);

        self::assertSame($this->pageId, $read['page']['id']);
        self::assertSame(2, $read['page']['type']);
        self::assertIsString($read['dataJson']);
        self::assertNotSame('', $read['revision']);

        $updated = (new UpdatePageAction($this->app))->execute($this->context(), [
            'pageId' => $this->pageId,
            'revision' => $read['revision'],
            'name' => 'Accueil modifié par MCP',
            'description' => $read['page']['description'],
            'type' => $read['page']['type'],
            'rawHtml' => $read['rawHtml'],
            'rawScss' => $read['rawScss'],
            'dataJson' => $read['dataJson'],
        ]);
        $this->assertActionOutputMatchesSchema('core::updatePage', $updated);

        self::assertNotSame($read['revision'], $updated['revision']);
        self::assertSame(
            'Accueil modifié par MCP',
            $this->db->selectOneOrNull('SELECT name FROM pages WHERE id = %', [$this->pageId])?->name,
        );

        $history = (new ListPageHistoryAction($this->app))->execute($this->context(), [
            'pageId' => $this->pageId,
        ]);
        $this->assertActionOutputMatchesSchema('core::listPageHistory', $history);
        self::assertNotEmpty($history['versions']);

        $version = (new ReadPageVersionAction($this->app))->execute($this->context(), [
            'pageId' => $this->pageId,
            'versionId' => (int) $history['versions'][0]['id'],
        ]);
        $this->assertActionOutputMatchesSchema('core::readPageVersion', $version);

        // Une map issue de json::decode perd les objets vides : le serveur doit
        // reconstruire la structure v3 avant la validation.
        $current = (new GetPageAction($this->app))->execute($this->context(), ['pageId' => $this->pageId]);
        $this->assertActionOutputMatchesSchema('core::getPage', $current);
        $documentMap = json_decode($current['dataJson'], true, 512, JSON_THROW_ON_ERROR);
        $updatedFromMap = (new UpdatePageAction($this->app))->execute($this->context(), [
            'pageId' => $this->pageId,
            'revision' => $current['revision'],
            'name' => 'Accueil modifié par map',
            'description' => $current['page']['description'],
            'type' => $current['page']['type'],
            'rawHtml' => $current['rawHtml'],
            'rawScss' => $current['rawScss'],
            'dataJson' => $documentMap,
        ]);
        $this->assertActionOutputMatchesSchema('core::updatePage', $updatedFromMap);

        self::assertNotSame($current['revision'], $updatedFromMap['revision']);
        self::assertSame(
            'Accueil modifié par map',
            $this->db->selectOneOrNull('SELECT name FROM pages WHERE id = %', [$this->pageId])?->name,
        );

        try {
            (new UpdatePageAction($this->app))->execute($this->context(), [
                'pageId' => $this->pageId,
                'revision' => $read['revision'],
                'name' => 'Écriture concurrente',
                'description' => $read['page']['description'],
                'type' => $read['page']['type'],
                'rawHtml' => $read['rawHtml'],
                'rawScss' => $read['rawScss'],
                'dataJson' => $read['dataJson'],
            ]);
            self::fail('La révision périmée devait être refusée.');
        } catch (AutomationActionException $exception) {
            self::assertStringContainsString('modifiée', $exception->getMessage());
        }

        $created = (new CreatePageAction($this->app))->execute($this->context(), [
            'spaceId' => TestFixtures::ROOT_SPACE_ID,
            'name' => 'Page créée par MCP',
            'description' => 'Test',
            'type' => 2,
            'rawHtml' => '',
            'rawScss' => '',
            'dataJson' => $read['dataJson'],
        ]);
        $this->assertActionOutputMatchesSchema('core::createPage', $created);
        $createdId = (int) $created['page']['id'];

        self::assertGreaterThan(0, $createdId);

        $status = (new SetPageStatusAction($this->app))->execute($this->context(), [
            'pageId' => $createdId,
            'status' => -2,
        ]);
        $this->assertActionOutputMatchesSchema('core::setPageStatus', $status);

        self::assertSame(
            -2,
            (int) $this->db->selectOneOrNull('SELECT status FROM pages WHERE id = %', [$createdId])?->status,
        );

        $deleted = (new DeletePageAction($this->app))->execute($this->context(), ['pageId' => $createdId]);
        $this->assertActionOutputMatchesSchema('core::deletePage', $deleted);

        self::assertNull($this->db->selectOneOrNull('SELECT id FROM pages WHERE id = %', [$createdId]));
    }

    #[Test]
    public function rejectsInvalidPageComponentDefinitionRequests(): void
    {
        $this->expectException(AutomationActionException::class);
        $this->expectExceptionMessage('liste non vide');

        (new GetPageComponentDefinitionsAction($this->app))->execute($this->context(), ['types' => []]);
    }

    #[Test]
    public function everyPageComponentMetadataIsConsistent(): void
    {
        /** @var PageComponentRegistry $registry */
        $registry = $this->app->getOrAddSharedExtensionsClass(PageComponentRegistry::class);
        $components = $registry->catalogue();

        self::assertNotEmpty($components);

        foreach ($components as $component) {
            $id = (string) $component['id'];
            $schema = $component['propsSchema'] ?? null;
            self::assertIsArray($schema, 'Schéma manquant pour ' . $id);
            self::assertSame('object', $schema['type'] ?? null, 'Schéma non objet pour ' . $id);

            $properties = $schema['properties'] ?? [];
            self::assertIsArray($properties, 'Propriétés invalides pour ' . $id);

            $validation = $this->app
                ->getOrAddSharedExtensionsClass(ObjectValidator::class)
                ->validate($component['defaults'] ?? new \stdClass(), $schema);
            self::assertTrue(
                $validation->isValid(),
                'Valeurs par défaut incompatibles avec le schéma de ' . $id . ' : '
                    . $validation->getErrorsAsString(),
            );

            $defaults = is_object($component['defaults'])
                ? get_object_vars($component['defaults'])
                : (array) ($component['defaults'] ?? []);

            foreach (array_keys($defaults) as $field) {
                self::assertArrayHasKey(
                    $field,
                    $properties,
                    'Valeur par défaut non déclarée dans le schéma de ' . $id . ' : ' . $field,
                );
            }

            foreach ($component['editorFields'] ?? [] as $field) {
                self::assertArrayHasKey(
                    (string) ($field['name'] ?? ''),
                    $properties,
                    'Champ d’édition non déclaré dans le schéma de ' . $id,
                );
            }

            $zones = is_object($component['zones'])
                ? get_object_vars($component['zones'])
                : (array) ($component['zones'] ?? []);

            foreach ($zones as $zoneName => $zone) {
                self::assertIsString($zoneName);
                self::assertIsArray($zone);

                if (array_key_exists('defaults', $zone)) {
                    self::assertIsArray($zone['defaults']);
                }

                foreach (['min', 'max', 'initial'] as $key) {
                    if (array_key_exists($key, $zone)) {
                        self::assertIsInt($zone[$key]);
                    }
                }
            }
        }
    }

    private function createServiceAccount(): int
    {
        $suffix = bin2hex(random_bytes(6));

        $this->db->execute(
            "INSERT INTO users (space_id, type, first_name, last_name, email, password, params, register_date)
             VALUES (%, 'service', 'Pages', 'MCP', %, '', '{}', current_timestamp())",
            [TestFixtures::ROOT_SPACE_ID, 'pages-mcp-' . $suffix . '@integration.test'],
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
            [TestFixtures::ROOT_SPACE_ID, 'Rôle pages ' . $suffix],
        );
        $roleId = (int) $this->db->getLastInsertId();

        foreach (['PAGE_READ', 'PAGE_CRUD'] as $permission) {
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

    /**
     * L'ACL est chargée au premier accès et mise en cache dans l'Application.
     * Les permissions du test viennent d'être insérées : il faut repartir des
     * helpers partagés pour qu'elles soient relues.
     */
    private function resetSharedHelpers(): void
    {
        $property = new \ReflectionProperty(Application::class, 'sharedExtensionsClasses');
        $helpers = $property->getValue($this->app);
        unset($helpers[AclHelper::class], $helpers[WFPage::class]);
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
