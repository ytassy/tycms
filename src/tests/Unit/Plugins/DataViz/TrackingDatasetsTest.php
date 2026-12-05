<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\DataViz;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetDefinition;
use YTassy\Tycms\CoreExts\Tracking\Datasets\TrackingDatasets;

final class TrackingDatasetsTest extends TestCase
{
    /** @var list<string> */
    private const FORBIDDEN_COLUMNS = ['session_key', 'ip', 'user_id', 'visitor_id'];

    #[Test]
    public function threeDatasetsAreExposed(): void
    {
        $definitions = TrackingDatasets::definitions();

        self::assertCount(3, $definitions);
        self::assertSame(['pageviews', 'sessions', 'events'], array_map(
            static fn (DatasetDefinition $definition): string => $definition->id,
            $definitions,
        ));
    }

    #[Test]
    public function everyDatasetIsReadableAndSpaceScoped(): void
    {
        foreach (TrackingDatasets::definitions() as $definition) {
            self::assertSame('plg_tracking__VIEW', $definition->requiredPermission);
            self::assertSame(DatasetDefinition::MODE_DETAIL, $definition->mode);
            self::assertTrue($definition->spaceScoped);
        }
    }

    #[Test]
    public function everyDatasetExposesSpaceId(): void
    {
        foreach (TrackingDatasets::definitions() as $definition) {
            $names = array_map(static fn ($column): string => $column->name, $definition->columns);

            self::assertContains('space_id', $names);
        }
    }

    #[Test]
    public function sensitiveColumnsAreNeverExposed(): void
    {
        foreach (TrackingDatasets::definitions() as $definition) {
            $names = array_map(static fn ($column): string => $column->name, $definition->columns);

            foreach (self::FORBIDDEN_COLUMNS as $forbidden) {
                self::assertNotContains($forbidden, $names, $definition->id . ' expose ' . $forbidden);
            }

            $pattern = '/\b(?:' . implode('|', self::FORBIDDEN_COLUMNS) . ')\b/i';
            self::assertDoesNotMatchRegularExpression(
                $pattern,
                $definition->sql,
                $definition->id . ' sélectionne une colonne sensible',
            );
        }
    }
}
