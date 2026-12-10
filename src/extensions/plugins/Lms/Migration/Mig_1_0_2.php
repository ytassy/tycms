<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Rôle facultatif par topic et par leçon.
 *
 * La conception initiale remplaçait les niveaux d'accès Joomla par le seul
 * rôle de la publication du cours. Ce rôle ne permet pas de réserver quelques
 * leçons dans un cours ouvert : chaque topic et chaque leçon portent donc leur
 * propre rôle facultatif, vérifié dans le Space propriétaire du cours.
 */
final class Mig_1_0_2 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->executeMultiple(<<<SQL
            ALTER TABLE `lms_topics`
                ADD COLUMN `access_role_id` bigint unsigned NULL DEFAULT NULL AFTER `published`,
                ADD KEY `idx_lms_topics_access_role` (`access_role_id`),
                ADD CONSTRAINT `fk_lms_topics_access_role` FOREIGN KEY (`access_role_id`) REFERENCES `acl_roles` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT;

            ALTER TABLE `lms_lessons`
                ADD COLUMN `access_role_id` bigint unsigned NULL DEFAULT NULL AFTER `lesson_type`,
                ADD KEY `idx_lms_lessons_access_role` (`access_role_id`),
                ADD CONSTRAINT `fk_lms_lessons_access_role` FOREIGN KEY (`access_role_id`) REFERENCES `acl_roles` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT;
        SQL);

        return [
            'tables' => ['lms_topics', 'lms_lessons'],
            'columns' => ['lms_topics.access_role_id', 'lms_lessons.access_role_id'],
        ];
    }
}
