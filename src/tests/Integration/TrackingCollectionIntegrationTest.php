<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\Cron\CronTick;
use YTassy\Tycms\Request\Request;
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
    private string $originalConfig = '';

    protected function setUp(): void
    {
        $this->environment = TestEnvironment::load();
        $this->database = new TestDatabase($this->environment);
        TestFixtures::assertPrepared($this->database);

        $this->database->connection()->query('DELETE FROM tracking_sessions');
        $this->database->connection()->query('DELETE FROM sessions');

        $row = $this->database->connection()->query(
            "SELECT params FROM config WHERE extension = 'plg_tracking' AND space_id = " . TestFixtures::SITE_SPACE_ID,
        )->fetch_object();
        $this->originalConfig = is_object($row) ? (string) $row->params : '{}';

        $this->configure(['enabled' => true]);
    }

    protected function tearDown(): void
    {
        $this->database->connection()->query('DELETE FROM tracking_sessions');
        $this->database->connection()->query('DELETE FROM sessions');

        $statement = $this->database->connection()->prepare(
            "UPDATE config SET params = ? WHERE extension = 'plg_tracking' AND space_id = ?",
        );
        $spaceId = TestFixtures::SITE_SPACE_ID;
        $statement->bind_param('si', $this->originalConfig, $spaceId);
        $statement->execute();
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
    }

    #[Test]
    public function theOptOutCookiePreventsAnyWrite(): void
    {
        $response = $this->request('/fr/', $this->htmlHeaders(), ['ty_tracking_optout' => '1']);

        self::assertSame(200, $response->code, (string) $response->body);
        self::assertSame(0, $this->trackingSessionCount());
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
