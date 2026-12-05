<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\DataViz\Dataset\SqlDatasetRepository;
use YTassy\Tycms\CoreExts\DataViz\Query\SqlAccessToken;
use YTassy\Tycms\CoreExts\DataViz\WF\WFDataVizDataset;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Cycle d’édition d’un dataset SQL sur la base isolée.
 *
 * Les scénarios utilisent le compte ROOT et le Space racine. Le jeton est
 * fourni par la configuration de test ; aucun secret réel n’est chargé.
 */
final class DataVizDatasetAdminIntegrationTest extends TestCase
{
    private const TOKEN = 'integration-dataviz-token';

    private TestEnvironment $environment;

    private TestDatabase $database;

    private Application $app;

    private WFDataVizDataset $wf;

    private ?int $datasetId = null;

    /** @var array<string, mixed> */
    private array $sessionData = [];

    protected function setUp(): void
    {
        $this->environment = TestEnvironment::load();
        $this->database = new TestDatabase($this->environment);
        TestFixtures::assertPrepared($this->database);

        $configuration = $this->environment->configuration();
        $configuration->dataviz_sql_token = self::TOKEN;
        $this->app = new Application($configuration);

        $session = $this->createStub(Session::class);
        $session->method('getUserId')->willReturn(1);
        $session->method('getSpaceId')->willReturn(TestFixtures::ROOT_SPACE_ID);
        $session->method('get')->willReturnCallback(
            fn (string $key, mixed $default = null): mixed => $this->sessionData[$key] ?? $default,
        );
        $session->method('set')->willReturnCallback(
            function (string $key, mixed $value): void {
                $this->sessionData[$key] = $value;
            },
        );

        $this->app->initialiseOrThrow(
            new Request(method: RequestMethod::GET, uri: '/'),
            initializeSession: false,
            session: $session,
            registerRoutes: false,
        );

        /** @var WFDataVizDataset $wf */
        $wf = $this->app->getOrAddSharedExtensionsClass(WFDataVizDataset::class);
        $this->wf = $wf;
    }

    protected function tearDown(): void
    {
        if ($this->datasetId !== null) {
            $this->database->connection()->query(
                'DELETE FROM dataviz_datasets WHERE id = ' . $this->datasetId,
            );
        }
    }

    #[Test]
    public function datavizRoutesAreRegistered(): void
    {
        $configuration = $this->environment->configuration();
        $configuration->dataviz_sql_token = self::TOKEN;
        $app = new Application($configuration);

        $session = $this->createStub(Session::class);
        $session->method('getUserId')->willReturn(1);
        $session->method('getSpaceId')->willReturn(TestFixtures::ROOT_SPACE_ID);
        $session->method('get')->willReturnCallback(
            fn (string $key, mixed $default = null): mixed => $this->sessionData[$key] ?? $default,
        );
        $session->method('set')->willReturnCallback(
            function (string $key, mixed $value): void {
                $this->sessionData[$key] = $value;
            },
        );

        $app->initialiseOrThrow(
            new Request(method: RequestMethod::GET, uri: '/'),
            initializeSession: false,
            session: $session,
            registerRoutes: true,
        );

        $routes = $app->getRouter()->getAllRoutes();

        foreach ([
            'administrator_api_dataviz_directory',
            'administrator_api_dataviz_create_dataset',
            'administrator_api_dataviz_update_dataset',
            'administrator_api_dataviz_delete_dataset',
            'administrator_api_dataviz_test_dataset',
        ] as $name) {
            self::assertArrayHasKey($name, $routes);
        }
    }

    #[Test]
    public function theUpdateRouteResolvesThePathIdAndTheJsonPayload(): void
    {
        $configuration = $this->environment->configuration();
        $configuration->dataviz_sql_token = self::TOKEN;
        $app = new Application($configuration);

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
            uri: '/administrator/api/dataviz/datasets/12/update',
            body: ['data' => '{"title":"Dataset modifié"}'],
        );

        $route = $app->getRouter()->resolve($request);

        self::assertNotNull($route);
        self::assertSame([], $route->errors);
        self::assertSame('12', (string) ($route->params['id'] ?? ''));
        self::assertSame('Dataset modifié', $route->inputs['data']->title ?? null);
    }

    #[Test]
    public function theDirectoryExposesNativeDatasetsAndTheSqlCapability(): void
    {
        $directory = $this->wf->getEditorDirectory();

        self::assertTrue($directory['can_sql']);
        self::assertTrue($directory['sql_token_configured']);

        $ids = array_column($directory['datasets'], 'id');
        self::assertContains('plg_tracking.pageviews', $ids);
    }

    #[Test]
    public function aSqlDatasetCanBeCreatedTestedUpdatedAndDeleted(): void
    {
        $data = $this->datasetData();
        $created = $this->wf->createSqlDataset($data, self::TOKEN);

        self::assertSame('sql:' . (int) substr((string) $created['id'], 4), $created['id']);
        $this->datasetId = (int) substr((string) $created['id'], 4);
        self::assertSame('Dataset admin test', $created['label']);
        self::assertCount(2, $created['columns']);
        self::assertSame('space_id', $created['columns'][0]['label']);
        self::assertSame('path', $created['columns'][1]['label']);

        $directory = $this->wf->getEditorDirectory();
        $ids = array_column($directory['datasets'], 'id');
        self::assertContains($created['id'], $ids);

        $sqlDataset = null;
        foreach ($directory['datasets'] as $item) {
            if ($item['id'] === $created['id']) {
                $sqlDataset = $item;
                break;
            }
        }

        self::assertNotNull($sqlDataset);
        self::assertSame('space_id', $sqlDataset['columns'][0]['label']);
        self::assertSame('path', $sqlDataset['columns'][1]['label']);

        $test = $this->wf->testSqlDataset((object) [
            'sql' => 'SELECT {{space_id}} AS space_id, {{path}} AS path',
            'parameters' => $data->parameters,
            'values' => ['path' => 'abc'],
        ], self::TOKEN);

        self::assertSame(TestFixtures::ROOT_SPACE_ID, (int) $test['rows'][0]['space_id']);
        self::assertSame('abc', $test['rows'][0]['path']);

        $data->title = 'Dataset admin test modifié';
        $updated = $this->wf->updateSqlDataset($this->datasetId, $data, self::TOKEN);
        self::assertSame('Dataset admin test modifié', $updated['label']);

        $deletedId = $this->datasetId;
        $this->wf->deleteSqlDataset($deletedId, self::TOKEN);
        $this->datasetId = null;

        /** @var SqlDatasetRepository $repository */
        $repository = $this->app->getOrAddSharedExtensionsClass(SqlDatasetRepository::class);
        self::assertNull($repository->find($deletedId, TestFixtures::ROOT_SPACE_ID));
    }

    #[Test]
    public function aValidTokenUnlocksTheSessionForOneHour(): void
    {
        /** @var SqlAccessToken $token */
        $token = $this->app->getOrAddSharedExtensionsClass(SqlAccessToken::class);

        self::assertFalse($token->isUnlocked());
        self::assertTrue($token->unlock(self::TOKEN));
        self::assertTrue($token->isUnlocked());

        $this->sessionData['plg_dataviz.sql_access']['unlocked_at'] = time() - 3601;
        self::assertFalse($token->isUnlocked());
    }

    #[Test]
    public function aSessionUnlockAllowsWritesWithoutRetransmittingTheToken(): void
    {
        $created = $this->wf->createSqlDataset($this->datasetData(), self::TOKEN);
        $this->datasetId = (int) substr((string) $created['id'], 4);

        $data = $this->datasetData();
        $data->title = 'Sans jeton';
        $updated = $this->wf->updateSqlDataset($this->datasetId, $data, null);

        self::assertSame('Sans jeton', $updated['label']);
    }

    #[Test]
    public function anInvalidTokenIsRefused(): void
    {
        $this->expectException(ExceptionResponse::class);
        $this->wf->createSqlDataset($this->datasetData(), 'mauvais-jeton');
    }

    private function datasetData(): object
    {
        return (object) [
            'title' => 'Dataset admin test',
            'description' => 'Test d’édition',
            'sql' => 'SELECT {{space_id}} AS space_id, {{path}} AS path',
            'mode' => 'detail',
            'max_rows' => 100,
            'parameters' => [
                (object) [
                    'name' => 'path',
                    'label' => 'Chemin',
                    'type' => 'string',
                    'default' => null,
                    'choices' => [],
                ],
            ],
        ];
    }
}
