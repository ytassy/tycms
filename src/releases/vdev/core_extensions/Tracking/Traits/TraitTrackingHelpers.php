<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Traits;

use YTassy\Tycms\CoreExts\Tracking\GeoIp\GeoIpLookup;
use YTassy\Tycms\CoreExts\Tracking\Helper\TrackingCollector;
use YTassy\Tycms\CoreExts\Tracking\Helper\TrackingConfigHelper;
use YTassy\Tycms\CoreExts\Tracking\Helper\TrackingEventReceiver;
use YTassy\Tycms\CoreExts\Tracking\Helper\TrackingRetention;
use YTassy\Tycms\CoreExts\Tracking\Helper\TrackingSchema;
use YTassy\Tycms\CoreExts\Tracking\MaxMind\MaxMindSettings;
use YTassy\Tycms\CoreExts\Tracking\MaxMind\MaxMindUpdater;

/**
 * Accès typés aux services du suivi d'audience.
 *
 * Les helpers sont partagés par l'application et construits à la demande.
 * Les contrôleurs, workflows et le plugin passent par ces propriétés plutôt
 * que de résoudre eux-mêmes les classes.
 */
trait TraitTrackingHelpers
{
    protected TrackingConfigHelper $trackingConfigHelper {
        get { return $this->getSharedExtensionsClass(TrackingConfigHelper::class); }
    }

    protected TrackingCollector $trackingCollector {
        get { return $this->getSharedExtensionsClass(TrackingCollector::class); }
    }

    protected TrackingEventReceiver $trackingEventReceiver {
        get { return $this->getSharedExtensionsClass(TrackingEventReceiver::class); }
    }

    protected TrackingRetention $trackingRetention {
        get { return $this->getSharedExtensionsClass(TrackingRetention::class); }
    }

    protected GeoIpLookup $trackingGeoIp {
        get { return $this->getSharedExtensionsClass(GeoIpLookup::class); }
    }

    protected TrackingSchema $trackingSchema {
        get { return $this->getSharedExtensionsClass(TrackingSchema::class); }
    }

    protected MaxMindSettings $trackingMaxMindSettings {
        get { return $this->getSharedExtensionsClass(MaxMindSettings::class); }
    }

    protected MaxMindUpdater $trackingMaxMindUpdater {
        get { return $this->getSharedExtensionsClass(MaxMindUpdater::class); }
    }
}
