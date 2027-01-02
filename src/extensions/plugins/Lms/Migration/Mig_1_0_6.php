<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/** Source Markdown facultative des leçons, en plus du HTML final. */
final class Mig_1_0_6 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->executeMultiple(<<<SQL
            ALTER TABLE `lms_lessons`
                ADD COLUMN `content_markdown` JSON NULL DEFAULT NULL AFTER `content`;
            ALTER TABLE `lms_lessons`
                MODIFY COLUMN `content_type` ENUM('rich_text', 'page', 'markdown') NOT NULL DEFAULT 'rich_text';
        SQL);

        return [
            'tables' => ['lms_lessons'],
            'columns' => ['lms_lessons.content_markdown', 'lms_lessons.content_type'],
        ];
    }
}
