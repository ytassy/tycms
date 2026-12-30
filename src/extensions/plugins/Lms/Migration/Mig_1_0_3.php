<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Prérequis portés par le cours et messages d'acceptation par catégorie.
 *
 * Le cours conserve sa propre liste de leçons à accepter, comme l'ancien
 * composant Joomla ; l'affichage fusionne ensuite cours et leçon. Les messages
 * du portail d'acceptation deviennent des réglages de catégorie.
 */
final class Mig_1_0_3 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->executeMultiple(<<<SQL
            ALTER TABLE `lms_courses`
                ADD COLUMN `required_lesson_ids` json NULL DEFAULT NULL AFTER `ordering`;

            ALTER TABLE `lms_categories`
                ADD COLUMN `acceptance_message` json NULL DEFAULT NULL AFTER `description`,
                ADD COLUMN `acceptance_lesson_template` json NULL DEFAULT NULL AFTER `acceptance_message`;
        SQL);

        return [
            'tables' => ['lms_courses', 'lms_categories'],
            'columns' => [
                'lms_courses.required_lesson_ids',
                'lms_categories.acceptance_message',
                'lms_categories.acceptance_lesson_template',
            ],
        ];
    }
}
