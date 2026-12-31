<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Version du langage portée par chaque version de scénario.
 *
 * Les anciennes colonnes de schéma et de grammaire n’étaient que des
 * métadonnées internes jamais relues. La version du langage les remplace :
 * elle sélectionne le parser, le validateur, l’interpréteur et le catalogue
 * d’actions. Les scénarios existants sont repris en V2, la version courante.
 */
final class Mig_1_0_3 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        if (!$this->columnExists('language_version')) {
            $this->db->execute(
                'ALTER TABLE `automation_versions`
                 ADD COLUMN `language_version` int unsigned NOT NULL DEFAULT 2 AFTER `ast`',
            );
        }

        // Les scénarios créés avant l'introduction du versionnement sont en V2.
        $this->db->execute(
            'UPDATE `automation_versions` SET `language_version` = 2 WHERE `language_version` < 2',
        );

        foreach (['schema_version', 'grammar_version'] as $column) {
            if ($this->columnExists($column)) {
                $this->db->execute('ALTER TABLE `automation_versions` DROP COLUMN `' . $column . '`');
            }
        }

        return ['language_version'];
    }

    private function columnExists(string $column): bool
    {
        return $this->db->selectOneOrNull(
            "SELECT 1 AS present FROM information_schema.columns
             WHERE table_schema = DATABASE()
               AND table_name = 'automation_versions'
               AND column_name = %
             LIMIT 1",
            [$column],
        ) !== null;
    }
}
