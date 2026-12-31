<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageDataMode;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageEditContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageNormalizationContext;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageComponentRegistry;
use YTassy\Tycms\CoreExts\DataViz\WF\WFDataVizChart;
use YTassy\Tycms\CoreExts\DataViz\WF\WFDataVizDashboard;
use YTassy\Tycms\CoreExts\DataViz\WF\WFDataVizDataset;
use YTassy\Tycms\CoreExts\DataViz\Controller\DataVizPublicController;
use YTassy\Tycms\CoreExts\DataViz\PageComponents\DashboardPageComponent;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Cycle d’un dashboard sur la base isolée.
 *
 * Un chart Tracking réel est créé, puis assemblé dans un dashboard avec un
 * paramètre mappé. L’aperçu et les données doivent retrouver la ligne créée.
 */
final class DataVizDashboardIntegrationTest extends TestCase
{
    private TestEnvironment $environment;

    private TestDatabase $database;

    private Application $app;

    private WFDataVizDashboard $dashboardWf;

    private WFDataVizChart $chartWf;

    private ?int $dashboardId = null;

    private ?int $chartId = null;

    private ?int $sessionId = null;

    private ?int $unauthorizedUserId = null;

    protected function setUp(): void
    {
        $this->environment = TestEnvironment::load();
        $this->database = new TestDatabase($this->environment);
        TestFixtures::assertPrepared($this->database);

        $this->app = new Application($this->environment->configuration());

        $session = $this->createStub(Session::class);
        $session->method('getUserId')->willReturn(1);
        $session->method('getSpaceId')->willReturn(TestFixtures::ROOT_SPACE_ID);

        $this->app->initialiseOrThrow(
            new Request(method: RequestMethod::GET, uri: '/'),
            initializeSession: false,
            session: $session,
            registerRoutes: false,
        );

        /** @var WFDataVizDashboard $dashboardWf */
        $dashboardWf = $this->app->getOrAddSharedExtensionsClass(WFDataVizDashboard::class);
        $this->dashboardWf = $dashboardWf;

        /** @var WFDataVizChart $chartWf */
        $chartWf = $this->app->getOrAddSharedExtensionsClass(WFDataVizChart::class);
        $this->chartWf = $chartWf;
    }

    protected function tearDown(): void
    {
        $db = $this->database->connection();

        if ($this->dashboardId !== null) {
            $db->query('DELETE FROM dataviz_dashboards WHERE id = ' . $this->dashboardId);
        }

        if ($this->chartId !== null) {
            $db->query('DELETE FROM dataviz_charts WHERE id = ' . $this->chartId);
        }

        if ($this->sessionId !== null) {
            $db->query('DELETE FROM tracking_sessions WHERE id = ' . $this->sessionId);
        }

        if ($this->unauthorizedUserId !== null) {
            $db->query('DELETE FROM users WHERE id = ' . $this->unauthorizedUserId);
        }
    }

    #[Test]
    public function dashboardRoutesAreRegistered(): void
    {
        $app = new Application($this->environment->configuration());

        $session = $this->createStub(Session::class);
        $session->method('getUserId')->willReturn(1);
        $session->method('getSpaceId')->willReturn(TestFixtures::ROOT_SPACE_ID);

        $app->initialiseOrThrow(
            new Request(method: RequestMethod::GET, uri: '/'),
            initializeSession: false,
            session: $session,
            registerRoutes: true,
        );

        $routes = $app->getRouter()->getAllRoutes();

        foreach ([
            'administrator_api_dataviz_dashboards_directory',
            'administrator_api_dataviz_dashboard_read',
            'administrator_api_dataviz_dashboard_create',
            'administrator_api_dataviz_dashboard_update',
            'administrator_api_dataviz_dashboard_status',
            'administrator_api_dataviz_dashboard_delete',
            'administrator_api_dataviz_dashboard_preview',
            'administrator_api_dataviz_dashboard_data',
            'dataviz_public_dashboard_data',
        ] as $name) {
            self::assertArrayHasKey($name, $routes);
        }
    }

    #[Test]
    public function aDashboardMapsAParameterAndReturnsWidgetData(): void
    {
        $path = '/dataviz-dashboard-' . bin2hex(random_bytes(4));
        $this->sessionId = $this->session();
        $this->pageview($this->sessionId, $path);

        $chart = $this->chartWf->createChart((object) [
            'title' => 'Visites filtrées',
            'description' => 'Chart du dashboard',
            'dataset_ref' => 'plg_tracking.pageviews',
            'config' => [
                'type' => 'line',
                'dimensions' => ['visited_date'],
                'date_granularity' => 'day',
                'metrics' => [['column' => '*', 'aggregation' => 'count', 'label' => 'Vues']],
                'filters' => [['column' => 'path', 'operator' => 'eq', 'value' => $path]],
                'limit' => 50,
                'options' => ['stacked' => false, 'show_legend' => true],
                'parameters' => [],
            ],
        ]);

        $this->chartId = (int) $chart['id'];

        $dashboardConfig = [
            'tabs' => [['id' => 'main', 'title' => 'Vue d’ensemble']],
            'parameters' => [
                ['name' => 'date_begin', 'label' => 'Du', 'type' => 'date'],
                [
                    'name' => 'type',
                    'label' => 'Type',
                    'type' => 'select',
                    'choices' => [['value' => 'direct', 'label' => 'Direct']],
                ],
            ],
            'widgets' => [[
                'id' => 'w1',
                'chart_id' => $this->chartId,
                'tab_id' => 'main',
                'width' => 7,
                'bindings' => ['date_begin' => 'date_begin'],
            ]],
        ];

        $created = $this->dashboardWf->createDashboard((object) [
            'title' => 'Tableau de bord test',
            'description' => 'Test dashboard',
            'required_role_id' => null,
            'status' => 1,
            'config' => $dashboardConfig,
        ]);

        $this->dashboardId = (int) $created['id'];

        self::assertSame('Tableau de bord test', $created['title']);
        self::assertCount(1, $created['config']['tabs']);
        self::assertSame(7, $created['config']['widgets'][0]['width']);

        $values = ['date_begin' => date('Y-m-d', strtotime('-1 day'))];

        $preview = $this->dashboardWf->previewDashboard((object) [
            'config' => $dashboardConfig,
            'values' => $values,
        ]);

        self::assertNotEmpty($preview['widgets'][0]['rows']);
        self::assertSame(7, $preview['widgets'][0]['width']);
        self::assertSame('date_begin', array_key_first($preview['config']['widgets'][0]['bindings']));

        $data = $this->dashboardWf->getData($this->dashboardId, (object) ['values' => $values]);

        self::assertSame($this->dashboardId, $data['dashboard']['id']);
        self::assertNotEmpty($data['widgets'][0]['rows']);

        $public = $this->dashboardWf->findPublic($this->dashboardId);
        self::assertNotNull($public);
        self::assertTrue($this->dashboardWf->canViewPublicDashboard($public));

        $publicData = $this->dashboardWf->getPublicDataById($this->dashboardId, $values);
        self::assertSame('Tableau de bord test', $publicData['dashboard']['title']);
        self::assertNotEmpty($publicData['widgets'][0]['rows']);

        $plugin = $this->app->getExtensions()['plg_dataviz'] ?? null;
        self::assertNotNull($plugin);

        $publicController = null;
        foreach ($plugin->getControllers() as $controller) {
            if ($controller instanceof DataVizPublicController) {
                $publicController = $controller;
            }
        }

        self::assertNotNull($publicController);

        $response = $publicController->dashboardData((object) [
            'dashboard_id' => $this->dashboardId,
            'values' => (object) ['date_begin' => $values['date_begin'], 'type' => ''],
        ]);
        $payload = json_decode((string) $response->body, true);

        self::assertSame($values['date_begin'], $payload['values']['date_begin']);
        self::assertArrayNotHasKey('type', $payload['values']);
        self::assertNotEmpty($payload['widgets'][0]['rows']);

        $registry = $this->app->getOrAddSharedExtensionsClass(PageComponentRegistry::class);
        self::assertSame(DashboardPageComponent::class, $registry->get('dataviz.dashboard'));

        $component = $registry->create('dataviz.dashboard');
        $editContext = new PageEditContext(TestFixtures::ROOT_SPACE_ID);
        $editContext->add('plg_dataviz', $component->getEditContext($editContext));
        self::assertArrayHasKey('plg_dataviz_dashboards', $editContext->toArray());

        // Un composant fraîchement ajouté n’a pas encore de dashboard choisi.
        $component->validateData(
            (object) ['dashboard_id' => null],
            new PageNormalizationContext(TestFixtures::ROOT_SPACE_ID, PageDataMode::INPUT),
        );
        self::assertTrue(true);

        $directory = $this->dashboardWf->getDirectory();
        $listed = array_values(array_filter(
            $directory['dashboards'],
            fn (array $dashboard): bool => $dashboard['id'] === $this->dashboardId,
        ));
        self::assertCount(1, $listed);
        self::assertSame(1, $listed[0]['tabs_count']);
        self::assertSame(1, $listed[0]['status']);
        self::assertTrue($listed[0]['is_public']);

        // Une suppression définitive passe d’abord par la corbeille.
        $this->dashboardWf->changeDashboardStatus($this->dashboardId, '-2');
        $this->dashboardWf->deleteDashboard($this->dashboardId);
        $this->dashboardId = null;
    }

    /**
     * La publication est la première barrière publique : un dashboard non
     * publié, archivé ou en corbeille ne doit jamais servir de données.
     */
    #[Test]
    #[Group('SEC-066')]
    public function aDashboardMustBePublishedToServePublicData(): void
    {
        $created = $this->dashboardWf->createDashboard((object) [
            'title' => 'Brouillon public',
            'description' => '',
            'required_role_id' => null,
            'config' => ['tabs' => [], 'parameters' => [], 'widgets' => []],
        ]);
        $this->dashboardId = (int) $created['id'];

        // Par défaut, un nouveau dashboard reste non publié.
        self::assertSame(0, $created['status']);
        self::assertNull($this->dashboardWf->findPublic($this->dashboardId));

        try {
            $this->dashboardWf->getPublicDataById($this->dashboardId);
            self::fail('Un dashboard non publié a été servi publiquement.');
        } catch (ExceptionResponse) {
            self::assertTrue(true);
        }

        $plugin = $this->app->getExtensions()['plg_dataviz'] ?? null;
        self::assertNotNull($plugin);

        $publicController = null;
        foreach ($plugin->getControllers() as $controller) {
            if ($controller instanceof DataVizPublicController) {
                $publicController = $controller;
            }
        }

        self::assertNotNull($publicController);

        try {
            $publicController->dashboardData((object) [
                'dashboard_id' => $this->dashboardId,
                'values' => (object) [],
            ]);
            self::fail('Le rafraîchissement public a servi un dashboard non publié.');
        } catch (ExceptionResponse) {
            self::assertTrue(true);
        }

        // Publication, puis retrait : le contrôle suit chaque changement.
        $this->dashboardWf->changeDashboardStatus($this->dashboardId, '1');
        self::assertNotNull($this->dashboardWf->findPublic($this->dashboardId));

        $this->dashboardWf->changeDashboardStatus($this->dashboardId, '-1');
        self::assertNull($this->dashboardWf->findPublic($this->dashboardId));

        $this->dashboardWf->changeDashboardStatus($this->dashboardId, '-2');

        // La corbeille est obligatoire avant la suppression définitive.
        $this->dashboardWf->deleteDashboard($this->dashboardId);
        $this->dashboardId = null;
    }

    #[Test]
    public function anAccountWithoutDatavizPermissionCannotReadChartOrDashboardData(): void
    {
        $path = '/dataviz-security-' . bin2hex(random_bytes(4));
        $this->sessionId = $this->session();
        $this->pageview($this->sessionId, $path);

        $chart = $this->chartWf->createChart((object) [
            'title' => 'Chart sécurisé',
            'description' => '',
            'dataset_ref' => 'plg_tracking.pageviews',
            'config' => [
                'type' => 'line',
                'dimensions' => ['visited_date'],
                'date_granularity' => 'day',
                'metrics' => [['column' => '*', 'aggregation' => 'count', 'label' => 'Vues']],
                'filters' => [['column' => 'path', 'operator' => 'eq', 'value' => $path]],
                'limit' => 20,
                'options' => ['stacked' => false, 'show_legend' => true],
                'parameters' => [],
            ],
        ]);
        $this->chartId = (int) $chart['id'];

        $dashboard = $this->dashboardWf->createDashboard((object) [
            'title' => 'Dashboard sécurisé',
            'description' => '',
            'required_role_id' => 4,
            'status' => 1,
            'config' => [
                'tabs' => [['id' => 'main', 'title' => 'Vue']],
                'parameters' => [],
                'widgets' => [[
                    'id' => 'w1',
                    'chart_id' => $this->chartId,
                    'tab_id' => 'main',
                    'width' => 12,
                    'bindings' => [],
                ]],
            ],
        ]);
        $this->dashboardId = (int) $dashboard['id'];

        $this->unauthorizedUserId = $this->createUnauthorizedUser();

        $app = new Application($this->environment->configuration());
        $session = $this->createStub(Session::class);
        $session->method('getUserId')->willReturn($this->unauthorizedUserId);
        $session->method('getSpaceId')->willReturn(TestFixtures::ROOT_SPACE_ID);

        $app->initialiseOrThrow(
            new Request(method: RequestMethod::GET, uri: '/'),
            initializeSession: false,
            session: $session,
            registerRoutes: false,
        );

        /** @var WFDataVizChart $chartWf */
        $chartWf = $app->getOrAddSharedExtensionsClass(WFDataVizChart::class);

        try {
            $chartWf->previewChart((object) [
                'dataset_ref' => 'plg_tracking.pageviews',
                'config' => [],
            ]);
            self::fail('Le chart a été lu sans permission Dataviz.');
        } catch (ExceptionResponse) {
            self::assertTrue(true);
        }

        /** @var WFDataVizDataset $datasetWf */
        $datasetWf = $app->getOrAddSharedExtensionsClass(WFDataVizDataset::class);

        try {
            $datasetWf->getEditorDirectory();
            self::fail('Le catalogue des datasets a été lu sans permission Dataviz.');
        } catch (ExceptionResponse) {
            self::assertTrue(true);
        }

        try {
            $datasetWf->testSqlDataset((object) ['sql' => 'SELECT 1', 'parameters' => []], null);
            self::fail('Un dataset SQL a été exécuté sans permission SQL ni jeton.');
        } catch (ExceptionResponse) {
            self::assertTrue(true);
        }

        /** @var WFDataVizDashboard $dashboardWf */
        $dashboardWf = $app->getOrAddSharedExtensionsClass(WFDataVizDashboard::class);

        try {
            $dashboardWf->getData($this->dashboardId, (object) ['values' => []]);
            self::fail('Le dashboard a été lu sans permission Dataviz.');
        } catch (ExceptionResponse) {
            self::assertTrue(true);
        }

        $plugin = $app->getExtensions()['plg_dataviz'] ?? null;
        self::assertNotNull($plugin);

        $publicController = null;
        foreach ($plugin->getControllers() as $controller) {
            if ($controller instanceof DataVizPublicController) {
                $publicController = $controller;
            }
        }

        self::assertNotNull($publicController);

        try {
            $publicController->dashboardData((object) [
                'dashboard_id' => $this->dashboardId,
                'values' => (object) [],
            ]);
            self::fail('Le dashboard public a été lu sans le rôle requis.');
        } catch (ExceptionResponse) {
            self::assertTrue(true);
        }
    }

    private function createUnauthorizedUser(): int
    {
        $db = $this->database->connection();
        $email = 'no-access-' . bin2hex(random_bytes(4)) . '@integration.test';

        $statement = $db->prepare(
            'INSERT INTO users (space_id, first_name, last_name, email, password, timezone, blocked, send_email, type, params, created)
             VALUES (?, ?, ?, ?, ?, ?, 0, 0, "user", "{}", NOW())',
        );
        $spaceId = TestFixtures::ROOT_SPACE_ID;
        $firstName = 'Sans';
        $lastName = 'Accès';
        $password = '';
        $timezone = 'Europe/Paris';
        $statement->bind_param('isssss', $spaceId, $firstName, $lastName, $email, $password, $timezone);
        $statement->execute();

        return (int) $statement->insert_id;
    }

    private function session(): int
    {
        $db = $this->database->connection();
        $statement = $db->prepare(
            'INSERT INTO tracking_sessions (space_id, visitor_id, session_key, started_at, last_seen_at)
             VALUES (?, ?, ?, NOW(), NOW())',
        );

        $spaceId = TestFixtures::ROOT_SPACE_ID;
        $visitorId = bin2hex(random_bytes(16));
        $sessionKey = bin2hex(random_bytes(32));
        $statement->bind_param('iss', $spaceId, $visitorId, $sessionKey);
        $statement->execute();

        return (int) $statement->insert_id;
    }

    private function pageview(int $sessionId, string $path): void
    {
        $statement = $this->database->connection()->prepare(
            'INSERT INTO tracking_pageviews (space_id, session_id, visited_at, path)
             VALUES (?, ?, NOW(), ?)',
        );
        $spaceId = TestFixtures::ROOT_SPACE_ID;
        $statement->bind_param('iis', $spaceId, $sessionId, $path);
        $statement->execute();
    }
}
