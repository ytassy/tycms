<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\WF\WFNotificationPreferences;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Workflow des préférences personnelles.
 *
 * Le scénario tourne dans une transaction annulée. La session de test est celle
 * du compte 1, qui possède déjà les canaux globaux `ui` et `email`.
 */
final class NotificationPreferencesIntegrationTest extends TestCase
{
    private Application $app;

    private Database $db;

    private WFNotificationPreferences $wf;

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
        $this->db->execute(
            'UPDATE users SET email = % WHERE id = 1',
            ['preferences-' . bin2hex(random_bytes(6)) . '@integration.test'],
        );

        /** @var WFNotificationPreferences $wf */
        $wf = $this->app->getOrAddSharedExtensionsClass(WFNotificationPreferences::class);
        $this->wf = $wf;
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->execute('ROLLBACK');
        }
    }

    #[Test]
    public function matrixExposesGlobalChannelsAndDisabledExternalDefaults(): void
    {
        $matrix = $this->wf->read();

        $channels = [];
        foreach ($matrix['channels'] as $channel) {
            $channels[$channel['provider']] = $channel;
        }

        self::assertArrayHasKey('ui', $channels);
        self::assertTrue($channels['ui']['adjustable']);
        self::assertSame(1, $channels['ui']['id']);

        self::assertArrayHasKey('email', $channels);
        self::assertTrue($channels['email']['adjustable']);
        self::assertSame(2, $channels['email']['id']);

        self::assertNotEmpty($matrix['events']);

        $events = array_column($matrix['events'], null, 'id');
        self::assertSame('Comptes utilisateurs', $events['core.user.created']['ui_group']);
        self::assertSame('Sécurité', $events['core.sso.provider.created']['ui_group']);

        $preferences = [];
        foreach ($matrix['preferences'] as $preference) {
            $preferences[$preference['channel']] = $preference;
        }

        // L'interface est active par défaut, pour les actions du compte comme
        // pour celles des autres.
        self::assertTrue($preferences['ui']['enabled']);
        self::assertTrue($preferences['ui']['include_self']);
        self::assertTrue($preferences['ui']['include_others']);

        // Les canaux externes, email compris, restent désactivés par défaut.
        self::assertFalse($preferences['email']['enabled']);
        self::assertFalse($preferences['email']['include_self']);
        self::assertTrue($preferences['email']['include_others']);
    }

    #[Test]
    public function savingAndResettingAnEmailPreferenceTogglesItsRow(): void
    {
        $rows = $this->rowsWith('email', 2, enabled: true);

        $matrix = $this->wf->savePreferences($rows);
        $saved = $this->preferenceRow('core.user.role.assigned', 'email', 2);

        self::assertNotNull($saved);
        self::assertTrue((bool) $saved->enabled);
        self::assertNotEmpty($matrix['preferences']);

        // Revenir aux défauts supprime la ligne au lieu de la conserver.
        $this->wf->savePreferences($this->rowsWith('email', 2, enabled: false));

        self::assertNull($this->preferenceRow('core.user.role.assigned', 'email', 2));
    }

    #[Test]
    public function connectionIsCreatedWithANormalisedChatAndDeletedWithItsPreferences(): void
    {
        $matrix = $this->wf->saveConnection((object) [
            'provider' => 'telegram',
            'label' => 'Mon canal',
            'auth_mode' => 'site',
            'chat_id' => 't.me/mon_canal',
        ]);

        $connection = null;
        foreach ($matrix['channels'] as $channel) {
            if ($channel['provider'] === 'telegram') {
                $connection = $channel;
            }
        }

        self::assertNotNull($connection);
        self::assertGreaterThanOrEqual(1000, $connection['id']);
        self::assertSame('@mon_canal', $connection['config']->chat_id);

        $this->wf->savePreferences([[
            'event_type' => 'core.user.role.assigned',
            'channel' => 'telegram',
            'channel_id' => $connection['id'],
            'enabled' => true,
            'include_self' => false,
            'include_others' => true,
        ]]);

        self::assertNotNull($this->preferenceRow('core.user.role.assigned', 'telegram', $connection['id']));

        $this->wf->deleteConnection($connection['id']);

        self::assertNull($this->db->selectOneOrNull(
            'SELECT id FROM user_notification_channels WHERE id = %',
            [$connection['id']],
        ));
        self::assertNull($this->preferenceRow('core.user.role.assigned', 'telegram', $connection['id']));
    }

    #[Test]
    public function testingTheGlobalEmailChannelReportsSmtpDisabledWithoutError(): void
    {
        $result = $this->wf->testConnection(2);

        self::assertSame('skipped', $result['status']);
        self::assertSame('smtp_disabled', $result['code']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rowsWith(string $channel, int $channelId, bool $enabled): array
    {
        return [[
            'event_type' => 'core.user.role.assigned',
            'channel' => $channel,
            'channel_id' => $channelId,
            'enabled' => $enabled,
            'include_self' => false,
            'include_others' => true,
        ]];
    }

    private function preferenceRow(string $eventType, string $channel, int $channelId): ?object
    {
        return $this->db->selectOneOrNull(
            'SELECT * FROM notification_preferences
              WHERE user_id = 1 AND event_type = % AND channel = % AND channel_id = %',
            [$eventType, $channel, $channelId],
        );
    }
}
