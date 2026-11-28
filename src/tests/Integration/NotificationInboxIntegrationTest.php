<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\WF\WFNotification;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Boîte de réception : pagination, compteurs et propriété des lignes.
 *
 * Chaque scénario tourne dans une transaction annulée. La session du test
 * appartient au compte 1 : un identifiant d’une autre personne ne doit produire
 * aucun effet.
 */
final class NotificationInboxIntegrationTest extends TestCase
{
    private Application $app;

    private Database $db;

    private WFNotification $wf;

    private int $otherUserId;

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

        /** @var WFNotification $wf */
        $wf = $this->app->getOrAddSharedExtensionsClass(WFNotification::class);
        $this->wf = $wf;

        $this->db->execute(
            'INSERT INTO users (space_id, first_name, last_name, email, password, params)
             VALUES (%, %, %, %, %, %)',
            [
                TestFixtures::SITE_SPACE_ID,
                'Autre',
                'Compte',
                'inbox-' . bin2hex(random_bytes(6)) . '@integration.test',
                '',
                '[]',
            ],
        );
        $this->otherUserId = $this->db->getLastInsertId();
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->execute('ROLLBACK');
        }
    }

    #[Test]
    public function listIsPaginatedByKeysetAndCountsArePersonal(): void
    {
        $first = $this->insertNotification(1, '2026-01-01 10:00:00');
        $second = $this->insertNotification(1, '2026-01-01 10:00:01');
        $third = $this->insertNotification(1, '2026-01-01 10:00:02');
        $other = $this->insertNotification($this->otherUserId, '2026-01-01 10:00:03');

        $page = $this->wf->list(null, null, 2);

        self::assertSame([$third, $second], array_column($page['items'], 'id'));
        self::assertSame(3, $page['counts']['unseen']);
        self::assertSame(3, $page['counts']['unhandled']);
        self::assertNotNull($page['next']);

        $next = $this->wf->list($page['next']['before'], $page['next']['id'], 2);

        self::assertSame([$first], array_column($next['items'], 'id'));
        self::assertNull($next['next']);

        // La notification de l’autre compte n’apparaît jamais.
        $all = array_merge(array_column($page['items'], 'id'), array_column($next['items'], 'id'));
        self::assertNotContains($other, $all);
    }

    #[Test]
    public function markingSeenOnlyTouchesTheSessionAccount(): void
    {
        $mine = $this->insertNotification(1, '2026-01-01 10:00:00');
        $other = $this->insertNotification($this->otherUserId, '2026-01-01 10:00:01');

        $result = $this->wf->markSeen([$mine, $other]);

        self::assertSame(1, $result['updated']);
        self::assertSame(0, $result['counts']['unseen']);
        self::assertNotNull($this->notificationRow($mine)->seen_date);
        self::assertNull($this->notificationRow($other)->seen_date);
    }

    #[Test]
    public function markingHandledRefusesAnotherAccountsNotification(): void
    {
        $other = $this->insertNotification($this->otherUserId, '2026-01-01 10:00:00');

        $result = $this->wf->markHandled($other);

        self::assertFalse($result['handled']);
        self::assertNull($this->notificationRow($other)->handled_date);
    }

    #[Test]
    public function markingHandledAlsoMarksTheNotificationSeen(): void
    {
        $mine = $this->insertNotification(1, '2026-01-01 10:00:00');

        $result = $this->wf->markHandled($mine);

        self::assertTrue($result['handled']);
        self::assertSame(0, $result['counts']['unseen']);
        self::assertSame(0, $result['counts']['unhandled']);
        self::assertNotNull($this->notificationRow($mine)->seen_date);
    }

    #[Test]
    public function markAllHandledLeavesOtherAccountsUntouched(): void
    {
        $this->insertNotification(1, '2026-01-01 10:00:00');
        $this->insertNotification(1, '2026-01-01 10:00:01');
        $other = $this->insertNotification($this->otherUserId, '2026-01-01 10:00:02');

        $result = $this->wf->markAllHandled();

        self::assertSame(2, $result['handled']);
        self::assertSame(0, $result['counts']['unhandled']);
        self::assertNull($this->notificationRow($other)->handled_date);
    }

    #[Test]
    public function malformedCursorRestartsFromTheFirstPage(): void
    {
        $this->insertNotification(1, '2026-01-01 10:00:00');

        $page = $this->wf->list('pas-une-date', 0, 10);

        self::assertCount(1, $page['items']);
    }

    private function insertNotification(int $userId, string $createdAt): int
    {
        $this->db->execute(
            'INSERT INTO notifications
                (event_id, user_id, space_id, event_type, category, severity, title, body, url_path, created_at)
             VALUES (NULL, %, %, %, %, %, %, %, NULL, %)',
            [
                $userId,
                TestFixtures::SITE_SPACE_ID,
                'test.inbox.notification',
                'user',
                'info',
                'Titre de test',
                'Corps de test.',
                $createdAt,
            ],
        );

        return $this->db->getLastInsertId();
    }

    private function notificationRow(int $id): object
    {
        $row = $this->db->selectOneOrNull(
            'SELECT id, seen_date, handled_date FROM notifications WHERE id = % LIMIT 1',
            [$id],
        );

        self::assertNotNull($row);

        return $row;
    }
}
