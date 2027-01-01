<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Automation\Mcp\McpLimits;

final class McpLimitsTest extends TestCase
{
    #[Test]
    public function defaultsUseTheMcpProfile(): void
    {
        $limits = McpLimits::fromConfiguration((object) []);

        self::assertSame(131_072, $limits->maxSourceBytes);
        self::assertSame(45.0, $limits->maxRunSeconds);
        self::assertSame(50_000, $limits->maxLoopIterationsPerLoop);
        self::assertSame(200_000, $limits->maxLoopIterations);
        self::assertSame(64, $limits->maxCallDepth);
        self::assertSame(1_000, $limits->maxActionCalls);
        self::assertSame(4_194_304, $limits->maxOutputBytes);
    }

    #[Test]
    public function configuredValuesAreClampedToTheServerMaximums(): void
    {
        $limits = McpLimits::fromConfiguration((object) [
            'mcp_max_source_bytes' => 9_999_999,
            'mcp_max_run_seconds' => 999,
            'mcp_max_output_bytes' => 9_999_999,
            'mcp_max_action_calls' => 9_999_999,
        ]);

        self::assertSame(McpLimits::MAX_SOURCE_BYTES, $limits->maxSourceBytes);
        self::assertSame(McpLimits::MAX_RUN_SECONDS, $limits->maxRunSeconds);
        self::assertSame(McpLimits::MAX_OUTPUT_BYTES, $limits->maxOutputBytes);
        self::assertSame(McpLimits::MAX_ACTION_CALLS, $limits->maxActionCalls);
    }

    #[Test]
    public function invalidValuesFallBackToDefaults(): void
    {
        $limits = McpLimits::fromConfiguration((object) [
            'mcp_max_source_bytes' => -1,
            'mcp_max_run_seconds' => '45',
            'mcp_max_output_bytes' => 0,
        ]);

        self::assertSame(McpLimits::DEFAULT_SOURCE_BYTES, $limits->maxSourceBytes);
        self::assertSame(McpLimits::MAX_RUN_SECONDS, $limits->maxRunSeconds);
        self::assertSame(McpLimits::DEFAULT_OUTPUT_BYTES, $limits->maxOutputBytes);
    }
}
