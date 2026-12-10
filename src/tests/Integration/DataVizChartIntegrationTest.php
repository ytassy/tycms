<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\DataViz\WF\WFDataVizChart;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Cycle d’un graphique sur la base isolée.
 *
 * Le graphique agrège un dataset Tracking réel, avec dimension temporelle,
 * filtre et aperçu. Le jeu de données est supprimé après chaque scénario.
 */
final class DataVizChartIntegrationTest extends TestCase
{
    private TestEnvironment $environment;

    private TestDatabase $database;

    private Application $app;

    private WFDataVizChart $wf;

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

        /** @var WFDataVizChart $wf */
        $wf = $this->app->getOrAddSharedExtensionsClass(WFDataVizChart::class);
        $this->wf = $wf;
    }

    protected function tearDown(): void
    {
        $db = $this->database->connection();

        if ($this->chartId !== null) {
            $db->query('DELETE FROM dataviz_charts WHERE id = ' . $this->chartId);
        }

        if ($this->sessionId !== null) {
            $db->query('DELETE FROM tracking_sessions WHERE id = ' . $this->sessionId);
        }
    }

    #[Test]
    public function chartRoutesAreRegistered(): void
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
            'administrator_api_dataviz_charts_directory',
            'administrator_api_dataviz_chart_read',
            'administrator_api_dataviz_chart_create',
            'administrator_api_dataviz_chart_update',
            'administrator_api_dataviz_chart_delete',
            'administrator_api_dataviz_chart_preview',
        ] as $name) {
            self::assertArrayHasKey($name, $routes);
        }
    }

    #[Test]
    public function aChartGroupsOnSeveralOrderedDimensions(): void
    {
        $path = '/dataviz-multidim-' . bin2hex(random_bytes(4));
        $this->sessionId = $this->session();
        $this->pageview($this->sessionId, $path);

        $preview = $this->wf->previewChart((object) [
            'dataset_ref' => 'plg_tracking.pageviews',
            'config' => [
                'type' => 'pie',
                'dimensions' => ['is_bot', 'path'],
                'metrics' => [['column' => '*', 'aggregation' => 'count', 'label' => 'Vues']],
                'filters' => [['column' => 'path', 'operator' => 'eq', 'value' => $path]],
                'limit' => 50,
                'options' => ['stacked' => false, 'show_legend' => true],
                'parameters' => [],
            ],
        ]);

        self::assertSame(['dimension_0', 'dimension_1', 'm0'], array_column($preview['columns'], 'key'));
        self::assertSame(['dimension', 'dimension', 'metric'], array_column($preview['columns'], 'role'));
        self::assertCount(1, $preview['rows']);
        self::assertSame($path, $preview['rows'][0]['dimension_1']);
        self::assertSame(1, (int) $preview['rows'][0]['m0']);
    }

    #[Test]
    public function aRawTableDisplaysDatasetRowsWithoutDimension(): void
    {
        $path = '/dataviz-raw-' . bin2hex(random_bytes(4));
        $this->sessionId = $this->session();
        $this->pageview($this->sessionId, $path);

        $preview = $this->wf->previewChart((object) [
            'dataset_ref' => 'plg_tracking.pageviews',
            'config' => [
                'type' => 'table',
                'dimensions' => [],
                'metrics' => [],
                'columns' => [
                    ['name' => 'scroll_max_pct', 'format' => 'percent', 'bar' => true, 'decimals' => 0],
                ],
                'filters' => [['column' => 'path', 'operator' => 'eq', 'value' => $path]],
                'limit' => 20,
                'options' => ['stacked' => false, 'show_legend' => true],
                'parameters' => [],
            ],
        ]);

        $columns = array_column($preview['columns'], null, 'key');
        self::assertArrayHasKey('path', $columns);
        self::assertSame('percent', $columns['scroll_max_pct']['format']);
        self::assertTrue($columns['scroll_max_pct']['bar']);
        self::assertNotEmpty($preview['rows']);
        self::assertSame($path, $preview['rows'][0]['path']);
    }

    #[Test]
    public function theChartUpdateRouteResolvesThePathIdAndTheJsonPayload(): void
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

        $request = new Request(
            method: RequestMethod::POST,
            uri: '/administrator/api/dataviz/charts/12/update',
            body: ['data' => '{"title":"Graphique modifié"}'],
        );

        $route = $app->getRouter()->resolve($request);

        self::assertNotNull($route);
        self::assertSame([], $route->errors);
        self::assertSame('12', (string) ($route->params['id'] ?? ''));
        self::assertSame('Graphique modifié', $route->inputs['data']->title ?? null);
    }

    #[Test]
    public function aChartIsPreviewedCreatedUpdatedAndDeleted(): void
    {
        $path = '/dataviz-chart-' . bin2hex(random_bytes(4));
        $this->sessionId = $this->session();
        $this->pageview($this->sessionId, $path);

        $config = $this->chartConfig($path);

        $preview = $this->wf->previewChart((object) [
            'dataset_ref' => 'plg_tracking.pageviews',
            'config' => $config,
        ]);

        self::assertSame('dimension_0', $preview['columns'][0]['key']);
        self::assertSame('m0', $preview['columns'][1]['key']);
        self::assertCount(1, $preview['rows']);
        self::assertSame(1, (int) $preview['rows'][0]['m0']);

        $created = $this->wf->createChart((object) [
            'title' => 'Visites par jour',
            'description' => 'Test graphique',
            'dataset_ref' => 'plg_tracking.pageviews',
            'config' => $config,
        ]);

        $this->chartId = (int) $created['id'];
        self::assertSame('Visites par jour', $created['title']);
        self::assertSame('plg_tracking.pageviews', $created['dataset_ref']);

        $directory = $this->wf->getDirectory();
        self::assertContains($this->chartId, array_column($directory['charts'], 'id'));

        $read = $this->wf->getChart($this->chartId);
        self::assertSame('line', $read['config']['type']);

        $updated = $this->wf->updateChart($this->chartId, (object) [
            'title' => 'Visites par jour modifié',
            'description' => 'Test graphique',
            'dataset_ref' => 'plg_tracking.pageviews',
            'config' => $config,
        ]);
        self::assertSame('Visites par jour modifié', $updated['title']);

        $this->wf->deleteChart($this->chartId);
        $this->chartId = null;
    }

    /** @return array<string, mixed> */
    private function chartConfig(string $path): array
    {
        return [
            'type' => 'line',
            'dimensions' => ['visited_date'],
            'date_granularity' => 'day',
            'metrics' => [
                ['column' => '*', 'aggregation' => 'count', 'label' => 'Vues'],
            ],
            'filters' => [
                ['column' => 'is_bot', 'operator' => 'eq', 'value' => 0],
                ['column' => 'path', 'operator' => 'eq', 'value' => $path],
            ],
            'limit' => 50,
            'options' => ['stacked' => false, 'show_legend' => true],
            'parameters' => [],
        ];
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
