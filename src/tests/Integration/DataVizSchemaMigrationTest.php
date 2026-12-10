<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Vérifie le schéma Dataviz d’une installation préparée.
 *
 * Le test part de la base déjà migrée : il ne rejoue aucune migration. Il
 * contrôle les trois tables et les permissions accordées au rôle ROOT.
 */
final class DataVizSchemaMigrationTest extends TestCase
{
    #[Test]
    public function thePreparedDatabaseHasTheDatavizTablesAndRootPermissions(): void
    {
        $database = new TestDatabase(TestEnvironment::load());
        TestFixtures::assertPrepared($database);

        $tables = $database->connection()->query(
            "SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN ('dataviz_datasets', 'dataviz_charts', 'dataviz_dashboards')
             ORDER BY TABLE_NAME",
        )->fetch_all(MYSQLI_ASSOC);

        self::assertSame(
            ['dataviz_charts', 'dataviz_dashboards', 'dataviz_datasets'],
            array_column($tables, 'TABLE_NAME'),
        );

        $column = $database->connection()->query(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'dataviz_datasets'
               AND COLUMN_NAME = 'parameters_json'",
        )->fetch_assoc();

        self::assertSame('parameters_json', $column['COLUMN_NAME'] ?? null);

        $statusColumn = $database->connection()->query(
            "SELECT COLUMN_NAME, COLUMN_DEFAULT FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'dataviz_dashboards'
               AND COLUMN_NAME = 'status'",
        )->fetch_assoc();

        // Les dashboards existants restent publiés après la migration.
        self::assertSame('status', $statusColumn['COLUMN_NAME'] ?? null);
        self::assertSame('1', (string) ($statusColumn['COLUMN_DEFAULT'] ?? ''));

        $permissions = $database->connection()->query(
            "SELECT name FROM acl_permissions
             WHERE role_id = 2 AND extension = 'plg_dataviz'
             ORDER BY name",
        )->fetch_all(MYSQLI_ASSOC);

        self::assertSame(
            ['EDIT', 'SQL', 'VIEW'],
            array_column($permissions, 'name'),
        );
    }
}
