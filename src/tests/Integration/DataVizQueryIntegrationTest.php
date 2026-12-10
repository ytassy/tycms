<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\DataViz\Query\DatasetQueryEngine;
use YTassy\Tycms\CoreExts\DataViz\Query\ReadOnlyQueryRunner;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Moteur de datasets sur la base isolée.
 *
 * Les scénarios créent leurs propres sessions et datasets puis les suppriment.
 * Ils vérifient le filtre Space, la lecture seule et la limite de lignes.
 */
final class DataVizQueryIntegrationTest extends TestCase
{
    private TestEnvironment $environment;

    private TestDatabase $database;

    private Application $app;

    /** @var list<int> */
    private array $sessionIds = [];

    /** @var list<int> */
    private array $datasetId = [];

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
    }

    protected function tearDown(): void
    {
        $db = $this->database->connection();

        if ($this->datasetId !== []) {
            $db->query('DELETE FROM dataviz_datasets WHERE id IN (' . implode(',', $this->datasetId) . ')');
        }

        if ($this->sessionIds !== []) {
            // Les pages vues et événements suivent la suppression de la session.
            $db->query('DELETE FROM tracking_sessions WHERE id IN (' . implode(',', $this->sessionIds) . ')');
        }
    }

    #[Test]
    public function theRunnerExecutesASelectInReadOnlyModeAndBoundsRows(): void
    {
        /** @var ReadOnlyQueryRunner $runner */
        $runner = $this->app->getOrAddSharedExtensionsClass(ReadOnlyQueryRunner::class);

        $single = $runner->run('SELECT 1 AS x', 5);
        self::assertSame(1, (int) $single['rows'][0]['x']);
        self::assertFalse($single['truncated']);

        $with = $runner->run('WITH t AS (SELECT 1 AS x) SELECT x FROM t', 5);
        self::assertSame(1, (int) $with['rows'][0]['x']);

        $bounded = $runner->run('SELECT 1 AS x UNION ALL SELECT 2 AS x', 1);
        self::assertCount(1, $bounded['rows']);
        self::assertTrue($bounded['truncated']);

        $description = $runner->describe('SELECT 1 AS x');
        self::assertSame('x', $description[0]['name']);
        self::assertSame('number', $description[0]['type']);
    }

    #[Test]
    public function theRunnerRefusesAWriteBeforeAnyDatabaseAccess(): void
    {
        /** @var ReadOnlyQueryRunner $runner */
        $runner = $this->app->getOrAddSharedExtensionsClass(ReadOnlyQueryRunner::class);

        $this->expectException(InvalidArgumentException::class);
        $runner->run('UPDATE users SET email = email', 5);
    }

    #[Test]
    public function aCodeDatasetIsFilteredToTheRequestedSpace(): void
    {
        $spaceOnePath = '/dataviz-space-1-' . bin2hex(random_bytes(4));
        $spaceTwoPath = '/dataviz-space-2-' . bin2hex(random_bytes(4));

        $this->sessionIds[] = $this->session(TestFixtures::ROOT_SPACE_ID);
        $this->sessionIds[] = $this->session(TestFixtures::SITE_SPACE_ID);
        $this->pageview(TestFixtures::ROOT_SPACE_ID, $this->sessionIds[0], $spaceOnePath);
        $this->pageview(TestFixtures::SITE_SPACE_ID, $this->sessionIds[1], $spaceTwoPath);

        /** @var DatasetQueryEngine $engine */
        $engine = $this->app->getOrAddSharedExtensionsClass(DatasetQueryEngine::class);

        $result = $engine->run('plg_tracking.pageviews', TestFixtures::ROOT_SPACE_ID, 100);

        $paths = array_map(static fn (array $row): string => (string) $row['path'], $result['rows']);

        self::assertContains($spaceOnePath, $paths);
        self::assertNotContains($spaceTwoPath, $paths);

        foreach ($result['rows'] as $row) {
            self::assertSame(TestFixtures::ROOT_SPACE_ID, (int) $row['space_id']);
        }

        // Les filtres typés du dataset Tracking traversent le même moteur.
        $filtered = $engine->run('plg_tracking.pageviews', TestFixtures::ROOT_SPACE_ID, 100, [
            'date_begin' => date('Y-m-d', strtotime('-1 day')),
            'date_end' => date('Y-m-d', strtotime('+1 day')),
            'is_bot' => 0,
        ]);
        $filteredPaths = array_map(static fn (array $row): string => (string) $row['path'], $filtered['rows']);
        self::assertContains($spaceOnePath, $filteredPaths);

        $bots = $engine->run('plg_tracking.pageviews', TestFixtures::ROOT_SPACE_ID, 100, [
            'is_bot' => 1,
        ]);
        $botPaths = array_map(static fn (array $row): string => (string) $row['path'], $bots['rows']);
        self::assertNotContains($spaceOnePath, $botPaths);
    }

    #[Test]
    public function allTrackingDatasetsExecuteWithTheirFilters(): void
    {
        $path = '/dataviz-all-' . bin2hex(random_bytes(4));
        $this->sessionIds[] = $this->session(TestFixtures::ROOT_SPACE_ID);
        $this->pageview(TestFixtures::ROOT_SPACE_ID, $this->sessionIds[0], $path);
        $this->event(TestFixtures::ROOT_SPACE_ID, $this->sessionIds[0], $path);

        $this->database->connection()->query(
            "UPDATE tracking_sessions SET country_code = 'FR', country_name = 'France'
             WHERE id = " . $this->sessionIds[0],
        );

        /** @var DatasetQueryEngine $engine */
        $engine = $this->app->getOrAddSharedExtensionsClass(DatasetQueryEngine::class);
        $dates = [
            'date_begin' => date('Y-m-d', strtotime('-1 day')),
            'date_end' => date('Y-m-d', strtotime('+1 day')),
        ];

        $pageviews = $engine->run(
            'plg_tracking.pageviews',
            TestFixtures::ROOT_SPACE_ID,
            100,
            $dates + ['is_bot' => 0, 'country_code' => 'FR', 'path' => $path],
        );
        self::assertNotEmpty($pageviews['rows']);
        self::assertSame($path, $pageviews['rows'][0]['path']);

        $sessions = $engine->run(
            'plg_tracking.sessions',
            TestFixtures::ROOT_SPACE_ID,
            100,
            $dates + ['is_bot' => 0, 'traffic_source' => 'unknown', 'score' => 0],
        );
        self::assertNotEmpty($sessions['rows']);
        self::assertSame(TestFixtures::ROOT_SPACE_ID, (int) $sessions['rows'][0]['space_id']);

        $events = $engine->run(
            'plg_tracking.events',
            TestFixtures::ROOT_SPACE_ID,
            100,
            $dates + ['event_type' => 'click', 'is_bot' => 0],
        );
        self::assertNotEmpty($events['rows']);
        self::assertSame('click', $events['rows'][0]['event_type']);
        self::assertSame($path, $events['rows'][0]['path']);
    }

    #[Test]
    public function aSqlDatasetAppliesParametersAndOptionalBlocks(): void
    {
        $pathOne = '/dataviz-param-1-' . bin2hex(random_bytes(4));
        $pathTwo = '/dataviz-param-2-' . bin2hex(random_bytes(4));

        $this->sessionIds[] = $this->session(TestFixtures::ROOT_SPACE_ID);
        $this->pageview(TestFixtures::ROOT_SPACE_ID, $this->sessionIds[0], $pathOne);
        $this->pageview(TestFixtures::ROOT_SPACE_ID, $this->sessionIds[0], $pathTwo);

        $db = $this->database->connection();
        $db->query(
            "INSERT INTO dataviz_datasets (space_id, title, description, sql_text, mode, columns_json, parameters_json, max_rows)
             VALUES (1, 'Test paramètres', 'Test',
             'SELECT space_id, path FROM tracking_pageviews WHERE space_id = {{space_id}}[[ AND path = {{path}}]]',
             'detail',
             '[{\"name\":\"space_id\",\"type\":\"number\"},{\"name\":\"path\",\"type\":\"string\"}]',
             '[{\"name\":\"path\",\"label\":\"Chemin\",\"type\":\"string\",\"default\":null,\"choices\":[]}]',
             100)",
        );
        $this->datasetId[] = (int) $db->insert_id;

        /** @var DatasetQueryEngine $engine */
        $engine = $this->app->getOrAddSharedExtensionsClass(DatasetQueryEngine::class);
        $reference = 'sql:' . $this->datasetId[0];

        $withoutFilter = $engine->run($reference, TestFixtures::ROOT_SPACE_ID, 100);
        $paths = array_map(static fn (array $row): string => (string) $row['path'], $withoutFilter['rows']);
        self::assertContains($pathOne, $paths);
        self::assertContains($pathTwo, $paths);

        $withFilter = $engine->run($reference, TestFixtures::ROOT_SPACE_ID, 100, ['path' => $pathOne]);
        $filteredPaths = array_map(static fn (array $row): string => (string) $row['path'], $withFilter['rows']);
        self::assertSame([$pathOne], $filteredPaths);
    }

    #[Test]
    public function aSqlDatasetIsExecutedThroughItsStoredReference(): void
    {
        $db = $this->database->connection();
        $db->query(
            "INSERT INTO dataviz_datasets (space_id, title, description, sql_text, mode, columns_json, max_rows)
             VALUES (1, 'Test moteur', 'Test', 'SELECT 1 AS x', 'detail',
             '[{\"name\":\"x\",\"type\":\"number\"}]', 100)",
        );
        $this->datasetId[] = (int) $db->insert_id;

        /** @var DatasetQueryEngine $engine */
        $engine = $this->app->getOrAddSharedExtensionsClass(DatasetQueryEngine::class);

        $result = $engine->run('sql:' . $this->datasetId[0], TestFixtures::ROOT_SPACE_ID, 10);

        self::assertSame(1, (int) $result['rows'][0]['x']);
        self::assertSame('x', $result['columns'][0]['name']);
    }

    private function session(int $spaceId): int
    {
        $db = $this->database->connection();
        $statement = $db->prepare(
            'INSERT INTO tracking_sessions (space_id, visitor_id, session_key, started_at, last_seen_at)
             VALUES (?, ?, ?, NOW(), NOW())',
        );

        $visitorId = bin2hex(random_bytes(16));
        $sessionKey = bin2hex(random_bytes(32));
        $statement->bind_param('iss', $spaceId, $visitorId, $sessionKey);
        $statement->execute();

        return (int) $statement->insert_id;
    }

    private function pageview(int $spaceId, int $sessionId, string $path): void
    {
        $statement = $this->database->connection()->prepare(
            'INSERT INTO tracking_pageviews (space_id, session_id, visited_at, path)
             VALUES (?, ?, NOW(), ?)',
        );
        $statement->bind_param('iis', $spaceId, $sessionId, $path);
        $statement->execute();
    }

    private function event(int $spaceId, int $sessionId, string $path): void
    {
        $statement = $this->database->connection()->prepare(
            'INSERT INTO tracking_events
                (space_id, session_id, occurred_at, event_type, event_label, event_value, path)
             VALUES (?, ?, NOW(), ?, ?, ?, ?)',
        );

        $type = 'click';
        $label = 'Test Dataviz';
        $value = 1;
        $statement->bind_param('iissis', $spaceId, $sessionId, $type, $label, $value, $path);
        $statement->execute();
    }
}
