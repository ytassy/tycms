<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Migration;

use Override;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Roles;
use YTassy\Tycms\Extensions\BaseMigrationVersion;
use YTassy\Tycms\Plugins\Lms\Permissions;

/**
 * Socle de données du LMS.
 *
 * Le Space propriétaire porte les droits. Les publications permettent de
 * présenter un cours dans d'autres Spaces avec une catégorie et un rôle
 * propres. Les leçons gardent un contenu riche en V1 ; `page_id` et
 * `content_type` préparent l'option Page sans l'activer.
 */
final class Mig_1_0_0 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        $this->db->executeMultiple(<<<SQL
            CREATE TABLE IF NOT EXISTS `lms_categories` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `space_id` bigint unsigned NOT NULL,
                `parent_id` bigint unsigned NULL DEFAULT NULL,
                `title` json NOT NULL,
                `description` json NULL DEFAULT NULL,
                `slug` varchar(191) NULL DEFAULT NULL,
                `published` tinyint(1) NOT NULL DEFAULT 1,
                `ordering` int NOT NULL DEFAULT 0,
                `breadcrumb_menu_item_id` bigint unsigned NULL DEFAULT NULL,
                `breadcrumb_show_course` tinyint(1) NOT NULL DEFAULT 1,
                `breadcrumb_show_topic` tinyint(1) NOT NULL DEFAULT 0,
                `breadcrumb_show_lesson` tinyint(1) NOT NULL DEFAULT 1,
                `legacy_id` bigint unsigned NULL DEFAULT NULL,
                `created_by` bigint unsigned NOT NULL DEFAULT 0,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `modified_by` bigint unsigned NOT NULL DEFAULT 0,
                `modified` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_lms_categories_legacy` (`legacy_id`),
                KEY `idx_lms_categories_space_parent_order` (`space_id`, `parent_id`, `ordering`),
                KEY `idx_lms_categories_space_published` (`space_id`, `published`),
                KEY `idx_lms_categories_breadcrumb_menu` (`breadcrumb_menu_item_id`),
                CONSTRAINT `fk_lms_categories_space` FOREIGN KEY (`space_id`) REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_lms_categories_parent` FOREIGN KEY (`parent_id`) REFERENCES `lms_categories` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
                CONSTRAINT `fk_lms_categories_breadcrumb_menu` FOREIGN KEY (`breadcrumb_menu_item_id`) REFERENCES `menu_items` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `lms_courses` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `space_id` bigint unsigned NOT NULL,
                `title` json NOT NULL,
                `slug` varchar(191) NOT NULL,
                `short_description` json NULL DEFAULT NULL,
                `description` json NULL DEFAULT NULL,
                `image` varchar(500) NULL DEFAULT NULL,
                `video_url` varchar(500) NULL DEFAULT NULL,
                `price` decimal(10,2) NOT NULL DEFAULT 0.00,
                `sale_price` decimal(10,2) NULL DEFAULT NULL,
                `currency` char(3) NOT NULL DEFAULT 'EUR',
                `featured` tinyint(1) NOT NULL DEFAULT 0,
                `published` tinyint(1) NOT NULL DEFAULT 1,
                `ordering` int NOT NULL DEFAULT 0,
                `legacy_id` bigint unsigned NULL DEFAULT NULL,
                `created_by` bigint unsigned NOT NULL DEFAULT 0,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `modified_by` bigint unsigned NOT NULL DEFAULT 0,
                `modified` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_lms_courses_space_slug` (`space_id`, `slug`),
                UNIQUE KEY `uq_lms_courses_legacy` (`legacy_id`),
                KEY `idx_lms_courses_space_published_order` (`space_id`, `published`, `ordering`),
                CONSTRAINT `fk_lms_courses_space` FOREIGN KEY (`space_id`) REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `lms_course_publications` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `course_id` bigint unsigned NOT NULL,
                `space_id` bigint unsigned NOT NULL,
                `category_id` bigint unsigned NOT NULL,
                `access_role_id` bigint unsigned NULL DEFAULT NULL,
                `ordering` int NOT NULL DEFAULT 0,
                `legacy_category_id` bigint unsigned NULL DEFAULT NULL,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `modified` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_lms_course_publications_course_space` (`course_id`, `space_id`),
                KEY `idx_lms_course_publications_space_category_order` (`space_id`, `category_id`, `ordering`),
                KEY `idx_lms_course_publications_category` (`category_id`),
                KEY `idx_lms_course_publications_access_role` (`access_role_id`),
                CONSTRAINT `fk_lms_course_publications_course` FOREIGN KEY (`course_id`) REFERENCES `lms_courses` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_lms_course_publications_space` FOREIGN KEY (`space_id`) REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_lms_course_publications_category` FOREIGN KEY (`category_id`) REFERENCES `lms_categories` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
                CONSTRAINT `fk_lms_course_publications_access_role` FOREIGN KEY (`access_role_id`) REFERENCES `acl_roles` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `lms_topics` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `course_id` bigint unsigned NOT NULL,
                `title` json NOT NULL,
                `description` json NULL DEFAULT NULL,
                `published` tinyint(1) NOT NULL DEFAULT 1,
                `ordering` int NOT NULL DEFAULT 0,
                `legacy_id` bigint unsigned NULL DEFAULT NULL,
                `created_by` bigint unsigned NOT NULL DEFAULT 0,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `modified_by` bigint unsigned NOT NULL DEFAULT 0,
                `modified` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_lms_topics_legacy` (`legacy_id`),
                KEY `idx_lms_topics_course_order` (`course_id`, `ordering`),
                CONSTRAINT `fk_lms_topics_course` FOREIGN KEY (`course_id`) REFERENCES `lms_courses` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `lms_lessons` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `course_id` bigint unsigned NOT NULL,
                `topic_id` bigint unsigned NOT NULL,
                `title` json NOT NULL,
                `slug` varchar(191) NOT NULL,
                `content_type` enum('rich_text','page') NOT NULL DEFAULT 'rich_text',
                `content` json NULL DEFAULT NULL,
                `page_id` bigint unsigned NULL DEFAULT NULL,
                `video_url` varchar(500) NULL DEFAULT NULL,
                `lesson_type` enum('free','paid') NOT NULL DEFAULT 'free',
                `required_lesson_ids` json NULL DEFAULT NULL,
                `in_all_lessons` tinyint(1) NOT NULL DEFAULT 1,
                `published` tinyint(1) NOT NULL DEFAULT 1,
                `ordering` int NOT NULL DEFAULT 0,
                `legacy_id` bigint unsigned NULL DEFAULT NULL,
                `created_by` bigint unsigned NOT NULL DEFAULT 0,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `modified_by` bigint unsigned NOT NULL DEFAULT 0,
                `modified` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_lms_lessons_course_slug` (`course_id`, `slug`),
                UNIQUE KEY `uq_lms_lessons_legacy` (`legacy_id`),
                KEY `idx_lms_lessons_course_topic_order` (`course_id`, `topic_id`, `ordering`),
                KEY `idx_lms_lessons_course_published_order` (`course_id`, `published`, `ordering`),
                KEY `idx_lms_lessons_page` (`page_id`),
                CONSTRAINT `fk_lms_lessons_course` FOREIGN KEY (`course_id`) REFERENCES `lms_courses` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_lms_lessons_topic` FOREIGN KEY (`topic_id`) REFERENCES `lms_topics` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_lms_lessons_page` FOREIGN KEY (`page_id`) REFERENCES `pages` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `lms_lesson_progress` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `user_id` bigint unsigned NOT NULL,
                `lesson_id` bigint unsigned NOT NULL,
                `status` tinyint NOT NULL DEFAULT 1,
                `completed_at` datetime NULL DEFAULT NULL,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `updated` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_lms_lesson_progress_user_lesson` (`user_id`, `lesson_id`),
                KEY `idx_lms_lesson_progress_lesson` (`lesson_id`),
                CONSTRAINT `fk_lms_lesson_progress_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_lms_lesson_progress_lesson` FOREIGN KEY (`lesson_id`) REFERENCES `lms_lessons` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `lms_lesson_acceptances` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `user_id` bigint unsigned NOT NULL,
                `lesson_id` bigint unsigned NOT NULL,
                `accepted_at` datetime NOT NULL,
                `content_hash` char(64) NULL DEFAULT NULL,
                `ip_hash` char(64) NULL DEFAULT NULL,
                `user_agent` varchar(255) NULL DEFAULT NULL,
                `data` json NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_lms_lesson_acceptances_user_lesson` (`user_id`, `lesson_id`),
                KEY `idx_lms_lesson_acceptances_lesson` (`lesson_id`),
                CONSTRAINT `fk_lms_lesson_acceptances_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT `fk_lms_lesson_acceptances_lesson` FOREIGN KEY (`lesson_id`) REFERENCES `lms_lessons` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `lms_orders` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `space_id` bigint unsigned NOT NULL,
                `user_id` bigint unsigned NULL DEFAULT NULL,
                `buyer_email` varchar(191) NULL DEFAULT NULL,
                `course_id` bigint unsigned NOT NULL,
                `status` enum('pending','paid','refunded','canceled') NOT NULL DEFAULT 'pending',
                `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
                `currency` char(3) NOT NULL DEFAULT 'EUR',
                `discount_code` varchar(100) NULL DEFAULT NULL,
                `discount_amount` decimal(10,2) NULL DEFAULT NULL,
                `provider` varchar(50) NULL DEFAULT NULL,
                `provider_ref` varchar(191) NULL DEFAULT NULL,
                `invoice_ref` varchar(191) NULL DEFAULT NULL,
                `paid_at` datetime NULL DEFAULT NULL,
                `access_until` datetime NULL DEFAULT NULL,
                `note` text NULL DEFAULT NULL,
                `legacy_id` bigint unsigned NULL DEFAULT NULL,
                `created_by` bigint unsigned NOT NULL DEFAULT 0,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `modified_by` bigint unsigned NOT NULL DEFAULT 0,
                `modified` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_lms_orders_legacy` (`legacy_id`),
                KEY `idx_lms_orders_course_user_status` (`course_id`, `user_id`, `status`),
                KEY `idx_lms_orders_user_created` (`user_id`, `created`),
                KEY `idx_lms_orders_space_status` (`space_id`, `status`),
                CONSTRAINT `fk_lms_orders_space` FOREIGN KEY (`space_id`) REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
                CONSTRAINT `fk_lms_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
                CONSTRAINT `fk_lms_orders_course` FOREIGN KEY (`course_id`) REFERENCES `lms_courses` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        SQL);

        $permissions = [
            Permissions::VIEW,
            Permissions::EDIT,
            Permissions::ORDERS,
            Permissions::ADMIN,
        ];

        foreach ($permissions as $permission) {
            [$extension, $name] = explode('__', $permission, 2);

            $this->db->execute(
                'INSERT INTO acl_permissions (role_id, extension, name)
                 SELECT %, %, % FROM DUAL
                 WHERE NOT EXISTS (
                     SELECT 1 FROM acl_permissions
                      WHERE role_id = % AND extension = % AND name = %
                 )',
                [Roles::ROLE_ROOT, $extension, $name, Roles::ROLE_ROOT, $extension, $name],
            );
        }

        return [
            'tables' => [
                'lms_categories', 'lms_courses', 'lms_course_publications',
                'lms_topics', 'lms_lessons', 'lms_lesson_progress',
                'lms_lesson_acceptances', 'lms_orders',
            ],
            'permissions' => $permissions,
            'roles' => [Roles::ROLE_ROOT],
        ];
    }
}
