<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Cron\CronTick;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Collecte réelle d'une page publique sur la base d'intégration.
 *
 * Le test vérifie le parcours complet : résolution de la route, hook du
 * plugin, création de session, insertion de la page et respect du refus.
 */
final class TrackingCollectionIntegrationTest extends TestCase
{
    private TestEnvironment $environment;
    private TestDatabase $database;

    protected function setUp(): void
    {
        $this->environment = TestEnvironment::load();
        $this->database = new TestDatabase($this->environment);
        TestFixtures::assertPrepared($this->database);

        $this->database->connection()->query('DELETE FROM tracking_sessions');
        $this->database->connection()->query('DELETE FROM sessions');

        // Repartir d'un état connu, même si un essai manuel a laissé une
        // configuration différente dans la base de test.
        $this->configure([
            'enabled' => true,
            'store_bots' => true,
            'retention_days' => 365,
            'bot_retention_days' => 90,
            'respect_dnt' => true,
            'respect_gpc' => true,
        ]);
    }

    protected function tearDown(): void
    {
        $this->database->connection()->query('DELETE FROM tracking_sessions');
        $this->database->connection()->query('DELETE FROM sessions');

        $this->configure([
            'enabled' => false,
            'store_bots' => true,
            'retention_days' => 365,
            'bot_retention_days' => 90,
            'respect_dnt' => true,
            'respect_gpc' => true,
        ]);
    }

    #[Test]
    public function aPublicPageCreatesOneSessionAndOnePageview(): void
    {
        $response = $this->request('/fr/', $this->htmlHeaders());

        self::assertSame(200, $response->code, (string) $response->body);

        $session = $this->database->connection()->query(
            'SELECT * FROM tracking_sessions WHERE space_id = ' . TestFixtures::SITE_SPACE_ID,
        )->fetch_object();

        self::assertNotFalse($session);
        self::assertSame(1, (int) $session->page_count);
        self::assertSame(0, (int) $session->is_bot);
        self::assertSame(32, strlen((string) $session->visitor_id));
        self::assertSame(64, strlen((string) $session->session_key));
        self::assertGreaterThanOrEqual(0, (int) $session->score);
        self::assertLessThanOrEqual(100, (int) $session->score);

        $pageview = $this->database->connection()->query(
            'SELECT * FROM tracking_pageviews WHERE space_id = ' . TestFixtures::SITE_SPACE_ID,
        )->fetch_object();

        self::assertNotFalse($pageview);
        self::assertSame((int) $session->id, (int) $pageview->session_id);
        self::assertSame('/fr/', (string) $pageview->path);
        self::assertSame(1, (int) $pageview->page_index);

        // Le tag est injecté par MainTemplate via IPageScriptProvider.
        self::assertStringContainsString(ASSETS_CORE_PATH . '/plg_tracking/client.js', (string) $response->body);
        self::assertStringContainsString('data-session="' . $session->session_key . '"', (string) $response->body);
        self::assertStringContainsString('data-page="' . $pageview->id . '"', (string) $response->body);
        self::assertStringContainsString('data-scroll="25,50,75,100"', (string) $response->body);
    }

    #[Test]
    public function theOptOutCookiePreventsAnyWrite(): void
    {
        $response = $this->request('/fr/', $this->htmlHeaders(), ['ty_tracking_optout' => '1']);

        self::assertSame(200, $response->code, (string) $response->body);
        self::assertSame(0, $this->trackingSessionCount());
    }



    #[Test]
    public function gpcIsRespectedByDefault(): void
    {
        $response = $this->request('/fr/', $this->htmlHeaders() + ['Sec-GPC' => '1']);

        self::assertSame(200, $response->code, (string) $response->body);
        self::assertStringNotContainsString(
            ASSETS_CORE_PATH . '/plg_tracking/client.js',
            (string) $response->body,
        );
    }

    #[Test]
    public function gpcCanBeIgnoredForThisSpace(): void
    {
        $this->configure(['enabled' => true, 'js_events_enabled' => true, 'respect_gpc' => false]);

        $response = $this->request('/fr/', $this->htmlHeaders() + ['Sec-GPC' => '1']);

        self::assertSame(200, $response->code, (string) $response->body);
        self::assertStringContainsString(
            ASSETS_CORE_PATH . '/plg_tracking/client.js',
            (string) $response->body,
        );
        self::assertStringContainsString('data-respect-gpc="0"', (string) $response->body);
    }

    #[Test]
    public function aBotIsNotStoredWhenBotStorageIsDisabled(): void
    {
        $this->configure(['enabled' => true, 'store_bots' => false]);

        $headers = $this->htmlHeaders();
        $headers['User-Agent'] = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

        $response = $this->request('/fr/', $headers);

        self::assertSame(200, $response->code, (string) $response->body);
        self::assertSame(0, $this->trackingSessionCount());
    }


    #[Test]
    public function aSecondPageUpdatesTheSameSessionAndPageCount(): void
    {
        $first = $this->request('/fr/', $this->htmlHeaders());
        self::assertSame(200, $first->code, (string) $first->body);

        $sessionKey = $this->database->connection()->query('SELECT `key` FROM sessions LIMIT 1')->fetch_object();
        self::assertNotFalse($sessionKey);

        $second = $this->request('/en/', $this->htmlHeaders(), ['session_key' => (string) $sessionKey->key]);
        self::assertSame(200, $second->code, (string) $second->body);

        $session = $this->database->connection()->query(
            'SELECT * FROM tracking_sessions WHERE space_id = ' . TestFixtures::SITE_SPACE_ID,
        )->fetch_object();

        self::assertNotFalse($session);
        self::assertSame(2, (int) $session->page_count);
        self::assertSame(2, (int) $this->database->connection()->query(
            'SELECT COUNT(*) AS total FROM tracking_pageviews WHERE space_id = ' . TestFixtures::SITE_SPACE_ID,
        )->fetch_object()->total);
    }


    #[Test]
    public function rootCanReadTheMaxMindStatusWithoutAnySecret(): void
    {
        $key = $this->rootSessionKey();

        $request = new Request(
            uri: '/administrator/api/tracking/maxmind/status',
            headers: ['Accept' => 'application/json'],
            cookies: ['session_key' => $key],
            host: TestFixtures::SITE_HOST,
        );

        $application = new Application($this->environment->configuration());
        $application->initialiseOrThrow($request);
        $response = $application->executeAndGetResponse();

        self::assertSame(200, $response->code, (string) $response->body);
        $data = json_decode((string) $response->body, true, flags: JSON_THROW_ON_ERROR);

        self::assertArrayHasKey('configured', $data);
        self::assertArrayHasKey('file_exists', $data);
        self::assertArrayHasKey('interval_days', $data);
        self::assertArrayNotHasKey('maxmind_license_key', $data);
        self::assertFalse($data['configured']);
    }


    #[Test]
    public function theHourlyRetentionPurgesAnOldSessionAndItsPages(): void
    {
        $this->configure(['enabled' => true, 'retention_days' => 1, 'bot_retention_days' => 0]);
        $db = $this->database->connection();

        $db->query(
            'INSERT INTO tracking_sessions '
            . '(space_id, visitor_id, session_key, started_at, last_seen_at, page_count, score, is_bot) '
            . 'VALUES (' . TestFixtures::SITE_SPACE_ID . ", REPEAT('a', 32), REPEAT('b', 64), "
            . 'DATE_SUB(current_timestamp(), INTERVAL 10 DAY), DATE_SUB(current_timestamp(), INTERVAL 10 DAY), 1, 0, 0)',
        );
        $sessionId = (int) $db->insert_id;

        $db->query(
            'INSERT INTO tracking_pageviews (space_id, session_id, page_index, visited_at, path) '
            . 'VALUES (' . TestFixtures::SITE_SPACE_ID . ', ' . $sessionId . ', 1, '
            . "DATE_SUB(current_timestamp(), INTERVAL 10 DAY), '/fr/')",
        );

        $application = new Application($this->environment->configuration());
        $application->initialiseOrThrow();

        /** @var \YTassy\Tycms\CoreExts\Tracking\Plugin $plugin */
        $plugin = $application->getExtensions()['plg_tracking'];
        $result = $plugin->onCronHour(CronTick::now());

        self::assertGreaterThanOrEqual(1, (int) ($result['retention']['deleted'] ?? 0));
        self::assertSame(0, (int) $db->query(
            'SELECT COUNT(*) AS total FROM tracking_sessions WHERE id = ' . $sessionId,
        )->fetch_object()->total);
        self::assertSame(0, (int) $db->query(
            'SELECT COUNT(*) AS total FROM tracking_pageviews WHERE session_id = ' . $sessionId,
        )->fetch_object()->total);
    }


    #[Test]
    public function theClientScriptIsPresentInCoreAssets(): void
    {
        $path = APP_ROOT . '/public' . ASSETS_CORE_PATH . '/plg_tracking/client.js';

        self::assertFileExists($path);
        $content = file_get_contents($path);
        self::assertIsString($content);
        self::assertStringContainsString('document.currentScript', $content);
    }

    #[Test]
    public function theBeaconUpdatesTimeScrollAndEvents(): void
    {
        $pageResponse = $this->request('/fr/', $this->htmlHeaders());
        self::assertSame(200, $pageResponse->code, (string) $pageResponse->body);

        $session = $this->database->connection()->query(
            'SELECT * FROM tracking_sessions WHERE space_id = ' . TestFixtures::SITE_SPACE_ID,
        )->fetch_object();
        $pageview = $this->database->connection()->query(
            'SELECT * FROM tracking_pageviews WHERE space_id = ' . TestFixtures::SITE_SPACE_ID,
        )->fetch_object();

        self::assertNotFalse($session);
        self::assertNotFalse($pageview);

        $payload = [
            'session' => (string) $session->session_key,
            'page' => (int) $pageview->id,
        ];

        $time = $this->beacon($payload + ['type' => 'time', 'value' => 35, 'scroll' => 60]);
        self::assertSame(204, $time->code);

        $page = $this->database->connection()->query(
            'SELECT time_on_page_sec, scroll_max_pct FROM tracking_pageviews WHERE id = ' . (int) $pageview->id,
        )->fetch_object();
        self::assertSame(35, (int) $page->time_on_page_sec);
        self::assertSame(60, (int) $page->scroll_max_pct);

        $sessionState = $this->database->connection()->query(
            'SELECT duration_sec, score FROM tracking_sessions WHERE id = ' . (int) $session->id,
        )->fetch_object();
        self::assertSame(35, (int) $sessionState->duration_sec);
        self::assertGreaterThan(25, (int) $sessionState->score);

        // Un second temps cumulé ajoute seulement le delta, pas la valeur entière.
        $this->beacon($payload + ['type' => 'time', 'value' => 40, 'scroll' => 80]);
        $page = $this->database->connection()->query(
            'SELECT time_on_page_sec, scroll_max_pct FROM tracking_pageviews WHERE id = ' . (int) $pageview->id,
        )->fetch_object();
        self::assertSame(40, (int) $page->time_on_page_sec);
        self::assertSame(80, (int) $page->scroll_max_pct);
        $sessionDuration = $this->database->connection()->query(
            'SELECT duration_sec FROM tracking_sessions WHERE id = ' . (int) $session->id,
        )->fetch_object();
        self::assertSame(40, (int) $sessionDuration->duration_sec);

        $click = $this->beacon($payload + ['type' => 'click', 'label' => 'Acheter']);
        self::assertSame(204, $click->code);

        $event = $this->database->connection()->query(
            'SELECT * FROM tracking_events WHERE session_id = ' . (int) $session->id . ' ORDER BY id DESC LIMIT 1',
        )->fetch_object();
        self::assertNotFalse($event);
        self::assertSame('click', (string) $event->event_type);
        self::assertSame('Acheter', (string) $event->event_label);
        self::assertSame((int) $pageview->id, (int) $event->pageview_id);
        self::assertSame('/fr/', (string) $event->path);

        // Une origine étrangère ou une clé inconnue ne modifie rien.
        $wrongOrigin = $this->beacon($payload + ['type' => 'time', 'value' => 99], ['Origin' => 'https://evil.test']);
        self::assertSame(204, $wrongOrigin->code);

        $wrongKey = $this->beacon(['session' => str_repeat('f', 64), 'page' => (int) $pageview->id, 'type' => 'click', 'label' => 'X']);
        self::assertSame(204, $wrongKey->code);

        $page = $this->database->connection()->query(
            'SELECT time_on_page_sec FROM tracking_pageviews WHERE id = ' . (int) $pageview->id,
        )->fetch_object();
        self::assertSame(40, (int) $page->time_on_page_sec);

        self::assertSame(1, (int) $this->database->connection()->query(
            'SELECT COUNT(*) AS total FROM tracking_events WHERE session_id = ' . (int) $session->id,
        )->fetch_object()->total);

        // Deux temps et un clic : trois beacons autorisés, les refus n'ont pas
        // incrémenté le compteur global.
        $beacons = $this->database->connection()->query(
            'SELECT beacon_count FROM tracking_sessions WHERE id = ' . (int) $session->id,
        )->fetch_object();
        self::assertSame(3, (int) $beacons->beacon_count);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     */
    private function beacon(array $body, array $headers = []): object
    {
        $request = new Request(
            method: RequestMethod::POST,
            uri: '/tracking/api/event',
            headers: array_merge([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'Origin' => 'http://' . TestFixtures::SITE_HOST,
            ], $headers),
            body: $body,
            host: TestFixtures::SITE_HOST,
        );

        $application = new Application($this->environment->configuration());
        $application->initialiseOrThrow($request);

        return $application->executeAndGetResponse();
    }

    /** @return array<string, string> */
    private function htmlHeaders(): array
    {
        return [
            'Accept' => 'text/html,application/xhtml+xml',
            'Accept-Language' => 'fr-FR,fr;q=0.9',
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
                . '(KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
        ];
    }

    /** @return object */
    private function request(string $uri, array $headers, array $cookies = []): object
    {
        $request = new Request(
            uri: $uri,
            headers: $headers,
            cookies: $cookies,
            host: TestFixtures::SITE_HOST,
        );

        $application = new Application($this->environment->configuration());
        $application->initialiseOrThrow($request);

        return $application->executeAndGetResponse();
    }

    /** @param array<string, mixed> $changes */
    private function configure(array $changes): void
    {
        $row = $this->database->connection()->query(
            "SELECT params FROM config WHERE extension = 'plg_tracking' AND space_id = " . TestFixtures::SITE_SPACE_ID,
        )->fetch_object();

        $params = is_object($row) ? json_decode((string) $row->params, true) : [];
        $params = is_array($params) ? $params : [];
        $params = array_replace($params, $changes);
        $json = json_encode($params, JSON_THROW_ON_ERROR);

        $statement = $this->database->connection()->prepare(
            "UPDATE config SET params = ? WHERE extension = 'plg_tracking' AND space_id = ?",
        );
        $spaceId = TestFixtures::SITE_SPACE_ID;
        $statement->bind_param('si', $json, $spaceId);
        $statement->execute();
    }

    private function rootSessionKey(): string
    {
        $key = bin2hex(random_bytes(24));
        $csrf = bin2hex(random_bytes(32));
        $data = serialize(['user_id' => 1, 'current_space_id' => 1, 'csrf_token' => $csrf]);

        $statement = $this->database->connection()->prepare(
            'INSERT INTO sessions (`key`, `user_id`, `data`) VALUES (?, 1, ?)',
        );
        $statement->bind_param('ss', $key, $data);
        $statement->execute();

        return $key;
    }

    private function trackingSessionCount(): int
    {
        $row = $this->database->connection()->query(
            'SELECT COUNT(*) AS total FROM tracking_sessions WHERE space_id = ' . TestFixtures::SITE_SPACE_ID,
        )->fetch_object();

        return is_object($row) ? (int) $row->total : 0;
    }
}
