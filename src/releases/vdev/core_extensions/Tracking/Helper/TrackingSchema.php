<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Helper;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;

/**
 * Présence du schéma de suivi.
 *
 * Sert aux opérations d'administration et au CRON, jamais au chemin d'une page
 * publique : une requête information_schema par page vue serait inutile.
 */
final class TrackingSchema extends BaseHelper
{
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
}
