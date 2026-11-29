<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Vérifie le schéma courant de l'extension TyCatalog sur une base à jour.
 *
 * Les colonnes, index et permissions sont contrôlés tels qu'ils existent après
 * toutes les migrations ; aucun fichier de migration n'est instancié.
 */
final class TyCatalogSchemaTest extends TestCase
{
    public function testPreparedDatabaseHasTheCurrentCatalogSchemaAndRootPermissions(): void
    {
        $environment = TestEnvironment::load();
        $database = new TestDatabase($environment);
        TestFixtures::assertPrepared($database);

        $app = new Application($environment->configuration());
        $db = new Database($app);

        // Les quatre tables du socle et la table des jetons existent.
        $tables = $db->select(
            'SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE % ORDER BY TABLE_NAME',
            ['ty\_catalog\_%'],
        );
        $tableNames = array_map(static fn (object $row): string => $row->TABLE_NAME, $tables);
        self::assertSame([
            'ty_catalog_catalogs',
            'ty_catalog_catalog_links',
            'ty_catalog_extensions',
            'ty_catalog_tokens',
            'ty_catalog_versions',
        ], $tableNames);

        $columns = [];
        foreach ($db->select(
            'SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_MAXIMUM_LENGTH
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %',
            ['ty\_catalog\_%'],
        ) as $column) {
            $columns[$column->TABLE_NAME . '.' . $column->COLUMN_NAME] = $column;
        }

        // Le jeton est un hash SHA-256 opaque, jamais un secret en clair.
        self::assertSame('char', strtolower($columns['ty_catalog_tokens.token_hash']->DATA_TYPE));
        self::assertSame(64, (int) $columns['ty_catalog_tokens.token_hash']->CHARACTER_MAXIMUM_LENGTH);
        self::assertSame('NO', $columns['ty_catalog_tokens.token_hash']->IS_NULLABLE);

        // Les réglages de rétention et le marqueur de suppression d'archive existent.
        self::assertArrayHasKey('ty_catalog_catalogs.keep_versions', $columns);
        self::assertArrayHasKey('ty_catalog_catalogs.keep_archives', $columns);
        self::assertArrayHasKey('ty_catalog_versions.archive_removed_at', $columns);

        // Le canal est borné et les versions existantes restent servies en release.
        self::assertSame('varchar', strtolower($columns['ty_catalog_versions.channel']->DATA_TYPE));
        self::assertSame(16, (int) $columns['ty_catalog_versions.channel']->CHARACTER_MAXIMUM_LENGTH);
        self::assertSame("'release'", $columns['ty_catalog_versions.channel']->COLUMN_DEFAULT);

        // Le rôle Root reçoit les quatre permissions de l'extension, sans doublon.
        $permissions = $db->select(
            'SELECT name FROM acl_permissions WHERE role_id = 2 AND extension = % ORDER BY name',
            ['plg_ty_catalog'],
        );
        self::assertSame(
            ['ADMIN', 'EDIT', 'PUBLISH', 'VIEW'],
            array_map(static fn (object $row): string => $row->name, $permissions),
        );
    }
}
