<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Notification\NotificationChannelField;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Notification\NotificationChannelDefinition;
use YTassy\Tycms\CoreExts\Core\Notification\NotificationChannelRegistry;
use YTassy\Tycms\CoreExts\Core\WF\WFNotificationPreferences;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;
use YTassy\Tycms\Tests\Support\TestNotificationSender;

/**
 * Formulaire déclaratif d'un canal d'extension.
 *
 * Le scénario tourne dans une transaction annulée et déclare un canal de test
 * dans le registre de l'application. Le transport d'envoi est inerte : on
 * vérifie la configuration, le secret chiffré et le catalogue exposé à l'UI.
 */
final class NotificationExtensionChannelIntegrationTest extends TestCase
{
    private Application $app;

    private Database $db;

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

        /** @var NotificationChannelRegistry $registry */
        $registry = $this->app->getOrAddSharedExtensionsClass(NotificationChannelRegistry::class);
        $registry->withOwner('plg_test', static function () use ($registry): void {
            $registry->register(new NotificationChannelDefinition(
                id: 'test_sms',
                label: 'SMS de test',
                maxMessageLength: 200,
                senderClass: TestNotificationSender::class,
                configFields: [
                    new NotificationChannelField('endpoint', 'Endpoint', 'url', true, 300),
                    new NotificationChannelField('token', 'Jeton', 'secret', true, 100),
                    new NotificationChannelField(
                        'format',
                        'Format',
                        'select',
                        false,
                        20,
                        ['text' => 'Texte', 'json' => 'JSON'],
                    ),
                ],
                validator: static function (array $config, array $secrets): void {
                    if (str_contains((string) ($config['endpoint'] ?? ''), 'interdit')) {
                        throw new InvalidArgumentException('Cet endpoint est interdit.');
                    }
                },
            ));
        });
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->execute('ROLLBACK');
        }
    }

    #[Test]
    public function declaredFieldsAreStoredAndSecretsStayEncrypted(): void
    {
        /** @var \YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationConnectionHelper $connections */
        $connections = $this->app->getOrAddSharedExtensionsClass(
            \YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationConnectionHelper::class,
        );

        $connectionId = $connections->create(1, (object) [
            'provider' => 'test_sms',
            'label' => 'Mon SMS',
            'endpoint' => 'https://example.test/hook',
            'token' => 'secret-token',
            'format' => 'json',
        ]);

        $connection = $connections->findForUser(1, $connectionId);
        self::assertNotNull($connection);

        $config = $connections->config($connection);
        self::assertSame('https://example.test/hook', $config['endpoint']);
        self::assertSame('json', $config['format']);
        self::assertArrayNotHasKey('token', $config);

        self::assertStringStartsWith('tycmscrypt:v1:', (string) $connection->secret);
        self::assertSame(
            ['token' => 'secret-token'],
            json_decode($connections->decryptSecret($connection), true),
        );
    }

    #[Test]
    public function updateWithoutANewSecretKeepsTheEncryptedValue(): void
    {
        /** @var \YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationConnectionHelper $connections */
        $connections = $this->app->getOrAddSharedExtensionsClass(
            \YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationConnectionHelper::class,
        );

        $connectionId = $connections->create(1, (object) [
            'provider' => 'test_sms',
            'label' => 'Mon SMS',
            'endpoint' => 'https://example.test/hook',
            'token' => 'secret-token',
        ]);

        $before = (string) $connections->findForUser(1, $connectionId)->secret;

        $connections->update(1, $connectionId, (object) ['label' => 'Mon SMS renommé']);

        $after = $connections->findForUser(1, $connectionId);
        self::assertSame($before, (string) $after->secret);
        self::assertSame('secret-token', json_decode($connections->decryptSecret($after), true)['token']);
    }

    #[Test]
    public function requiredFieldAndValidatorRefusalsAreReported(): void
    {
        /** @var \YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationConnectionHelper $connections */
        $connections = $this->app->getOrAddSharedExtensionsClass(
            \YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationConnectionHelper::class,
        );

        try {
            $connections->create(1, (object) [
                'provider' => 'test_sms',
                'label' => 'Sans jeton',
                'endpoint' => 'https://example.test/hook',
            ]);
            self::fail('Le jeton requis doit être refusé.');
        } catch (ExceptionResponse) {
            self::assertTrue(true);
        }

        $this->expectException(ExceptionResponse::class);

        $connections->create(1, (object) [
            'provider' => 'test_sms',
            'label' => 'Endpoint interdit',
            'endpoint' => 'https://example.test/interdit',
            'token' => 'secret-token',
        ]);
    }

    #[Test]
    public function matrixExposesTheDeclaredProviderWithoutValues(): void
    {
        /** @var WFNotificationPreferences $wf */
        $wf = $this->app->getOrAddSharedExtensionsClass(WFNotificationPreferences::class);
        $matrix = $wf->read();

        $provider = null;
        foreach ($matrix['extension_providers'] as $entry) {
            if ($entry['id'] === 'test_sms') {
                $provider = $entry;
            }
        }

        self::assertNotNull($provider);
        self::assertSame('SMS de test', $provider['label']);

        $names = array_column($provider['fields'], 'name');
        self::assertSame(['endpoint', 'token', 'format'], $names);

        foreach ($provider['fields'] as $field) {
            self::assertArrayNotHasKey('value', $field);
        }
    }

    #[Test]
    public function testSendUsesTheDeclaredSender(): void
    {
        /** @var \YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationConnectionHelper $connections */
        $connections = $this->app->getOrAddSharedExtensionsClass(
            \YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationConnectionHelper::class,
        );

        $connectionId = $connections->create(1, (object) [
            'provider' => 'test_sms',
            'label' => 'Mon SMS',
            'endpoint' => 'https://example.test/hook',
            'token' => 'secret-token',
        ]);

        /** @var WFNotificationPreferences $wf */
        $wf = $this->app->getOrAddSharedExtensionsClass(WFNotificationPreferences::class);
        $result = $wf->testConnection($connectionId);

        self::assertSame('sent', $result['status']);
    }
}
