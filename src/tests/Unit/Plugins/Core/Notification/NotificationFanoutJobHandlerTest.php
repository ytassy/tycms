<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Notification;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\Event;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventDefinition;
use YTassy\Tycms\CoreExts\Core\Notification\NotificationFanoutJobHandler;
use YTassy\Tycms\Exceptions\TechException;

/**
 * Contrat du payload de fan-out.
 *
 * Le payload ne porte que des références : identifiant de journal, Space, type,
 * chemin figé et audience résolue. Les textes et les données métier complètes
 * restent dans `event_log`.
 */
final class NotificationFanoutJobHandlerTest extends TestCase
{
    #[Test]
    public function payloadCarriesOnlyReferences(): void
    {
        $event = $this->event();
        $event->logId = 123;
        $event->setUrlPath('/administrator#/user_assignments');

        $request = NotificationFanoutJobHandler::create($event);

        self::assertSame('core.notification_fanout', $request->type);
        self::assertSame([
            'event_id' => 123,
            'space_id' => 4,
            'event_type' => 'core.test.role_assigned',
            'url_path' => '/administrator#/user_assignments',
            'recipient_user_ids' => [5, 8, 12],
        ], $request->payload);
        self::assertSame(4, $request->options['space_id']);
        self::assertSame('notification_fanout:123', $request->options['dedup_key']);
        self::assertArrayNotHasKey('title', $request->payload);
        self::assertArrayNotHasKey('body', $request->payload);
    }

    #[Test]
    public function payloadCarriesNullUrlPathWhenEventHasNoLink(): void
    {
        $event = $this->event();
        $event->logId = 123;

        $request = NotificationFanoutJobHandler::create($event);

        self::assertNull($request->payload['url_path']);
    }

    #[Test]
    public function eventMustBeJournalisedBeforeFanout(): void
    {
        $this->expectException(TechException::class);

        NotificationFanoutJobHandler::create($this->event());
    }

    private function event(): Event
    {
        $definition = new EventDefinition(
            id: 'core.test.role_assigned',
            label: 'Rôle attribué',
            description: 'Un rôle est attribué à un compte.',
            notifiable: true,
            title: 'Rôle attribué',
            bodySelf: 'Vous avez attribué {role.name} à {user.name}.',
            bodyOthers: '{actor.name} a attribué {role.name} à {user.name}.',
            link: static fn (Event $event): ?string => '/administrator#/user_assignments',
        );

        return new Event(
            definition: $definition,
            spaceId: 4,
            data: ['user' => ['id' => 12, 'name' => 'Camille'], 'role' => ['id' => 4, 'name' => 'Rédacteur']],
            recipientUserIds: [5, 8, 12],
            actorId: 1,
        );
    }
}
