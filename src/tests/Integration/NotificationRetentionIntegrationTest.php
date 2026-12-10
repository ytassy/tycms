<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationDeliveryHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationHelper;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Purge des notifications et des livraisons par Space.
 *
 * La configuration de `plg_core` est modifiée dans une transaction annulée.
 * `0` doit conserver l'historique ; une valeur positive supprime uniquement
 * les lignes plus anciennes.
 */
final class NotificationRetentionIntegrationTest extends TestCase
{
    private Application $app;

    private Database $db;

    private NotificationHelper $notifications;

    private NotificationDeliveryHelper $deliveries;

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

        /** @var NotificationHelper $notifications */
        $notifications = $this->app->getOrAddSharedExtensionsClass(NotificationHelper::class);
        $this->notifications = $notifications;

        /** @var NotificationDeliveryHelper $deliveries */
        $deliveries = $this->app->getOrAddSharedExtensionsClass(NotificationDeliveryHelper::class);
        $this->deliveries = $deliveries;
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->execute('ROLLBACK');
        }
    }

    #[Test]
    public function zeroRetentionKeepsNotificationsAndDeliveries(): void
    {
        $this->setRetention(0, 0);

        $notificationId = $this->insertNotification(3);
        $this->insertDelivery($notificationId, 3);

        self::assertSame(0, $this->notifications->purgeExpired());
        self::assertSame(0, $this->deliveries->purgeExpired());

        self::assertNotNull($this->notification($notificationId));
        self::assertNotNull($this->deliveryFor($notificationId));
    }

    #[Test]
    public function notificationRetentionRemovesOnlyOldRows(): void
    {
        $this->setRetention(1, 0);

        $old = $this->insertNotification(3);
        $recent = $this->insertNotification(0);

        self::assertGreaterThanOrEqual(1, $this->notifications->purgeExpired());

        self::assertNull($this->notification($old));
        self::assertNotNull($this->notification($recent));
    }

    #[Test]
    public function deliveryRetentionRemovesOnlyOldRowsWithoutTouchingNotifications(): void
    {
        $this->setRetention(0, 1);

        $oldNotification = $this->insertNotification(0);
        $recentNotification = $this->insertNotification(0);
        $this->insertDelivery($oldNotification, 3);
        $this->insertDelivery($recentNotification, 0);

        self::assertGreaterThanOrEqual(1, $this->deliveries->purgeExpired());

        self::assertNull($this->deliveryFor($oldNotification));
        self::assertNotNull($this->deliveryFor($recentNotification));
        self::assertNotNull($this->notification($oldNotification));
        self::assertNotNull($this->notification($recentNotification));
    }

    private function setRetention(int $notificationDays, int $deliveryDays): void
    {
        $row = $this->db->selectOneOrNull(
            'SELECT params FROM config WHERE space_id = % AND extension = %',
            [TestFixtures::SITE_SPACE_ID, 'plg_core'],
        );

        self::assertNotNull($row);

        $params = json_decode((string) $row->params, true);
        $params = is_array($params) ? $params : [];
        $params['notification_retention_days'] = $notificationDays;
        $params['notification_delivery_retention_days'] = $deliveryDays;

        $this->db->execute(
            'UPDATE config SET params = % WHERE space_id = % AND extension = %',
            [$params, TestFixtures::SITE_SPACE_ID, 'plg_core'],
        );
    }

    private function insertNotification(int $ageDays): int
    {
        $this->db->execute(
            "INSERT INTO notifications
                (event_id, user_id, space_id, event_type, category, severity, title, body, ui, created_at)
             VALUES (NULL, 1, %, 'core.user.role.assigned', 'user', 'info', 'Rôle attribué', '', 1,
                     NOW() - INTERVAL % DAY)",
            [TestFixtures::SITE_SPACE_ID, $ageDays],
        );

        return (int) $this->db->getLastInsertId();
    }

    private function insertDelivery(int $notificationId, int $ageDays): int
    {
        $this->db->execute(
            "INSERT INTO notification_deliveries
                (notification_id, space_id, channel, channel_id, status, attempts, created_at)
             VALUES (%, %, 'email', 2, 'sent', 1, NOW() - INTERVAL % DAY)",
            [$notificationId, TestFixtures::SITE_SPACE_ID, $ageDays],
        );

        return (int) $this->db->getLastInsertId();
    }

    private function notification(int $id): ?object
    {
        return $this->db->selectOneOrNull('SELECT id FROM notifications WHERE id = %', [$id]);
    }

    private function deliveryFor(int $notificationId): ?object
    {
        return $this->db->selectOneOrNull(
            'SELECT id FROM notification_deliveries WHERE notification_id = %',
            [$notificationId],
        );
    }
}
