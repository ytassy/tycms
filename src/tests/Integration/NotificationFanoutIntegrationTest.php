<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\Event;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventAudience;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventDefinition;
use YTassy\Tycms\CoreExts\Core\Event\EventDefinitionRegistry;
use YTassy\Tycms\CoreExts\Core\Event\EventEmitter;
use YTassy\Tycms\CoreExts\Core\Helper\Event\EventLogHelper;
use YTassy\Tycms\CoreExts\Core\JobQueue\JobQueue;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Job\JobContext;
use YTassy\Tycms\CoreExts\Core\JobQueue\JobPayload;
use YTassy\Tycms\CoreExts\Core\Notification\NotificationFanoutJobHandler;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Chaîne réelle journal → job de fan-out → notifications.
 *
 * Le handler ouvre sa propre transaction, comme en production : les scénarios
 * ne sont donc pas enveloppés dans une transaction de test. Les lignes créées
 * sont supprimées à la fin par identifiant.
 */
final class NotificationFanoutIntegrationTest extends TestCase
{
    private Application $app;

    private Database $db;

    /** @var list<int> */
    private array $eventIds = [];

    /** @var list<int> */
    private array $userIds = [];

    /** @var list<int> */
    private array $jobIds = [];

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
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) {
            return;
        }

        if ($this->eventIds !== []) {
            $ids = implode(',', $this->eventIds);
            $this->db->execute('DELETE FROM notifications WHERE event_id IN (' . $ids . ')');
            $this->db->execute('DELETE FROM event_log WHERE id IN (' . $ids . ')');
        }

        if ($this->jobIds !== []) {
            $this->db->execute('DELETE FROM jobs WHERE id IN (' . implode(',', $this->jobIds) . ')');
        }

        if ($this->userIds !== []) {
            $this->db->execute('DELETE FROM users WHERE id IN (' . implode(',', $this->userIds) . ')');
        }
    }

    #[Test]
    public function fanoutCreatesOneNotificationPerActiveRecipient(): void
    {
        $first = $this->createUser();
        $second = $this->createUser();
        $eventId = $this->emit([1, $first, $second], $first);

        $this->runFanout($eventId);

        $rows = $this->notificationsFor($eventId);
        self::assertCount(3, $rows);

        $byUser = [];
        foreach ($rows as $row) {
            $byUser[(int) $row->user_id] = $row;
        }

        self::assertSame('Rôle attribué', $byUser[1]->title);
        self::assertSame('Vous avez attribué le rôle Rédacteur à Camille.', $byUser[1]->body);
        self::assertSame('Admin a attribué le rôle Rédacteur à Camille.', $byUser[$first]->body);
        self::assertSame('Admin a attribué le rôle Rédacteur à Camille.', $byUser[$second]->body);

        // Le Space du journal est dénormalisé pour la purge et les filtres.
        self::assertSame(TestFixtures::SITE_SPACE_ID, (int) $byUser[$first]->space_id);
        self::assertSame('core.user.role.assigned', $byUser[$first]->event_type);
        self::assertSame('user', $byUser[$first]->category);
        self::assertSame('info', $byUser[$first]->severity);
        self::assertNull($byUser[$first]->seen_date);
        self::assertNull($byUser[$first]->handled_date);
    }

    #[Test]
    public function replayingTheFanoutCreatesNoDuplicate(): void
    {
        $user = $this->createUser();
        $eventId = $this->emit([1, $user], $user);

        $this->runFanout($eventId);
        $this->runFanout($eventId);

        self::assertCount(2, $this->notificationsFor($eventId));
    }

    #[Test]
    public function blockedAndServiceAccountsAreExcluded(): void
    {
        $active = $this->createUser();
        $blocked = $this->createUser(blocked: true);
        $service = $this->createUser(service: true);

        $eventId = $this->emit([1, $active, $blocked, $service], $active);
        $this->runFanout($eventId);

        $recipients = array_map(
            static fn (object $row): int => (int) $row->user_id,
            $this->notificationsFor($eventId),
        );

        self::assertContains(1, $recipients);
        self::assertContains($active, $recipients);
        self::assertNotContains($blocked, $recipients);
        self::assertNotContains($service, $recipients);
    }

    #[Test]
    public function actorIsExcludedWhenTheDefinitionForbidsIt(): void
    {
        // La définition de test est déclarée après le démarrage : elle n’a pas
        // d’écouteur de journal. Le test écrit donc la ligne et enfile le job
        // lui-même, puis exerce le même handler.
        $definition = $this->registerDefinition(notifyActor: false);
        $recipient = $this->createUser();
        $eventId = $this->emitCustom($definition, [1, $recipient], $recipient);

        $this->runFanout($eventId);

        $recipients = array_map(
            static fn (object $row): int => (int) $row->user_id,
            $this->notificationsFor($eventId),
        );

        self::assertNotContains(1, $recipients);
        self::assertContains($recipient, $recipients);
    }

    #[Test]
    public function purgedEventFailsWithoutWritingAnything(): void
    {
        $eventId = $this->emit([1], 1);
        $payload = $this->pendingPayload($eventId);

        $this->db->execute('DELETE FROM event_log WHERE id = %', [$eventId]);

        $result = $this->handler()->handle($this->context(), $payload);

        self::assertFalse($result->success);
        self::assertCount(0, $this->notificationsFor($eventId));
    }

    #[Test]
    public function nonNotifiableDefinitionFailsWithoutWritingAnything(): void
    {
        $eventId = $this->insertRawEvent('core.page.updated');
        $payload = [
            'event_id' => $eventId,
            'space_id' => TestFixtures::SITE_SPACE_ID,
            'event_type' => 'core.page.updated',
            'url_path' => null,
            'recipient_user_ids' => [1],
        ];

        $result = $this->handler()->handle($this->context(), $payload);

        self::assertFalse($result->success);
        self::assertCount(0, $this->notificationsFor($eventId));
    }

    /**
     * @param list<int> $recipients
     */
    private function emit(array $recipients, int $subjectId, string $type = 'core.user.role.assigned'): int
    {
        /** @var EventEmitter $emitter */
        $emitter = $this->app->getOrAddSharedExtensionsClass(EventEmitter::class);

        $event = $emitter->emit(
            type: $type,
            spaceId: TestFixtures::SITE_SPACE_ID,
            data: [
                'user' => ['id' => $subjectId, 'name' => 'Camille'],
                'role' => ['id' => 4, 'name' => 'Rédacteur'],
                'actor' => ['id' => 1, 'name' => 'Admin'],
            ],
            audience: EventAudience::users($recipients),
            actorId: 1,
            subjectType: 'user',
            subjectId: $subjectId,
        );

        self::assertNotNull($event->logId);
        $this->eventIds[] = (int) $event->logId;

        return (int) $event->logId;
    }

    private function runFanout(int $eventId): array
    {
        $payload = $this->pendingPayload($eventId);

        $result = $this->handler()->handle($this->context(), $payload);

        self::assertTrue($result->success, $result->message);

        return $payload;
    }

    /** @return array<string, mixed> */
    private function pendingPayload(int $eventId): array
    {
        $job = $this->db->selectOneOrNull(
            'SELECT id, payload FROM jobs WHERE type = % AND dedup_key = % LIMIT 1',
            ['core.notification_fanout', 'notification_fanout:' . $eventId],
        );

        self::assertNotNull($job, 'Job de fan-out attendu dans la file.');
        $this->jobIds[] = (int) $job->id;

        $payload = JobPayload::decode((string) $job->payload);
        self::assertNotNull($payload);

        return $payload;
    }

    private function handler(): NotificationFanoutJobHandler
    {
        return new NotificationFanoutJobHandler($this->app);
    }

    private function context(): JobContext
    {
        return new JobContext(
            jobId: $this->jobIds === [] ? 1 : (int) $this->jobIds[array_key_last($this->jobIds)],
            type: 'core.notification_fanout',
            spaceId: TestFixtures::SITE_SPACE_ID,
            principal: 'none',
            execUserId: null,
            producer: 'core',
            attempts: 1,
            maxAttempts: 2,
        );
    }

    /** @return list<object> */
    private function notificationsFor(int $eventId): array
    {
        return $this->db->select(
            'SELECT user_id, space_id, event_type, category, severity, title, body, url_path,
                    seen_date, handled_date
             FROM notifications
             WHERE event_id = %
             ORDER BY user_id',
            [$eventId],
        );
    }

    private function createUser(bool $blocked = false, bool $service = false): int
    {
        $this->db->execute(
            'INSERT INTO users (space_id, first_name, last_name, email, password, params, type, blocked)
             VALUES (%, %, %, %, %, %, %, %)',
            [
                TestFixtures::SITE_SPACE_ID,
                'Fanout',
                'Test',
                'fanout-' . bin2hex(random_bytes(6)) . '@integration.test',
                '',
                '[]',
                $service ? 'service' : 'user',
                $blocked ? 1 : 0,
            ],
        );

        $userId = $this->db->getLastInsertId();
        $this->userIds[] = $userId;

        return $userId;
    }

    /** @param list<int> $recipients */
    private function insertRawEvent(string $eventType): int
    {
        $this->db->execute(
            'INSERT INTO event_log (space_id, event_type, category, severity, actor_id, actor_type, data)
             VALUES (%, %, %, %, %, %, %)',
            [
                TestFixtures::SITE_SPACE_ID,
                $eventType,
                'user',
                'info',
                1,
                'user',
                '{}',
            ],
        );

        $eventId = $this->db->getLastInsertId();
        $this->eventIds[] = $eventId;

        return $eventId;
    }

    private function registerDefinition(bool $notifyActor): EventDefinition
    {
        /** @var EventDefinitionRegistry $definitions */
        $definitions = $this->app->getOrAddSharedExtensionsClass(EventDefinitionRegistry::class);

        $definition = new EventDefinition(
            id: 'test.notification.no_actor',
            label: 'Test sans acteur',
            description: 'Événement de test pour le fan-out.',
            notifiable: true,
            notifyActor: $notifyActor,
            title: 'Test',
            bodySelf: 'Vous avez agi.',
            bodyOthers: 'Quelqu’un a agi.',
            link: static fn (Event $event): ?string => '/test',
        );

        $definitions->withOwner('plg_test', static fn () => $definitions->register($definition));

        return $definition;
    }

    /** @param list<int> $recipients */
    private function emitCustom(EventDefinition $definition, array $recipients, int $subjectId): int
    {
        $event = new Event(
            definition: $definition,
            spaceId: TestFixtures::SITE_SPACE_ID,
            data: [
                'user' => ['id' => $subjectId, 'name' => 'Camille'],
                'role' => ['id' => 4, 'name' => 'Rédacteur'],
                'actor' => ['id' => 1, 'name' => 'Admin'],
            ],
            recipientUserIds: $recipients,
            actorId: 1,
            subjectType: 'user',
            subjectId: $subjectId,
        );

        /** @var EventLogHelper $logs */
        $logs = $this->app->getOrAddSharedExtensionsClass(EventLogHelper::class);
        $event->logId = $logs->write($event);
        $this->eventIds[] = $event->logId;

        /** @var JobQueue $queue */
        $queue = $this->app->getOrAddSharedExtensionsClass(JobQueue::class);
        $queue->enqueue(NotificationFanoutJobHandler::create($event));

        return $event->logId;
    }
}
