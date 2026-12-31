<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventAudience;
use YTassy\Tycms\CoreExts\Core\Event\EventEmitter;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Job\JobContext;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationConnectionHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationPreferenceHelper;
use YTassy\Tycms\CoreExts\Core\JobQueue\JobPayload;
use YTassy\Tycms\CoreExts\Core\Notification\NotificationDeliveryJobHandler;
use YTassy\Tycms\CoreExts\Core\Notification\NotificationFanoutJobHandler;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Connexions, préférences, livraisons et job de livraison.
 *
 * La base de test utilise `mailonline = false` : un envoi email réel est donc
 * marqué `skipped` sans sortie SMTP. Les canaux externes sont observés avant
 * l'envoi, pour ne jamais dépendre du réseau.
 */
final class NotificationDeliveryIntegrationTest extends TestCase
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
            // Les livraisons suivent la suppression des notifications (FK cascade).
            $this->db->execute(
                'DELETE FROM notification_deliveries
                  WHERE notification_id IN (SELECT id FROM notifications WHERE event_id IN (' . $ids . '))',
            );
            $this->db->execute('DELETE FROM notifications WHERE event_id IN (' . $ids . ')');
            $this->db->execute('DELETE FROM event_log WHERE id IN (' . $ids . ')');
        }

        if ($this->jobIds !== []) {
            $this->db->execute('DELETE FROM jobs WHERE id IN (' . implode(',', $this->jobIds) . ')');
        }

        if ($this->userIds !== []) {
            // La suppression du compte emporte ses connexions et préférences.
            $this->db->execute('DELETE FROM users WHERE id IN (' . implode(',', $this->userIds) . ')');
        }
    }

    #[Test]
    public function coreProvidesGlobalInterfaceAndEmailChannelsAndUserConnectionsStartAtOneThousand(): void
    {
        $ui = $this->db->selectOneOrNull('SELECT * FROM user_notification_channels WHERE id = 1');
        $email = $this->db->selectOneOrNull('SELECT * FROM user_notification_channels WHERE id = 2');

        self::assertSame('ui', $ui->provider);
        self::assertNull($ui->user_id);
        self::assertSame('email', $email->provider);
        self::assertNull($email->user_id);

        $userId = $this->createUser();
        $connectionId = $this->connectionHelper()->create($userId, (object) [
            'provider' => 'telegram',
            'label' => 'Mon Telegram',
            'auth_mode' => 'user',
            'chat_id' => '123456',
            'token' => '123456:' . str_repeat('a', 30),
        ]);

        self::assertGreaterThanOrEqual(1000, $connectionId);

        $connection = $this->connectionHelper()->findForUser($userId, $connectionId);
        self::assertNotNull($connection);
        self::assertStringStartsWith('tycmscrypt:v1:', (string) $connection->secret);
        self::assertSame(
            '123456:' . str_repeat('a', 30),
            $this->connectionHelper()->decryptSecret($connection),
        );
    }

    #[Test]
    public function telegramChatIdentifierAcceptsNumericUsernameAndChannelLinkForms(): void
    {
        $userId = $this->createUser();

        $linkId = $this->connectionHelper()->create($userId, (object) [
            'provider' => 'telegram',
            'label' => 'Lien de canal',
            'auth_mode' => 'site',
            'chat_id' => 'https://t.me/mon_canal',
        ]);
        self::assertSame('@mon_canal', $this->connectionHelper()->config(
            $this->connectionHelper()->findForUser($userId, $linkId),
        )['chat_id']);

        $usernameId = $this->connectionHelper()->create($userId, (object) [
            'provider' => 'telegram',
            'label' => 'Nom sans arobase',
            'auth_mode' => 'site',
            'chat_id' => 'mon_canal',
        ]);
        self::assertSame('@mon_canal', $this->connectionHelper()->config(
            $this->connectionHelper()->findForUser($userId, $usernameId),
        )['chat_id']);

        $numericId = $this->connectionHelper()->create($userId, (object) [
            'provider' => 'telegram',
            'label' => 'Groupe numérique',
            'auth_mode' => 'site',
            'chat_id' => '-1001234567890',
        ]);
        self::assertSame('-1001234567890', $this->connectionHelper()->config(
            $this->connectionHelper()->findForUser($userId, $numericId),
        )['chat_id']);
    }

    #[Test]
    public function slackAndDiscordConnectionsStoreAnEmptyJsonObject(): void
    {
        $userId = $this->createUser();

        $slackId = $this->connectionHelper()->create($userId, (object) [
            'provider' => 'slack',
            'label' => 'Slack objet',
            'webhook' => 'https://hooks.slack.com/services/4/5/6',
        ]);
        $discordId = $this->connectionHelper()->create($userId, (object) [
            'provider' => 'discord',
            'label' => 'Discord objet',
            'webhook' => 'https://discord.com/api/webhooks/4/5',
        ]);

        foreach ([$slackId, $discordId] as $connectionId) {
            $row = $this->connectionHelper()->findForUser($userId, $connectionId);
            self::assertNotNull($row);

            // Une map vide reste `{}` et ne devient pas un tableau `[]`.
            self::assertSame('{}', (string) $row->config);
        }
    }

    #[Test]
    public function invalidTelegramChatIdentifierIsRefused(): void
    {
        $userId = $this->createUser();

        $this->expectException(ExceptionResponse::class);

        $this->connectionHelper()->create($userId, (object) [
            'provider' => 'telegram',
            'label' => 'Invalide',
            'auth_mode' => 'site',
            'chat_id' => 'pas un chat',
        ]);
    }

    #[Test]
    public function disabledUiPreferenceHidesTheNotificationButKeepsItsEmailDelivery(): void
    {
        $user = $this->createUser();

        $this->preferenceHelper()->save($user, [
            [
                'event_type' => 'core.user.role.assigned',
                'channel' => 'ui',
                'channel_id' => 1,
                'enabled' => false,
                'include_self' => false,
                'include_others' => true,
            ],
            [
                'event_type' => 'core.user.role.assigned',
                'channel' => 'email',
                'channel_id' => 2,
                'enabled' => true,
                'include_self' => false,
                'include_others' => true,
            ],
        ]);

        $eventId = $this->emit($user);
        $this->runFanout($eventId);

        $notifications = $this->notificationsFor($eventId, $user);

        self::assertCount(1, $notifications);
        self::assertSame(0, (int) $notifications[0]->ui);
        self::assertCount(1, $this->deliveriesFor($eventId));

        // La ligne reste en base pour la livraison, mais la boîte et le badge
        // de l'utilisateur ne la comptent pas.
        $helper = $this->app->getOrAddSharedExtensionsClass(NotificationHelper::class);
        self::assertInstanceOf(NotificationHelper::class, $helper);
        self::assertSame(['unseen' => 0, 'unhandled' => 0], $helper->countForUser($user));
    }

    #[Test]
    public function noPreferenceProducesANotificationWithoutExternalDelivery(): void
    {
        $user = $this->createUser();
        $eventId = $this->emit($user);

        $this->runFanout($eventId);

        self::assertCount(1, $this->notificationsFor($eventId));
        self::assertCount(0, $this->deliveriesFor($eventId));
    }

    #[Test]
    public function enabledEmailPreferenceCreatesDeliveryAndDeliveryJob(): void
    {
        $user = $this->createUser();
        $eventId = $this->emit($user);

        // L'email global est la ligne 2, disponible pour tous les comptes.
        $this->preferenceHelper()->save($user, [[
            'event_type' => 'core.user.role.assigned',
            'channel' => 'email',
            'channel_id' => 2,
            'enabled' => true,
            'include_self' => false,
            'include_others' => true,
        ]]);

        $this->runFanout($eventId);

        $deliveries = $this->deliveriesFor($eventId);
        self::assertCount(1, $deliveries);
        self::assertSame('email', $deliveries[0]->channel);
        self::assertSame(2, (int) $deliveries[0]->channel_id);
        self::assertSame('pending', $deliveries[0]->status);
        self::assertNotNull($deliveries[0]->job_id);

        // SMTP désactivé dans la configuration de test : la livraison est ignorée
        // sans erreur et reste terminale.
        $result = $this->runDelivery((int) $deliveries[0]->id);

        self::assertTrue($result->success, $result->message);

        $delivery = $this->db->selectOneOrNull(
            'SELECT status, data, finished_at FROM notification_deliveries WHERE id = %',
            [(int) $deliveries[0]->id],
        );
        self::assertSame('skipped', $delivery->status);
        self::assertSame('smtp_disabled', json_decode((string) $delivery->data, true)['code']);
        self::assertNotNull($delivery->finished_at);
    }

    #[Test]
    public function replayingTheFanoutCreatesNeitherSecondDeliveryNorSecondJob(): void
    {
        $user = $this->createUser();
        $eventId = $this->emit($user);

        $this->preferenceHelper()->save($user, [[
            'event_type' => 'core.user.role.assigned',
            'channel' => 'email',
            'channel_id' => 2,
            'enabled' => true,
            'include_self' => true,
            'include_others' => true,
        ]]);

        $this->runFanout($eventId);
        $payload = $this->pendingFanoutPayload($eventId);

        // Rejeu technique du même job : aucune ligne ni job supplémentaire.
        $result = (new NotificationFanoutJobHandler($this->app))->handle($this->fanoutContext(), $payload);
        self::assertTrue($result->success, $result->message);

        self::assertCount(1, $this->notificationsFor($eventId));
        self::assertCount(1, $this->deliveriesFor($eventId));

        $deliveries = $this->deliveriesFor($eventId);
        $jobs = $this->db->select(
            'SELECT id FROM jobs WHERE type = % AND dedup_key = %',
            ['core.notification_delivery', 'notification_delivery:' . (int) $deliveries[0]->id],
        );
        self::assertCount(1, $jobs);
    }

    #[Test]
    public function aConnectionOfAnotherAccountCannotBeUsedInPreferences(): void
    {
        $owner = $this->createUser();
        $other = $this->createUser();

        $connectionId = $this->connectionHelper()->create($owner, (object) [
            'provider' => 'slack',
            'label' => 'Slack de test',
            'webhook' => 'https://hooks.slack.com/services/1/2/3',
        ]);

        $this->expectException(ExceptionResponse::class);

        $this->preferenceHelper()->save($other, [[
            'event_type' => 'core.user.role.assigned',
            'channel' => 'slack',
            'channel_id' => $connectionId,
            'enabled' => true,
            'include_self' => false,
            'include_others' => true,
        ]]);
    }

    #[Test]
    public function userTelegramConnectionReceivesADeliveryWhenEnabled(): void
    {
        $user = $this->createUser();
        $connectionId = $this->connectionHelper()->create($user, (object) [
            'provider' => 'telegram',
            'label' => 'Telegram de test',
            'auth_mode' => 'site',
            'chat_id' => '987654',
        ]);

        $this->preferenceHelper()->save($user, [[
            'event_type' => 'core.user.role.assigned',
            'channel' => 'telegram',
            'channel_id' => $connectionId,
            'enabled' => true,
            'include_self' => false,
            'include_others' => true,
        ]]);

        $eventId = $this->emit($user);
        $this->runFanout($eventId);

        $deliveries = $this->deliveriesFor($eventId);
        self::assertCount(1, $deliveries);
        self::assertSame('telegram', $deliveries[0]->channel);
        self::assertSame($connectionId, (int) $deliveries[0]->channel_id);
    }

    private function emit(int $userId): int
    {
        /** @var EventEmitter $emitter */
        $emitter = $this->app->getOrAddSharedExtensionsClass(EventEmitter::class);

        $event = $emitter->emit(
            type: 'core.user.role.assigned',
            spaceId: TestFixtures::SITE_SPACE_ID,
            data: [
                'user' => ['id' => $userId, 'name' => 'Camille'],
                'role' => ['id' => 4, 'name' => 'Rédacteur'],
                'actor' => ['id' => 1, 'name' => 'Admin'],
            ],
            audience: EventAudience::users([$userId]),
            actorId: 1,
            subjectType: 'user',
            subjectId: $userId,
        );

        self::assertNotNull($event->logId);
        $this->eventIds[] = (int) $event->logId;

        return (int) $event->logId;
    }

    private function runFanout(int $eventId): void
    {
        $payload = $this->pendingFanoutPayload($eventId);
        $result = (new NotificationFanoutJobHandler($this->app))->handle($this->fanoutContext(), $payload);

        self::assertTrue($result->success, $result->message);
    }

    /** @return array<string, mixed> */
    private function pendingFanoutPayload(int $eventId): array
    {
        $job = $this->db->selectOneOrNull(
            'SELECT id, payload FROM jobs WHERE type = % AND dedup_key = % LIMIT 1',
            ['core.notification_fanout', 'notification_fanout:' . $eventId],
        );

        self::assertNotNull($job);
        $this->jobIds[] = (int) $job->id;

        $payload = JobPayload::decode((string) $job->payload);
        self::assertNotNull($payload);

        return $payload;
    }

    private function runDelivery(int $deliveryId): \YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Job\JobResult
    {
        $job = $this->db->selectOneOrNull(
            'SELECT id, payload FROM jobs WHERE type = % AND dedup_key = % LIMIT 1',
            ['core.notification_delivery', 'notification_delivery:' . $deliveryId],
        );

        self::assertNotNull($job);
        $this->jobIds[] = (int) $job->id;

        $payload = JobPayload::decode((string) $job->payload);
        self::assertNotNull($payload);

        return (new NotificationDeliveryJobHandler($this->app))->handle(
            new JobContext(
                jobId: (int) $job->id,
                type: 'core.notification_delivery',
                spaceId: TestFixtures::SITE_SPACE_ID,
                principal: 'none',
                execUserId: null,
                producer: 'core',
                attempts: 1,
                maxAttempts: 1,
            ),
            $payload,
        );
    }

    private function fanoutContext(): JobContext
    {
        $jobId = $this->jobIds === [] ? 1 : (int) $this->jobIds[array_key_last($this->jobIds)];

        return new JobContext(
            jobId: $jobId,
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
    private function notificationsFor(int $eventId, ?int $userId = null): array
    {
        $sql = 'SELECT id, user_id, space_id, event_type, title, body, ui
                  FROM notifications
                 WHERE event_id = %';
        $values = [$eventId];

        if ($userId !== null) {
            $sql .= ' AND user_id = %';
            $values[] = $userId;
        }

        return $this->db->select($sql, $values);
    }

    /** @return list<object> */
    private function deliveriesFor(int $eventId): array
    {
        return $this->db->select(
            'SELECT d.id, d.channel, d.channel_id, d.status, d.job_id
               FROM notification_deliveries d
               INNER JOIN notifications n ON n.id = d.notification_id
              WHERE n.event_id = %',
            [$eventId],
        );
    }

    private function createUser(): int
    {
        $this->db->execute(
            'INSERT INTO users (space_id, first_name, last_name, email, password, params, type, blocked)
             VALUES (%, %, %, %, %, %, % , %)',
            [
                TestFixtures::SITE_SPACE_ID,
                'Delivery',
                'Test',
                'delivery-' . bin2hex(random_bytes(6)) . '@integration.test',
                '',
                '[]',
                'user',
                0,
            ],
        );

        $userId = (int) $this->db->getLastInsertId();
        $this->userIds[] = $userId;

        return $userId;
    }

    private function connectionHelper(): NotificationConnectionHelper
    {
        $helper = $this->app->getOrAddSharedExtensionsClass(NotificationConnectionHelper::class);
        self::assertInstanceOf(NotificationConnectionHelper::class, $helper);

        return $helper;
    }

    private function preferenceHelper(): NotificationPreferenceHelper
    {
        $helper = $this->app->getOrAddSharedExtensionsClass(NotificationPreferenceHelper::class);
        self::assertInstanceOf(NotificationPreferenceHelper::class, $helper);

        return $helper;
    }
}
