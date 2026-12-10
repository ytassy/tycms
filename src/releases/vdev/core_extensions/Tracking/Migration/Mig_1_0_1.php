<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Compteur de beacons par session.
 *
 * La limite globale protège l'endpoint public : les événements stockés avaient
 * déjà leur propre plafond, mais les beacons de temps et de scroll pouvaient
 * être rejoués sans limite. La fenêtre est d'une minute.
 */
final class Mig_1_0_1 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->addColumn(
            'beacon_count',
            'smallint unsigned NOT NULL DEFAULT 0 AFTER `duration_sec`',
        );
        $this->addColumn(
            'beacon_window_start',
            'datetime NULL DEFAULT NULL AFTER `beacon_count`',
        );

        return [];
    }

    private function addColumn(string $column, string $definition): void
    {
        $exists = $this->db->selectOneOrNull(
            "SELECT 1 AS present FROM information_schema.columns
             WHERE table_schema = DATABASE()
               AND table_name = 'tracking_sessions'
               AND column_name = %
             LIMIT 1",
            [$column],
        );

        if ($exists === null) {
            $this->db->execute(
                'ALTER TABLE `tracking_sessions` ADD COLUMN `' . $column . '` ' . $definition,
            );
        }
    }
}
