<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Traits;

use YTassy\Tycms\CoreExts\DataViz\Chart\ChartQueryEngine;
use YTassy\Tycms\CoreExts\DataViz\Chart\ChartRepository;
use YTassy\Tycms\CoreExts\DataViz\Dashboard\DashboardRepository;
use YTassy\Tycms\CoreExts\DataViz\Dataset\SqlDatasetRepository;
use YTassy\Tycms\CoreExts\DataViz\Query\DatasetQueryEngine;
use YTassy\Tycms\CoreExts\DataViz\Query\ReadOnlyQueryRunner;
use YTassy\Tycms\CoreExts\DataViz\Query\SqlAccessToken;

/**
 * Accès typés aux services de Dataviz.
 *
 * Les workflows et les contrôleurs passent par ces propriétés plutôt que de
 * résoudre eux-mêmes les classes. Le registre des datasets reste porté par le
 * plugin, car il est construit au chargement des extensions.
 */
trait TraitDataVizHelpers
{
    protected SqlDatasetRepository $datavizSqlDatasetRepository {
        get { return $this->getSharedExtensionsClass(SqlDatasetRepository::class); }
    }

    protected ReadOnlyQueryRunner $datavizReadOnlyQueryRunner {
        get { return $this->getSharedExtensionsClass(ReadOnlyQueryRunner::class); }
    }

    protected SqlAccessToken $datavizSqlAccessToken {
        get { return $this->getSharedExtensionsClass(SqlAccessToken::class); }
    }

    protected DatasetQueryEngine $datavizEngine {
        get { return $this->getSharedExtensionsClass(DatasetQueryEngine::class); }
    }

    protected ChartRepository $datavizChartRepository {
        get { return $this->getSharedExtensionsClass(ChartRepository::class); }
    }

    protected ChartQueryEngine $datavizChartEngine {
        get { return $this->getSharedExtensionsClass(ChartQueryEngine::class); }
    }

    protected DashboardRepository $datavizDashboardRepository {
        get { return $this->getSharedExtensionsClass(DashboardRepository::class); }
    }
}
