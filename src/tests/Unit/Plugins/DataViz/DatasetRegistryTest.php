<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\DataViz;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetColumn;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetDefinition;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetRegistry;
use YTassy\Tycms\CoreExts\DataViz\Dataset\IDatasetProvider;
use YTassy\Tycms\Exceptions\TechException;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class DatasetRegistryTest extends FrameworkTestCase
{
    #[Test]
    public function aProviderRegistersQualifiedDatasets(): void
    {
        $registry = new DatasetRegistry($this->createApplication());
        $registry->registerProvider('plg_tracking', $this->provider());

        self::assertCount(1, $registry->all());
        self::assertSame('plg_tracking', $registry->ownerOf('plg_tracking.pageviews'));
        self::assertInstanceOf(DatasetDefinition::class, $registry->find('plg_tracking.pageviews'));
        self::assertNull($registry->find('plg_tracking.unknown'));
    }

    #[Test]
    public function aDuplicateIdentifierIsRefused(): void
    {
        $registry = new DatasetRegistry($this->createApplication());
        $registry->registerProvider('plg_tracking', $this->provider());

        $this->expectException(TechException::class);
        $registry->registerProvider('plg_tracking', $this->provider());
    }

    #[Test]
    public function anInvalidOwnerIsRefused(): void
    {
        $registry = new DatasetRegistry($this->createApplication());

        $this->expectException(TechException::class);
        $registry->registerProvider('tracking', $this->provider());
    }

    private function provider(): IDatasetProvider
    {
        return new class implements IDatasetProvider {
            public function datavizDatasets(): array
            {
                return [
                    new DatasetDefinition(
                        id: 'pageviews',
                        label: 'Pages vues',
                        description: '',
                        sql: 'SELECT space_id, id FROM tracking_pageviews',
                        columns: [
                            new DatasetColumn('space_id', 'Space', DatasetColumn::TYPE_NUMBER),
                            new DatasetColumn('id', 'Identifiant', DatasetColumn::TYPE_NUMBER),
                        ],
                        requiredPermission: 'plg_tracking__VIEW',
                    ),
                ];
            }
        };
    }
}
