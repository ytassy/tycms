<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Event;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\Event\CoreEventDefinitions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\Event;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventDefinition;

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
    public function everyEventHasAPreferencesGroup(): void
    {
        $definitions = $this->definitions();

        foreach ($definitions as $id => $definition) {
            self::assertNotNull($definition->uiPreferencesGroup, $id);
            self::assertNotSame('', $definition->uiPreferencesGroup, $id);
        }
    }

    #[Test]
    public function notifiableEventsUseKnownPreferenceGroups(): void
    {
        $definitions = $this->definitions();
        $known = [
            'Comptes utilisateurs',
            'Attributions et adhésions',
            'Groupes et rôles',
            'Espaces',
            'Pages',
            'Menus et navigation',
            'E-mails',
            'Sécurité',
            'Journal technique',
        ];

        foreach ($definitions as $id => $definition) {
            if (!$definition->notifiable) {
                continue;
            }

            self::assertContains($definition->uiPreferencesGroup, $known, $id);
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
    public function userGroupMembershipEventsAreJournalOnly(): void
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

    #[Test]
    public function groupAndRoleCatalogueContainsTheExpectedTypes(): void
    {
        $definitions = $this->definitions();

        foreach ([
            'core.group.created',
            'core.group.updated',
            'core.group.roles.changed',
            'core.group.deleted',
            'core.role.created',
            'core.role.updated',
            'core.role.permissions.changed',
            'core.role.deleted',
        ] as $id) {
            self::assertArrayHasKey($id, $definitions, sprintf('Type manquant : %s.', $id));
        }
    }

    #[Test]
    public function pageCatalogueContainsTheExpectedTypes(): void
    {
        $definitions = $this->definitions();

        foreach ([
            'core.page.created',
            'core.page.updated',
            'core.page.published',
            'core.page.unpublished',
            'core.page.archived',
            'core.page.trashed',
            'core.page.restored',
            'core.page.deleted',
        ] as $id) {
            self::assertArrayHasKey($id, $definitions, sprintf('Type manquant : %s.', $id));
        }
    }

    #[Test]
    public function menuCatalogueContainsTheExpectedTypes(): void
    {
        $definitions = $this->definitions();

        foreach ([
            'core.menu.created',
            'core.menu.updated',
            'core.menu.deleted',
            'core.menu.item.created',
            'core.menu.item.updated',
            'core.menu.item.status.changed',
            'core.menu.item.deleted',
            'core.space.navigation.updated',
        ] as $id) {
            self::assertArrayHasKey($id, $definitions, sprintf('Type manquant : %s.', $id));
        }
    }

    #[Test]
    public function spaceEmailAndSecurityCatalogueContainsTheExpectedTypes(): void
    {
        $definitions = $this->definitions();

        foreach ([
            'core.space.created',
            'core.space.updated',
            'core.space.languages.updated',
            'core.space.deleted',
            'core.email_template.created',
            'core.email_template.saved',
            'core.email_template.deleted',
            'core.sso.provider.created',
            'core.sso.provider.updated',
            'core.sso.provider.deleted',
            'core.service_account.created',
            'core.service_account.deleted',
            'core.api_token.created',
            'core.api_token.revoked',
        ] as $id) {
            self::assertArrayHasKey($id, $definitions, sprintf('Type manquant : %s.', $id));
        }
    }

    #[Test]
    public function technicalJournalCatalogueContainsTheExpectedTypes(): void
    {
        $definitions = $this->definitions();

        foreach ([
            'core.translation.changed',
            'core.ai.provider.created',
            'core.ai.provider.updated',
            'core.ai.provider.deleted',
            'core.ai.models.updated',
            'core.extension.config.updated',
            'core.account.updated',
            'core.account.integration.connected',
            'core.account.integration.disconnected',
        ] as $id) {
            self::assertArrayHasKey($id, $definitions, sprintf('Type manquant : %s.', $id));
        }
    }

    #[Test]
    public function journalOnlyEventsDoNotNotify(): void
    {
        $definitions = $this->definitions();

        foreach ([
            'core.page.updated',
            'core.page.archived',
            'core.menu.item.created',
            'core.menu.item.updated',
            'core.space.languages.updated',
            'core.email_template.saved',
            'core.translation.changed',
            'core.ai.provider.created',
            'core.ai.provider.updated',
            'core.ai.provider.deleted',
            'core.ai.models.updated',
            'core.extension.config.updated',
            'core.account.updated',
            'core.account.integration.connected',
            'core.account.integration.disconnected',
        ] as $id) {
            $definition = $definitions[$id];
            self::assertFalse($definition->notifiable, $id);
            self::assertNull($definition->link, $id);
        }
    }

    #[Test]
    public function directoryEventsExposeTheirExpectedPageLink(): void
    {
        $expected = [
            'core.group.created' => '/administrator#/user_groups',
            'core.group.updated' => '/administrator#/user_groups',
            'core.group.roles.changed' => '/administrator#/user_groups',
            'core.group.deleted' => '/administrator#/user_groups',
            'core.role.created' => '/administrator#/roles',
            'core.role.updated' => '/administrator#/roles',
            'core.role.permissions.changed' => '/administrator#/roles',
            'core.role.deleted' => '/administrator#/roles',
            'core.page.created' => '/administrator#/pages',
            'core.page.published' => '/administrator#/pages',
            'core.page.unpublished' => '/administrator#/pages',
            'core.page.trashed' => '/administrator#/pages',
            'core.page.restored' => '/administrator#/pages',
            'core.page.deleted' => '/administrator#/pages',
            'core.menu.created' => '/administrator#/menus',
            'core.menu.updated' => '/administrator#/menus',
            'core.menu.deleted' => '/administrator#/menus',
            'core.menu.item.status.changed' => '/administrator#/menus',
            'core.menu.item.deleted' => '/administrator#/menus',
            'core.space.navigation.updated' => '/administrator#/spaces',
            'core.space.created' => '/administrator#/spaces',
            'core.space.updated' => '/administrator#/spaces',
            'core.space.deleted' => '/administrator#/spaces',
            'core.email_template.created' => '/administrator#/email_templates',
            'core.email_template.deleted' => '/administrator#/email_templates',
            'core.sso.provider.created' => '/administrator#/sso_providers',
            'core.sso.provider.updated' => '/administrator#/sso_providers',
            'core.sso.provider.deleted' => '/administrator#/sso_providers',
            'core.service_account.created' => '/administrator#/service_accounts',
            'core.service_account.deleted' => '/administrator#/service_accounts',
            'core.api_token.created' => '/administrator#/service_accounts',
            'core.api_token.revoked' => '/administrator#/service_accounts',
        ];

        $definitions = $this->definitions();
        foreach ($expected as $id => $link) {
            $definition = $definitions[$id];
            self::assertTrue($definition->notifiable, $id);
            self::assertNotNull($definition->link, $id);

            $event = new Event($definition, 1, [], []);
            self::assertSame($link, ($definition->link)($event), $id);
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
