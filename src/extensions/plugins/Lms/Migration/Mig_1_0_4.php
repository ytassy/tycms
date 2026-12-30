<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/** Note interne des leçons, reprise de l'ancien champ Joomla `keep_note`. */
final class Mig_1_0_4 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->execute(
            'ALTER TABLE `lms_lessons` ADD COLUMN `keep_note` longtext NULL DEFAULT NULL AFTER `content`',
        );

        return ['tables' => ['lms_lessons'], 'columns' => ['lms_lessons.keep_note']];
    }
}
