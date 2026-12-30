<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Helpers;

trait TraitLmsHelpers
{
    protected LmsCatalogueHelper $lmsCatalogueHelper {
        get { return $this->getSharedExtensionsClass(LmsCatalogueHelper::class); }
    }

    protected LmsPublicHelper $lmsPublicHelper {
        get { return $this->getSharedExtensionsClass(LmsPublicHelper::class); }
    }

    protected LmsLessonFormatter $lmsLessonFormatter {
        get { return $this->getSharedExtensionsClass(LmsLessonFormatter::class); }
    }

    protected LmsOrderHelper $lmsOrderHelper {
        get { return $this->getSharedExtensionsClass(LmsOrderHelper::class); }
    }

    protected LmsProgressHelper $lmsProgressHelper {
        get { return $this->getSharedExtensionsClass(LmsProgressHelper::class); }
    }
}
