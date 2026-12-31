<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Event;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Event\CoreEventDefinitions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\Event;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventAudience;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventDefinition;
use YTassy\Tycms\CoreExts\Core\Event\EventDefinitionRegistry;
use YTassy\Tycms\CoreExts\Core\Event\EventEmitter;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventListenerDefinition;
use YTassy\Tycms\CoreExts\Core\Event\EventListenerRegistry;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\IEventListener;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclUserResolver;
use YTassy\Tycms\CoreExts\Core\Notification\NotificationTextRenderer;
use YTassy\Tycms\CoreExts\Core\WF\WFServiceAccount;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Exceptions\TechException;
use YTassy\Tycms\Session\RunSession;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class EventEmitterTest extends FrameworkTestCase
{
    protected function setUp(): void
    {
        EmitterProbeRecorder::$event = null;
    }

    #[Test]
    public function emitBuildsTheEventResolvesTheLinkAndDispatches(): void
    {
        $app = $this->createApplication();
        $this->registerDefinition($app, static fn (Event $event): string
            => '/administrator/users/' . $event->data['user']['id']);
        $this->registerProbe($app);

        $event = (new EventEmitter($app))->emit(
            type: 'core.user.role.assigned',
            spaceId: 4,
            data: ['user' => ['id' => 12]],
            audience: EventAudience::users([5, 5, 8]),
            actorId: 42,
        );

        self::assertSame('/administrator/users/12', $event->urlPath);
        self::assertSame([5, 8], $event->recipientUserIds);
        self::assertSame($event, EmitterProbeRecorder::$event);
    }

    #[Test]
    public function permissionAudienceIsResolvedWithTheCapPlusOne(): void
    {
        $app = $this->createApplication();
        $this->registerDefinition($app, static fn (Event $event): string => '/administrator');

        $resolver = $this->createMock(AclUserResolver::class);
        $resolver->expects(self::once())
            ->method('usersWithGlobalPermission')
            ->with('plg_core__USER_ROLES_READ', 4, 2001)
            ->willReturn([3, 4]);

        $this->inject($app, AclUserResolver::class, $resolver);

        $event = (new EventEmitter($app))->emit(
            type: 'core.user.role.assigned',
            spaceId: 4,
            audience: EventAudience::globalPermission('plg_core__USER_ROLES_READ', 4),
        );

        self::assertSame([3, 4], $event->recipientUserIds);
    }

    #[Test]
    public function recipientCapIsClampedToOne(): void
    {
        $app = $this->createApplication();
        $app->getConf()->notification_max_recipients = 0;

        self::assertSame(1, (new EventEmitter($app))->maxRecipients());
    }

    #[Test]
    public function notifiableEventWithoutLinkLeavesUrlPathNull(): void
    {
        $app = $this->createApplication();
        $app->getOrAddSharedExtensionsClass(EventDefinitionRegistry::class)->register(
            new EventDefinition(
                id: 'core.user.created',
                label: 'Compte créé',
                description: 'Un compte vient d’être créé.',
                notifiable: true,
                title: 'Compte créé',
                bodySelf: 'Votre compte a été créé.',
                bodyOthers: 'Le compte {user.name} a été créé.',
            ),
        );

        $event = (new EventEmitter($app))->emit(
            type: 'core.user.created',
            spaceId: 4,
            audience: EventAudience::users([5]),
        );

        self::assertNull($event->urlPath);
    }

    #[Test]
    public function undefinedTypeIsRefused(): void
    {
        $this->expectException(TechException::class);

        (new EventEmitter($this->createApplication()))->emit('core.event.unknown', 1);
    }

    #[Test]
    public function linkMustReturnAStringOrNull(): void
    {
        $app = $this->createApplication();
        $this->registerDefinition($app, static fn (Event $event): array => ['/administrator']);

        $this->expectException(TechException::class);

        (new EventEmitter($app))->emit('core.user.role.assigned', 1);
    }

    #[Test]
    #[Group('SEC-040')]
    public function serviceAccountTokenOperationsEmitOnlyTheReferenceAndLabel(): void
    {
        $app = $this->createApplication();
        $acl = $this->createStub(AclHelper::class);
        $acl->method('isRoot')->willReturn(true);
        $this->inject($app, AclHelper::class, $acl);
        $this->inject($app, AclUserResolver::class, $this->createStub(AclUserResolver::class));
        new ReflectionProperty(Application::class, 'session')->setValue($app, new RunSession($app, 1, 1));

        $account = (object) ['id' => 42, 'space_id' => 7, 'type' => 'service', 'first_name' => 'Service fictif'];
        $row = (object) ['id' => 53, 'user_id' => 42, 'name' => 'Accès factice'];
        $database = $this->createMock(Database::class);
        $database->method('getLastInsertId')->willReturn(53);
        $database->method('selectOneOrNull')->willReturnCallback(
            static fn (string $sql): object => str_contains($sql, 'FROM api_tokens') ? $row : $account,
        );
        $database->expects(self::exactly(3))->method('execute')->willReturn(1, 1, 0);
        new ReflectionProperty(Application::class, 'database')->setValue($app, $database);

        $types = ['core.api_token.created', 'core.api_token.revoked'];
        $definitions = $app->getOrAddSharedExtensionsClass(EventDefinitionRegistry::class);
        foreach (CoreEventDefinitions::all(static fn (string $page): string => '/administrator#/' . $page) as $definition) {
            if (in_array($definition->id, $types, true)) {
                $definitions->register($definition);
            }
        }
        $app->getOrAddSharedExtensionsClass(EventListenerRegistry::class)->register(
            new EventListenerDefinition('core.listener.probe', $types, EmitterProbeListener::class, 10),
        );

        $workflow = new WFServiceAccount($app);
        $created = $workflow->createToken(42, 'Accès factice', 7, null);
        self::assertSame(53, $created['id']);
        self::assertNotSame('', $created['token']);
        self::assertSame('core.api_token.created', EmitterProbeRecorder::$event?->type);
        self::assertSame(53, EmitterProbeRecorder::$event?->subjectId);
        self::assertSame(
            ['user' => ['id' => 42, 'name' => 'Service fictif'], 'name' => 'Accès factice'],
            EmitterProbeRecorder::$event?->data,
        );

        self::assertTrue($workflow->revokeToken(53));
        $revoked = EmitterProbeRecorder::$event;
        self::assertSame('core.api_token.revoked', $revoked?->type);
        self::assertSame(53, $revoked?->subjectId);
        self::assertSame(7, $revoked?->spaceId);
        self::assertSame(
            ['user' => ['id' => 42, 'name' => 'Service fictif'], 'name' => 'Accès factice'],
            $revoked->data,
        );
        self::assertStringContainsString('Accès factice', NotificationTextRenderer::body($revoked->definition, $revoked->data, false));

        EmitterProbeRecorder::$event = null;
        self::assertFalse($workflow->revokeToken(53));
        self::assertNull(EmitterProbeRecorder::$event);
    }

    private function registerDefinition(Application $app, \Closure $link): void
    {
        $app->getOrAddSharedExtensionsClass(EventDefinitionRegistry::class)->register(
            new EventDefinition(
                id: 'core.user.role.assigned',
                label: 'Rôle attribué',
                description: 'Un rôle est attribué à un compte.',
                notifiable: true,
                title: 'Rôle attribué',
                bodySelf: 'Vous avez attribué le rôle {role.name}.',
                bodyOthers: '{actor.name} a attribué le rôle {role.name}.',
                link: $link,
            ),
        );
    }

    private function inject(Application $app, string $class, object $instance): void
    {
        $classes = (new ReflectionProperty(Application::class, 'sharedExtensionsClasses'))->getValue($app);
        $classes[$class] = $instance;
        (new ReflectionProperty(Application::class, 'sharedExtensionsClasses'))->setValue($app, $classes);
    }

    private function registerProbe(Application $app): void
    {
        $app->getOrAddSharedExtensionsClass(EventListenerRegistry::class)->register(
            new EventListenerDefinition(
                'core.listener.probe',
                ['core.user.role.assigned'],
                EmitterProbeListener::class,
                10,
            ),
        );
    }
}

final class EmitterProbeRecorder
{
    public static ?Event $event = null;
}

final class EmitterProbeListener extends BaseApplicationItem implements IEventListener
{
    public function handle(Event $event): void
    {
        EmitterProbeRecorder::$event = $event;
    }
}
