<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\WF\WFAdminJournal;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Page « Journal » : contexte, filtres, détail et refus par Space.
 *
 * La session de test est celle de Root, qui reçoit `SYS_EVENT_READ` par la
 * migration sur son rôle. Chaque scénario reste dans une transaction annulée.
 */
final class JournalAdminIntegrationTest extends TestCase
{
    private Application $app;

    private Database $db;

    private WFAdminJournal $wf;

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

        /** @var WFAdminJournal $wf */
        $wf = $this->app->getOrAddSharedExtensionsClass(WFAdminJournal::class);
        $this->wf = $wf;
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->execute('ROLLBACK');
        }
    }

    #[Test]
    public function journalRoutesAreRegistered(): void
    {
        $environment = TestEnvironment::load();
        $app = new Application($environment->configuration());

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
            'administrator_api_journal_context',
            'administrator_api_journal_events',
            'administrator_api_journal_event',
            'administrator_api_journal_deliveries',
        ] as $name) {
            self::assertArrayHasKey($name, $routes);
        }
    }

    #[Test]
    public function contextListsReadableSpacesAndTheDefinitionCatalogue(): void
    {
        $context = $this->wf->context();

        self::assertNotEmpty($context['spaces']);
        self::assertNotEmpty($context['definitions']);

        $ids = array_column($context['definitions'], 'id');
        self::assertContains('core.user.role.assigned', $ids);
        self::assertContains('core.user.role.removed', $ids);
    }

    #[Test]
    public function eventsAreFilteredAndDetailCarriesThePayload(): void
    {
        $spaceId = $this->readableSpaceId();
        $filters = [
            'spaceId' => $spaceId,
            'type' => 'core.user.role.assigned',
            'category' => 'user',
            'from' => date('Y-m-d'),
            'to' => date('Y-m-d'),
            'page' => 1,
            'perPage' => 20,
        ];

        // Le journal est partagé par la base de développement : compter les
        // événements déjà présents plutôt que supposer une table vide.
        $before = $this->wf->events($filters)['total'];
        $eventId = $this->insertEvent($spaceId, 'core.user.role.assigned', 'user');

        $page = $this->wf->events($filters);

        self::assertSame($before + 1, $page['total']);
        self::assertSame($eventId, (int) $page['items'][0]->id);

        $detail = $this->wf->eventDetail($eventId);
        self::assertSame('core.user.role.assigned', $detail['event_type']);
        self::assertSame('Camille', $detail['data']['user']['name']);
    }

    #[Test]
    public function eventListPrefersTheBodyOfANonActorRecipient(): void
    {
        $spaceId = $this->readableSpaceId();
        $eventId = $this->insertEvent($spaceId, 'core.user.role.assigned', 'user');

        // L'acteur est le compte 1 : son corps dit « Vous avez… ». Le journal
        // préfère le corps d'un autre destinataire, plus explicite.
        $this->insertNotificationForEvent($eventId, $spaceId, 1, 'Vous avez attribué le rôle.');
        $otherUserId = $this->insertUser($spaceId);
        $this->insertNotificationForEvent($eventId, $spaceId, $otherUserId, 'Admin a attribué le rôle.');

        $page = $this->wf->events([
            'spaceId' => $spaceId,
            'type' => 'core.user.role.assigned',
            'page' => 1,
        ]);

        $event = null;
        foreach ($page['items'] as $item) {
            if ((int) $item->id === $eventId) {
                $event = $item;
            }
        }

        self::assertNotNull($event);
        self::assertSame('Admin a attribué le rôle.', $event->body);

        // S'il n'y a que l'acteur, le corps self reste disponible.
        $fallbackEventId = $this->insertEvent($spaceId, 'core.user.role.assigned', 'user');
        $this->insertNotificationForEvent($fallbackEventId, $spaceId, 1, 'Vous avez attribué le rôle.');

        $fallbackPage = $this->wf->events([
            'spaceId' => $spaceId,
            'type' => 'core.user.role.assigned',
            'page' => 1,
        ]);

        foreach ($fallbackPage['items'] as $item) {
            if ((int) $item->id === $fallbackEventId) {
                self::assertSame('Vous avez attribué le rôle.', $item->body);
            }
        }
    }

    #[Test]
    public function deliveriesAreFilteredAndExposeTheirErrorCode(): void
    {
        $spaceId = $this->readableSpaceId();
        $notificationId = $this->insertNotification($spaceId, '<p>Rôle attribué</p>');

        $this->db->execute(
            "INSERT INTO notification_deliveries
                (notification_id, space_id, channel, channel_id, status, attempts, data)
             VALUES (%, %, 'email', 2, 'failed', 1, %)",
            [$notificationId, $spaceId, ['code' => 'http_error', 'http_status' => 500]],
        );

        $page = $this->wf->deliveries([
            'spaceId' => $spaceId,
            'channel' => 'email',
            'status' => 'failed',
            'page' => 1,
        ]);

        self::assertSame(1, $page['total']);
        self::assertSame('failed', $page['items'][0]['status']);
        self::assertSame('<p>Rôle attribué</p>', $page['items'][0]['body']);
        self::assertSame('http_error', $page['items'][0]['data']['code']);
        self::assertSame(500, $page['items'][0]['data']['http_status']);
    }

    #[Test]
    public function aSpaceWithoutThePermissionIsRefused(): void
    {
        $spaceId = $this->insertForbiddenSpace();
        $eventId = $this->insertEvent($spaceId, 'core.user.role.assigned', 'user');

        try {
            $this->wf->events(['spaceId' => $spaceId]);
            self::fail('Un Space sans SYS_EVENT_READ doit être refusé.');
        } catch (ExceptionResponse) {
            self::assertTrue(true);
        }

        $this->expectException(ExceptionResponse::class);
        $this->wf->eventDetail($eventId);
    }

    private function readableSpaceId(): int
    {
        $spaces = $this->wf->context()['spaces'];
        self::assertNotEmpty($spaces);

        return (int) $spaces[0]['id'];
    }

    private function insertEvent(int $spaceId, string $type, string $category): int
    {
        $this->db->execute(
            'INSERT INTO event_log
                (space_id, event_type, category, severity, actor_id, actor_type, subject_type, subject_id, data)
             VALUES (%, %, %, % , 1, % , % , 1, %)',
            [
                $spaceId,
                $type,
                $category,
                'info',
                'user',
                'user',
                ['user' => ['id' => 1, 'name' => 'Camille']],
            ],
        );

        return (int) $this->db->getLastInsertId();
    }

    private function insertNotificationForEvent(int $eventId, int $spaceId, int $userId, string $body): int
    {
        $this->db->execute(
            "INSERT INTO notifications
                (event_id, user_id, space_id, event_type, category, severity, title, body, ui)
             VALUES (%, %, %, 'core.user.role.assigned', 'user', 'info', 'Rôle attribué', %, 1)",
            [$eventId, $userId, $spaceId, $body],
        );

        return (int) $this->db->getLastInsertId();
    }

    private function insertUser(int $spaceId): int
    {
        $this->db->execute(
            'INSERT INTO users (space_id, first_name, last_name, email, password, params)
             VALUES (%, % , % , % , % , % )',
            [
                $spaceId,
                'Journal',
                'Destinataire',
                'journal-' . bin2hex(random_bytes(6)) . '@integration.test',
                '',
                '[]',
            ],
        );

        return (int) $this->db->getLastInsertId();
    }

    private function insertNotification(int $spaceId, string $body = ''): int
    {
        $this->db->execute(
            "INSERT INTO notifications
                (event_id, user_id, space_id, event_type, category, severity, title, body, ui)
             VALUES (NULL, 1, %, 'core.user.role.assigned', 'user', 'info', 'Rôle attribué', %, 1)",
            [$spaceId, $body],
        );

        return (int) $this->db->getLastInsertId();
    }

    private function insertForbiddenSpace(): int
    {
        $this->db->execute(
            "INSERT INTO spaces (parent_id, template, medias_dir, hosts, title, params)
             VALUES (NULL, 'tpl_main', 'interdit', '[]', 'Journal interdit', '{}')",
        );

        return (int) $this->db->getLastInsertId();
    }
}
