<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\DataViz;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetColumn;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetDefinition;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetParameter;
use YTassy\Tycms\Exceptions\TechException;

final class DatasetDefinitionTest extends TestCase
{
    #[Test]
    public function aValidDefinitionIsAccepted(): void
    {
        $definition = $this->definition();

        self::assertSame('pageviews', $definition->id);
        self::assertSame(DatasetDefinition::MODE_DETAIL, $definition->mode);
        self::assertTrue($definition->spaceScoped);
        self::assertSame('plg_tracking__VIEW', $definition->requiredPermission);
    }

    #[Test]
    public function anInvalidIdentifierIsRefused(): void
    {
        $this->expectException(TechException::class);
        $this->definition('Tracking.Pageviews');
    }

    #[Test]
    public function aSpaceScopedDatasetMustExposeSpaceId(): void
    {
        $this->expectException(TechException::class);
        new DatasetDefinition(
            id: 'pageviews',
            label: 'Pages vues',
            description: '',
            sql: 'SELECT id FROM tracking_pageviews',
            columns: [new DatasetColumn('id', 'Identifiant', DatasetColumn::TYPE_NUMBER)],
        );
    }

    #[Test]
    public function anAggregateDatasetCannotBeSpaceScoped(): void
    {
        $this->expectException(TechException::class);
        new DatasetDefinition(
            id: 'daily',
            label: 'Visites par jour',
            description: '',
            sql: 'SELECT space_id, DATE(visited_at) AS day, COUNT(*) AS total FROM tracking_pageviews GROUP BY space_id, day',
            columns: [
                new DatasetColumn('space_id', 'Space', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('day', 'Jour', DatasetColumn::TYPE_DATE),
                new DatasetColumn('total', 'Total', DatasetColumn::TYPE_NUMBER),
            ],
            mode: DatasetDefinition::MODE_AGGREGATE,
            spaceScoped: true,
        );
    }

    #[Test]
    public function duplicateColumnNamesAreRefused(): void
    {
        $this->expectException(TechException::class);
        $this->definition(columns: [
            new DatasetColumn('space_id', 'Space', DatasetColumn::TYPE_NUMBER),
            new DatasetColumn('space_id', 'Space bis', DatasetColumn::TYPE_NUMBER),
        ]);
    }

    #[Test]
    public function anInvalidPermissionIsRefused(): void
    {
        $this->expectException(TechException::class);
        $this->definition(requiredPermission: 'tracking__VIEW');
    }

    #[Test]
    public function declaredParametersMustMatchTheSqlPlaceholders(): void
    {
        $definition = $this->definition(
            sql: 'SELECT space_id, id FROM tracking_pageviews WHERE id = {{pageview_id}}',
            parameters: [
                new DatasetParameter('pageview_id', 'Page vue', DatasetParameter::TYPE_NUMBER),
            ],
        );

        self::assertCount(1, $definition->parameters);
    }

    #[Test]
    public function anUndeclaredPlaceholderIsRefused(): void
    {
        $this->expectException(TechException::class);
        $this->definition(
            sql: 'SELECT space_id, id FROM tracking_pageviews WHERE id = {{pageview_id}}',
        );
    }

    #[Test]
    public function duplicateParametersAreRefused(): void
    {
        $this->expectException(TechException::class);
        $this->definition(
            sql: 'SELECT space_id, id FROM tracking_pageviews WHERE id = {{pageview_id}}',
            parameters: [
                new DatasetParameter('pageview_id', 'Page vue', DatasetParameter::TYPE_NUMBER),
                new DatasetParameter('pageview_id', 'Page vue bis', DatasetParameter::TYPE_NUMBER),
            ],
        );
    }

    #[Test]
    public function theRowLimitIsBounded(): void
    {
        foreach ([0, 10001] as $maxRows) {
            try {
                $this->definition(maxRows: $maxRows);
                self::fail('Limite acceptée : ' . $maxRows);
            } catch (TechException) {
                self::assertTrue(true);
            }
        }
    }

    /** @param list<DatasetColumn>|null $columns */
    /** @param list<DatasetColumn>|null $columns @param list<DatasetParameter> $parameters */
    private function definition(
        string $id = 'pageviews',
        ?array $columns = null,
        string $sql = 'SELECT space_id, id FROM tracking_pageviews',
        array $parameters = [],
        ?string $requiredPermission = 'plg_tracking__VIEW',
        int $maxRows = 5000,
    ): DatasetDefinition {
        return new DatasetDefinition(
            id: $id,
            label: 'Pages vues',
            description: 'Test',
            sql: $sql,
            columns: $columns ?? [
                new DatasetColumn('space_id', 'Space', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('id', 'Identifiant', DatasetColumn::TYPE_NUMBER),
            ],
            parameters: $parameters,
            requiredPermission: $requiredPermission,
            maxRows: $maxRows,
        );
    }
}
