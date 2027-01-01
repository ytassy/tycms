<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Extensions;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Extensions\ExtensionCompatibility;

final class ExtensionCompatibilityTest extends TestCase
{
    #[Test]
    public function availabilityReasonNamesTheFailingBound(): void
    {
        $metadata = [
            'api_version' => 1,
            'cms_min' => '1.1.3',
            'cms_max_exclusive' => '1.2.0',
            'php_min' => '8.4.1',
            'php_max_exclusive' => '8.6.0',
        ];

        self::assertNull(ExtensionCompatibility::unavailabilityReason($metadata, '1.1.3', '8.4.1'));
        self::assertNull(ExtensionCompatibility::unavailabilityReason($metadata, 'dev', '8.4.1'));
        self::assertStringContainsString(
            'TyCMS >= 1.1.3 et < 1.2.0',
            ExtensionCompatibility::unavailabilityReason($metadata, '1.2.0', '8.4.1'),
        );
        self::assertStringContainsString(
            'PHP >= 8.4.1 et < 8.6.0',
            ExtensionCompatibility::unavailabilityReason($metadata, '1.1.3', '8.6.0'),
        );
        self::assertStringContainsString(
            'API V2',
            ExtensionCompatibility::unavailabilityReason(
                array_replace($metadata, ['api_version' => 2]),
                '1.1.3',
                '8.4.1',
            ),
        );
        self::assertStringContainsString(
            'sont V2, V3',
            ExtensionCompatibility::unavailabilityReason($metadata, '1.1.3', '8.4.1', [2, 3]),
        );
    }
}
