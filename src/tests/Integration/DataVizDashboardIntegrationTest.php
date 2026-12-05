<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\DataViz\WF\WFDataVizChart;
use YTassy\Tycms\CoreExts\DataViz\WF\WFDataVizDashboard;
use YTassy\Tycms\Request\Request;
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
            'administrator_api_dataviz_dashboard_delete',
            'administrator_api_dataviz_dashboard_preview',
            'administrator_api_dataviz_dashboard_data',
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
                'dimension' => 'visited_date',
                'date_granularity' => 'day',
                'metrics' => [['column' => '*', 'aggregation' => 'count', 'label' => 'Vues']],
                'filters' => [['column' => 'path', 'operator' => 'eq', 'value' => $path]],
                'sort' => null,
                'limit' => 50,
                'options' => ['stacked' => false, 'show_legend' => true],
                'parameters' => [],
            ],
        ]);

        $this->chartId = (int) $chart['id'];

        $dashboardConfig = [
            'tabs' => [['id' => 'main', 'title' => 'Vue d’ensemble']],
            'parameters' => [['name' => 'date_begin', 'label' => 'Du', 'type' => 'date']],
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

        $directory = $this->dashboardWf->getDirectory();
        self::assertContains($this->dashboardId, array_column($directory['dashboards'], 'id'));
        self::assertSame(1, $directory['dashboards'][0]['tabs_count']);

        $this->dashboardWf->deleteDashboard($this->dashboardId);
        $this->dashboardId = null;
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
