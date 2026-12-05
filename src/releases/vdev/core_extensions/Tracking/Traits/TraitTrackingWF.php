<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Traits;

use YTassy\Tycms\CoreExts\Tracking\WF\WFTracking;

/** Accès typé au workflow d'administration du suivi. */
trait TraitTrackingWF
{
    protected WFTracking $wfTracking {
        get { return $this->getSharedExtensionsClass(WFTracking::class); }
    }
}
