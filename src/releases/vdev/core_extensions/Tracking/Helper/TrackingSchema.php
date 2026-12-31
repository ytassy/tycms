<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Helper;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;

/**
 * Présence du schéma de suivi.
 *
 * Sert au CRON, à l'administration et au beacon. Les résultats sont mémorisés
 * par requête pour éviter de répéter information_schema.
 */
final class TrackingSchema extends BaseHelper
{
    private ?bool $beaconRateReady = null;

    public function tablesExist(): bool
    {
        $row = $this->db->selectOneOrNull(<<<SQL
            SELECT COUNT(*) AS total
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name IN ('tracking_sessions', 'tracking_pageviews', 'tracking_events')
              AND table_type = 'BASE TABLE'
            SQL);

        return $row !== null && (int) $row->total === 3;
    }

    /** Les colonnes de la migration 1.0.1 sont présentes. */
    public function beaconRateReady(): bool
    {
        if ($this->beaconRateReady !== null) {
            return $this->beaconRateReady;
        }

        $row = $this->db->selectOneOrNull(
            "SELECT COUNT(*) AS total FROM information_schema.columns
             WHERE table_schema = DATABASE()
               AND table_name = 'tracking_sessions'
               AND column_name IN ('beacon_count', 'beacon_window_start')",
        );

        return $this->beaconRateReady = $row !== null && (int) $row->total === 2;
    }
}
