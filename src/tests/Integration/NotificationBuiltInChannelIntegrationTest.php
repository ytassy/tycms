<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Roles;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationConnectionHelper;
use YTassy\Tycms\CoreExts\Core\WF\WFNotificationPreferences;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Connexions des canaux intégrés ntfy et webhook générique.
 *
 * Le scénario tourne dans une transaction annulée. La session est celle du
 * compte 1, super administrateur : le webhook générique exige
 * `NOTIFICATION_CHANNEL_WEBHOOK`, accordée au rôle Root. Le test l'insère
 * lui-même pour ne pas dépendre de l'état de la base de test après migration.
 */
final class NotificationBuiltInChannelIntegrationTest extends TestCase
{
    private Application $app;

    private Database $db;

    private AclHelper $acl;

    private WFNotificationPreferences $wf;

    private NotificationConnectionHelper $connections;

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

        $this->grantWebhookPermission();
        $this->refreshAclHelper();

        /** @var WFNotificationPreferences $wf */
        $wf = $this->app->getOrAddSharedExtensionsClass(WFNotificationPreferences::class);
        $this->wf = $wf;

        /** @var NotificationConnectionHelper $connections */
        $connections = $this->app->getOrAddSharedExtensionsClass(NotificationConnectionHelper::class);
        $this->connections = $connections;
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->execute('ROLLBACK');
        }
    }

    #[Test]
    public function matrixExposesTheCoreConnectionProvidersForRoot(): void
    {
        $matrix = $this->wf->read();
        $providers = array_column($matrix['core_providers'], null, 'id');

        foreach (['telegram', 'slack', 'discord', 'ntfy', 'webhook'] as $id) {
            self::assertArrayHasKey($id, $providers);
        }

        self::assertSame('Webhook générique', $providers['webhook']['label']);
        self::assertSame('ntfy', $providers['ntfy']['label']);
    }

    #[Test]
    public function ntfyConnectionKeepsItsTopicEncrypted(): void
    {
        $matrix = $this->wf->saveConnection((object) [
            'provider' => 'ntfy',
            'label' => 'Alertes ntfy',
            'topic_url' => 'https://ntfy.sh/mon-topic-secret',
            'token' => 'tk_jeton_test_123',
        ]);

        $connection = $this->connectionFor($matrix, 'ntfy');
        $row = $this->connections->findForUser(1, (int) $connection['id']);

        self::assertNotNull($row);
        self::assertStringStartsWith('tycmscrypt:v1:', (string) $row->secret);
        self::assertStringNotContainsString('mon-topic-secret', (string) $row->secret);
        self::assertStringNotContainsString('mon-topic-secret', (string) $row->config);

        $secrets = $this->connections->decryptSecrets($row);
        self::assertSame('https://ntfy.sh/mon-topic-secret', $secrets['topic_url'] ?? null);
        self::assertSame('tk_jeton_test_123', $secrets['token'] ?? null);
    }

    #[Test]
    public function webhookTemplateStaysVisibleWhileUrlAndAuthorizationAreEncrypted(): void
    {
        $matrix = $this->wf->saveConnection((object) [
            'provider' => 'webhook',
            'label' => 'Passerelle SMS',
            'endpoint' => 'https://exemple.test/sendmsg?user=u&pass=p&text=@@TEXT@@',
            'method' => 'post',
            'body_type' => 'json',
            'body' => '{"msg": "@@TEXT@@", "_tel": "+33600000000"}',
            'authorization' => 'Bearer jeton-test',
        ]);

        $connection = $this->connectionFor($matrix, 'webhook');
        $row = $this->connections->findForUser(1, (int) $connection['id']);

        self::assertNotNull($row);

        $config = $this->connections->config($row);
        self::assertSame('post', $config['method']);
        self::assertSame('json', $config['body_type']);
        self::assertSame('{"msg": "@@TEXT@@", "_tel": "+33600000000"}', $config['body']);
        self::assertArrayNotHasKey('endpoint', $config);
        self::assertArrayNotHasKey('authorization', $config);

        self::assertStringNotContainsString('pass=p', (string) $row->secret);

        $secrets = $this->connections->decryptSecrets($row);
        self::assertSame(
            'https://exemple.test/sendmsg?user=u&pass=p&text=@@TEXT@@',
            $secrets['endpoint'] ?? null,
        );
        self::assertSame('Bearer jeton-test', $secrets['authorization'] ?? null);
    }

    #[Test]
    public function webhookConnectionIsRefusedWithoutThePermission(): void
    {
        $this->revokeWebhookPermission();

        $this->expectException(ExceptionResponse::class);

        $this->wf->saveConnection((object) [
            'provider' => 'webhook',
            'label' => 'Interdit',
            'endpoint' => 'https://exemple.test/hook',
            'method' => 'get',
        ]);
    }

    #[Test]
    public function webhookConnectionsArePurgedWhenThePermissionIsRemoved(): void
    {
        $matrix = $this->wf->saveConnection((object) [
            'provider' => 'webhook',
            'label' => 'À purger',
            'endpoint' => 'https://exemple.test/hook',
            'method' => 'get',
        ]);

        $connection = $this->connectionFor($matrix, 'webhook');
        $this->revokeWebhookPermission();

        $matrix = $this->wf->read();
        $providers = array_column($matrix['core_providers'], 'id');

        self::assertNotContains('webhook', $providers);
        self::assertNull($this->connections->findForUser(1, (int) $connection['id']));
    }

    #[Test]
    public function ntfyAddressWithoutTopicIsRefused(): void
    {
        $this->expectException(ExceptionResponse::class);

        $this->wf->saveConnection((object) [
            'provider' => 'ntfy',
            'label' => 'Sans topic',
            'topic_url' => 'https://ntfy.sh',
        ]);
    }

    #[Test]
    public function internalEndpointIsRefusedAtSave(): void
    {
        $this->expectException(ExceptionResponse::class);

        $this->wf->saveConnection((object) [
            'provider' => 'webhook',
            'label' => 'Interne',
            'endpoint' => 'https://127.0.0.1/hook',
            'method' => 'get',
        ]);
    }

    /** @param array<string, mixed> $matrix */
    private function connectionFor(array $matrix, string $provider): array
    {
        foreach ($matrix['channels'] as $channel) {
            if (($channel['provider'] ?? null) === $provider && !$channel['global']) {
                return $channel;
            }
        }

        self::fail('Connexion « ' . $provider . ' » absente de la matrice.');
    }

    private function grantWebhookPermission(): void
    {
        [$extension, $name] = explode('__', Permissions::NOTIFICATION_CHANNEL_WEBHOOK, 2);

        $this->db->execute(
            'INSERT INTO acl_permissions (role_id, extension, name)
             SELECT %, %, % FROM DUAL
             WHERE NOT EXISTS (
                 SELECT 1 FROM acl_permissions
                  WHERE role_id = % AND extension = % AND name = %
             )',
            [
                Roles::ROLE_ROOT,
                $extension,
                $name,
                Roles::ROLE_ROOT,
                $extension,
                $name,
            ],
        );
    }

    private function revokeWebhookPermission(): void
    {
        [$extension, $name] = explode('__', Permissions::NOTIFICATION_CHANNEL_WEBHOOK, 2);

        $this->db->execute(
            'DELETE FROM acl_permissions WHERE role_id = % AND extension = % AND name = %',
            [Roles::ROLE_ROOT, $extension, $name],
        );

        $this->refreshAclHelper();
    }

    /**
     * Recharge le catalogue des permissions.
     *
     * `AclHelper` lit `acl_permissions` une seule fois, à sa construction : le
     * test doit donc remplacer l'instance après avoir accordé ou retiré le
     * droit, dans la transaction courante.
     */
    private function refreshAclHelper(): void
    {
        $acl = new AclHelper($this->app);

        $property = new \ReflectionProperty(Application::class, 'sharedExtensionsClasses');
        $shared = $property->getValue($this->app) ?? [];
        $shared[AclHelper::class] = $acl;
        $property->setValue($this->app, $shared);

        $this->acl = $acl;
        $acl->invalidateUser(1);
    }
}
