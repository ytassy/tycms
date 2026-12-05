<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\DataViz;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\DataViz\Dashboard\DashboardPublicToken;

final class DashboardPublicTokenTest extends TestCase
{
    #[Test]
    public function aTokenRoundTripsDashboardAndPageClaims(): void
    {
        $service = new DashboardPublicToken('secret-test');
        $token = $service->issue(12, 3, 7);

        self::assertSame(
            ['dashboard_id' => 12, 'space_id' => 3, 'page_id' => 7],
            $service->verify($token),
        );
    }

    #[Test]
    public function aTamperedTokenIsRefused(): void
    {
        $service = new DashboardPublicToken('secret-test');
        $token = $service->issue(12, 3, 7);

        self::assertNull($service->verify($token . 'x'));
        self::assertNull($service->verify('forged.' . explode('.', $token)[1]));
    }

    #[Test]
    public function aTokenSignedWithAnotherSecretIsRefused(): void
    {
        $token = (new DashboardPublicToken('other-secret'))->issue(12, 3, 7);

        self::assertNull((new DashboardPublicToken('secret-test'))->verify($token));
    }
}
