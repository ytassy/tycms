<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Event;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\Event\CoreEventDefinitions;
use YTassy\Tycms\CoreExts\Core\Event\Event;
use YTassy\Tycms\CoreExts\Core\Event\EventDefinition;

final class CoreEventDefinitionsTest extends TestCase
{
    #[Test]
    public function userAccountCatalogueContainsTheExpectedTypes(): void
    {
        $definitions = $this->definitions();

        foreach ([
            'core.user.created',
            'core.user.updated',
            'core.user.blocked',
            'core.user.unblocked',
            'core.user.deleted',
            'core.user.password.updated',
            'core.user.password.reset',
            'core.user.sso.linked',
            'core.user.sso.unlinked',
            'core.user.space.joined',
            'core.user.group.assigned',
            'core.user.group.removed',
        ] as $id) {
            self::assertArrayHasKey($id, $definitions, sprintf('Type manquant : %s.', $id));
        }
    }

    #[Test]
    public function personalEventsAreNotifiableWithoutLink(): void
    {
        $definitions = $this->definitions();

        foreach ([
            'core.user.password.updated',
            'core.user.password.reset',
            'core.user.sso.linked',
            'core.user.sso.unlinked',
        ] as $id) {
            $definition = $definitions[$id];
            self::assertTrue($definition->notifiable, $id);
            self::assertNull($definition->link, $id);
        }
    }

    #[Test]
    public function groupEventsAreJournalOnly(): void
    {
        $definitions = $this->definitions();

        foreach (['core.user.group.assigned', 'core.user.group.removed'] as $id) {
            $definition = $definitions[$id];
            self::assertFalse($definition->notifiable, $id);
            self::assertNull($definition->link, $id);
        }
    }

    #[Test]
    public function administrativeEventsExposeTheUsersPageLink(): void
    {
        $definitions = $this->definitions();

        foreach ([
            'core.user.created',
            'core.user.updated',
            'core.user.blocked',
            'core.user.unblocked',
            'core.user.deleted',
        ] as $id) {
            $definition = $definitions[$id];
            self::assertTrue($definition->notifiable, $id);
            self::assertNotNull($definition->link, $id);

            $event = new Event($definition, 1, [], []);
            self::assertSame('/administrator#/users', ($definition->link)($event), $id);
        }
    }

    /** @return array<string, EventDefinition> */
    private function definitions(): array
    {
        $definitions = [];
        foreach (CoreEventDefinitions::all(
            static fn (string $page): ?string => '/administrator#/' . $page,
        ) as $definition) {
            $definitions[$definition->id] = $definition;
        }

        return $definitions;
    }
}
