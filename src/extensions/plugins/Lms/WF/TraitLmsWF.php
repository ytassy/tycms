<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\WF;

trait TraitLmsWF
{
    protected WFLmsCatalogue $wfLmsCatalogue {
        get { return $this->getSharedExtensionsClass(WFLmsCatalogue::class); }
    }

    protected WFLmsPublic $wfLmsPublic {
        get { return $this->getSharedExtensionsClass(WFLmsPublic::class); }
    }

    protected WFLmsOrders $wfLmsOrders {
        get { return $this->getSharedExtensionsClass(WFLmsOrders::class); }
    }

    protected WFLmsLessonProgress $wfLmsLessonProgress {
        get { return $this->getSharedExtensionsClass(WFLmsLessonProgress::class); }
    }
}
