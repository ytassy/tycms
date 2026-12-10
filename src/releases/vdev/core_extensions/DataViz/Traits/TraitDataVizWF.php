<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Traits;

use YTassy\Tycms\CoreExts\DataViz\WF\WFDataVizChart;
use YTassy\Tycms\CoreExts\DataViz\WF\WFDataVizDashboard;
use YTassy\Tycms\CoreExts\DataViz\WF\WFDataVizDataset;

/**
 * Accès typé au workflow d’édition des datasets.
 */
trait TraitDataVizWF
{
    protected WFDataVizDataset $wfDataVizDataset {
        get { return $this->getSharedExtensionsClass(WFDataVizDataset::class); }
    }

    protected WFDataVizChart $wfDataVizChart {
        get { return $this->getSharedExtensionsClass(WFDataVizChart::class); }
    }

    protected WFDataVizDashboard $wfDataVizDashboard {
        get { return $this->getSharedExtensionsClass(WFDataVizDashboard::class); }
    }
}
