<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\DataViz;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Roles;
use YTassy\Tycms\CoreExts\DataViz\Dashboard\Dashboard;

/**
 * Contrat public d’un dashboard : publication et audience.
 */
final class DashboardTest extends TestCase
{
    #[Test]
    public function onlyThePublishedStatusOpensThePublicDisplay(): void
    {
        self::assertTrue($this->dashboard(Dashboard::STATUS_PUBLISHED)->isPublished());
        self::assertFalse($this->dashboard(Dashboard::STATUS_UNPUBLISHED)->isPublished());
        self::assertFalse($this->dashboard(Dashboard::STATUS_ARCHIVED)->isPublished());
        self::assertFalse($this->dashboard(Dashboard::STATUS_TRASHED)->isPublished());
    }

    #[Test]
    #[Group('SEC-066')]
    public function aDashboardWithoutRoleOrWithTheGuestRoleIsPublic(): void
    {
        self::assertTrue($this->dashboard(Dashboard::STATUS_PUBLISHED, null)->isPublic());
        self::assertTrue($this->dashboard(Dashboard::STATUS_PUBLISHED, Roles::ROLE_GEST)->isPublic());
        self::assertFalse($this->dashboard(Dashboard::STATUS_PUBLISHED, Roles::ROLE_MEMBER)->isPublic());
    }

    private function dashboard(int $status, ?int $roleId = Roles::ROLE_MEMBER): Dashboard
    {
        return new Dashboard(
            id: 1,
            spaceId: 1,
            title: 'Dashboard',
            description: '',
            config: [],
            requiredRoleId: $roleId,
            status: $status,
        );
    }
}
