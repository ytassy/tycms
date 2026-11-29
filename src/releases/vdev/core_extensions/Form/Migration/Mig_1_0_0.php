<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Migration;

use Override;
use YTassy\Tycms\Extensions\BaseMigrationVersion;

/**
 * Schéma initial des formulaires utilisateur.
 *
 * Les tables ne portent que les identités, les états, les relations et les
 * recherches. Les pages, sections, éléments, règles et évaluations restent
 * dans le document JSON d'une version ; les valeurs saisies restent dans
 * l'objet JSON des réponses.
 */
final class Mig_1_0_0 extends BaseMigrationVersion
{
    #[Override]
    public function run(): array
    {
        // Les définitions sont créées avant les versions pour rester la racine
        // des clés étrangères ; leurs pointeurs de version ne sont pas des FK,
        // car une version doit aussi appartenir à la même définition, ce que le
        // WF vérifie après verrouillage.
        $this->db->executeMultiple(<<<SQL
            CREATE TABLE IF NOT EXISTS `form_definitions` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `space_id` bigint unsigned NOT NULL,
                `admin_title` varchar(255) NOT NULL,
                `status` varchar(20) NOT NULL DEFAULT 'active',
                `published_version_id` bigint unsigned NULL DEFAULT NULL,
                `draft_version_id` bigint unsigned NULL DEFAULT NULL,
                `created_by` bigint unsigned NULL DEFAULT NULL,
                `updated_by` bigint unsigned NULL DEFAULT NULL,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `updated` datetime NULL DEFAULT NULL,
                `archived_at` datetime NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_form_definitions_space_status` (`space_id`, `status`),
                UNIQUE KEY `idx_form_definitions_published_version` (`published_version_id`),
                UNIQUE KEY `idx_form_definitions_draft_version` (`draft_version_id`),
                CONSTRAINT `fk_form_definitions_space` FOREIGN KEY (`space_id`) REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
                CONSTRAINT `fk_form_definitions_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
                CONSTRAINT `fk_form_definitions_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `form_versions` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `form_id` bigint unsigned NOT NULL,
                `version_number` int unsigned NOT NULL,
                `status` varchar(20) NOT NULL DEFAULT 'draft',
                `document` mediumtext NOT NULL,
                `document_hash` char(64) NOT NULL,
                `schema_version` smallint unsigned NOT NULL DEFAULT 1,
                `created_by` bigint unsigned NULL DEFAULT NULL,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `updated` datetime NULL DEFAULT NULL,
                `published_by` bigint unsigned NULL DEFAULT NULL,
                `published_at` datetime NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `idx_form_versions_number` (`form_id`, `version_number`),
                KEY `idx_form_versions_form_status` (`form_id`, `status`),
                CONSTRAINT `fk_form_versions_form` FOREIGN KEY (`form_id`) REFERENCES `form_definitions` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
                CONSTRAINT `fk_form_versions_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
                CONSTRAINT `fk_form_versions_published_by` FOREIGN KEY (`published_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `form_responses` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `space_id` bigint unsigned NOT NULL,
                `form_id` bigint unsigned NOT NULL,
                `version_id` bigint unsigned NOT NULL,
                `respondent_user_id` bigint unsigned NULL DEFAULT NULL,
                `status` varchar(20) NOT NULL DEFAULT 'draft',
                `answers` mediumtext NOT NULL,
                `evaluation` mediumtext NULL DEFAULT NULL,
                `evaluation_algorithm_version` smallint unsigned NULL DEFAULT NULL,
                `submission_token_hash` char(64) NULL DEFAULT NULL,
                `submitted_at` datetime NULL DEFAULT NULL,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                `updated` datetime NULL DEFAULT NULL,
                `created_by` bigint unsigned NULL DEFAULT NULL,
                `updated_by` bigint unsigned NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `idx_form_responses_token` (`submission_token_hash`),
                KEY `idx_form_responses_form_status` (`form_id`, `status`, `id`),
                KEY `idx_form_responses_version` (`version_id`, `id`),
                KEY `idx_form_responses_respondent` (`respondent_user_id`, `form_id`),
                CONSTRAINT `fk_form_responses_space` FOREIGN KEY (`space_id`) REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
                CONSTRAINT `fk_form_responses_form` FOREIGN KEY (`form_id`) REFERENCES `form_definitions` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
                CONSTRAINT `fk_form_responses_version` FOREIGN KEY (`version_id`) REFERENCES `form_versions` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
                CONSTRAINT `fk_form_responses_respondent` FOREIGN KEY (`respondent_user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
                CONSTRAINT `fk_form_responses_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
                CONSTRAINT `fk_form_responses_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `form_response_bindings` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `response_id` bigint unsigned NOT NULL,
                `owner_extension` varchar(64) NOT NULL,
                `owner_type` varchar(64) NOT NULL,
                `owner_id` varchar(191) NOT NULL,
                `created` datetime NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `idx_form_response_bindings_response` (`response_id`),
                KEY `idx_form_response_bindings_owner` (`owner_extension`, `owner_type`, `owner_id`),
                CONSTRAINT `fk_form_response_bindings_response` FOREIGN KEY (`response_id`) REFERENCES `form_responses` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        SQL);

        // Le rôle 2 est le rôle système ROOT des installations TyCMS. ROOT reçoit
        // uniquement les permissions de cette extension.
        foreach (['VIEW', 'EDIT', 'PUBLISH', 'RESPONSE_READ', 'RESPONSE_EDIT', 'RESPONSE_DELETE'] as $name) {
            $this->db->execute(<<<SQL
                INSERT INTO acl_permissions (role_id, extension, name)
                SELECT 2, %, %
                WHERE NOT EXISTS (
                    SELECT 1 FROM acl_permissions
                    WHERE role_id = 2 AND extension = % AND name = %
                )
            SQL, ['plg_form', $name, 'plg_form', $name]);
        }

        return [];
    }
}
