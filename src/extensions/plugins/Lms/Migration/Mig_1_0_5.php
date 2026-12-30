<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/** Corbeille des entités LMS, sans suppression physique immédiate. */
final class Mig_1_0_5 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->executeMultiple(<<<SQL
            ALTER TABLE `lms_categories` ADD COLUMN `deleted_at` datetime NULL DEFAULT NULL AFTER `published`;
            ALTER TABLE `lms_courses` ADD COLUMN `deleted_at` datetime NULL DEFAULT NULL AFTER `published`;
            ALTER TABLE `lms_topics` ADD COLUMN `deleted_at` datetime NULL DEFAULT NULL AFTER `published`;
            ALTER TABLE `lms_lessons` ADD COLUMN `deleted_at` datetime NULL DEFAULT NULL AFTER `published`;
        SQL);

        return [
            'tables' => ['lms_categories', 'lms_courses', 'lms_topics', 'lms_lessons'],
            'columns' => [
                'lms_categories.deleted_at',
                'lms_courses.deleted_at',
                'lms_topics.deleted_at',
                'lms_lessons.deleted_at',
            ],
        ];
    }
}
