<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\DB\FormatIn;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Vérifie le schéma courant de `plg_form` sur une base à jour.
 *
 * La base de test est préparée par `tools/test_db_prepare.php --reset`, qui
 * exécute toutes les migrations. Le test ne dépend d'aucun fichier de migration.
 */
final class FormSchemaMigrationTest extends TestCase
{
    public function testInitialMigrationCreatesSchemaConstraintsAndRootPermissions(): void
    {
        $environment = TestEnvironment::load();
        $database = new TestDatabase($environment);
        TestFixtures::assertPrepared($database);

        $app = new Application($environment->configuration());
        $db = new Database($app);

        // Les tables du socle et des jetons consommés existent avec leurs identités et états.
        $tables = $db->select(
            'SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%)
             ORDER BY TABLE_NAME',
            [FormatIn::get(['form_consumed_tokens', 'form_definitions', 'form_response_bindings', 'form_responses', 'form_versions'])],
        );
        $tableNames = array_map(static fn ($row): string => $row->TABLE_NAME, $tables);
        sort($tableNames);
        self::assertSame(
            ['form_consumed_tokens', 'form_definitions', 'form_response_bindings', 'form_responses', 'form_versions'],
            $tableNames,
        );

        // Le contenu, les réponses et l'instantané d'évaluation sont des textes
        // larges ; le hash du contenu et du jeton public restent des SHA-256.
        $columns = $db->select(
            'SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%)',
            [FormatIn::get(['form_versions', 'form_responses'])],
        );
        $byColumn = [];
        foreach ($columns as $column) {
            $byColumn[$column->TABLE_NAME . '.' . $column->COLUMN_NAME] = $column;
        }

        self::assertSame('mediumtext', strtolower($byColumn['form_versions.content']->DATA_TYPE));
        self::assertSame('mediumtext', strtolower($byColumn['form_responses.answers']->DATA_TYPE));
        self::assertSame('mediumtext', strtolower($byColumn['form_responses.evaluation']->DATA_TYPE));
        self::assertSame('char', strtolower($byColumn['form_versions.content_hash']->DATA_TYPE));
        self::assertSame(64, (int) $byColumn['form_versions.content_hash']->CHARACTER_MAXIMUM_LENGTH);
        self::assertSame('char', strtolower($byColumn['form_responses.submission_token_hash']->DATA_TYPE));
        self::assertSame(64, (int) $byColumn['form_responses.submission_token_hash']->CHARACTER_MAXIMUM_LENGTH);

        // Une version ne peut être pointée que par une seule définition, une
        // réponse n'a qu'un hôte principal, et un jeton public ne se rejoue pas.
        foreach ([
            ['form_consumed_tokens', 'PRIMARY'],
            ['form_definitions', 'idx_form_definitions_published_version'],
            ['form_definitions', 'idx_form_definitions_draft_version'],
            ['form_versions', 'idx_form_versions_number'],
            ['form_responses', 'idx_form_responses_token'],
            ['form_response_bindings', 'idx_form_response_bindings_response'],
        ] as [$table, $index]) {
            $rows = $db->select(
                'SELECT NON_UNIQUE FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = % AND INDEX_NAME = %',
                [$table, $index],
            );
            self::assertNotSame([], $rows, $table . '.' . $index . ' doit exister.');
            self::assertSame(0, (int) $rows[0]->NON_UNIQUE, $table . '.' . $index . ' doit être unique.');
        }

        // Les versions et réponses ne disparaissent jamais par cascade.
        $rules = $db->select(
            'SELECT TABLE_NAME, REFERENCED_TABLE_NAME, DELETE_RULE
             FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME IN (%)',
            [FormatIn::get(['form_versions', 'form_responses', 'form_response_bindings'])],
        );
        $deleteRules = [];
        foreach ($rules as $rule) {
            $deleteRules[$rule->TABLE_NAME . '->' . $rule->REFERENCED_TABLE_NAME] = strtoupper($rule->DELETE_RULE);
        }

        self::assertSame('RESTRICT', $deleteRules['form_versions->form_definitions']);
        self::assertSame('RESTRICT', $deleteRules['form_responses->form_definitions']);
        self::assertSame('RESTRICT', $deleteRules['form_responses->form_versions']);
        self::assertSame('RESTRICT', $deleteRules['form_response_bindings->form_responses']);

        // ROOT reçoit les six permissions de l'extension, sans doublon au rejeu.
        $permissions = $db->select(
            'SELECT name FROM acl_permissions WHERE role_id = 2 AND extension = % ORDER BY name',
            ['plg_form'],
        );
        self::assertSame(
            ['EDIT', 'PUBLISH', 'RESPONSE_DELETE', 'RESPONSE_EDIT', 'RESPONSE_READ', 'VIEW'],
            array_map(static fn ($row): string => $row->name, $permissions),
        );
    }
}
