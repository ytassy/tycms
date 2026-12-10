<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Publication des tableaux de bord.
 *
 * Le statut suit les mêmes valeurs que les pages et les entrées de menu. Les
 * dashboards existants restent publiés pour ne pas changer leur visibilité
 * déjà décidée ; les nouveaux partent en non-publié depuis le workflow.
 */
final class Mig_1_0_1 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        // Conserver la publication des dashboards existants.
        $this->db->execute(
            'ALTER TABLE dataviz_dashboards
                ADD COLUMN status TINYINT NOT NULL DEFAULT 1
                    COMMENT "1=publié, 0=non publié, -1=archivé, -2=corbeille"',
        );

        // La liste et les choix de page filtrent presque toujours sur les
        // dashboards publiés d'un Space.
        $this->db->execute(
            'ALTER TABLE dataviz_dashboards
                ADD KEY idx_dataviz_dashboards_space_status (space_id, status)',
        );

        return ['tables' => ['dataviz_dashboards'], 'columns' => ['status']];
    }
}
