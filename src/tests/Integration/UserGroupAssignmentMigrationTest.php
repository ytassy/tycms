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
 * Vérifie la répartition courante des droits de gestion des comptes.
 *
 * La base préparée contient déjà toutes les migrations : le test contrôle
 * l'invariant attendu sans dépendre du fichier qui l'a initialisé.
 */
final class UserGroupAssignmentMigrationTest extends TestCase
{
    public function testCoreRolesThatManageUsersCanAlsoAssignGroups(): void
    {
        $environment = TestEnvironment::load();
        $database = new TestDatabase($environment);
        TestFixtures::assertPrepared($database);

        $app = new Application($environment->configuration());
        $db = new Database($app);

        // Un rôle capable de modifier les rôles d'un compte doit pouvoir
        // attribuer les groupes, sinon la séparation des deux écrans le bloque.
        $rolesWith = static function (string $permission) use ($db): array {
            $rows = $db->select(
                'SELECT DISTINCT role_id FROM acl_permissions WHERE extension = % AND name = % ORDER BY role_id',
                ['plg_core', $permission],
            );

            return array_map(static fn (object $row): int => (int) $row->role_id, $rows);
        };

        $roleEditors = $rolesWith('USER_ROLES_CRUD');
        $groupAssigners = $rolesWith('USER_GROUPS_ASSIGN');

        self::assertNotSame([], $roleEditors, 'Aucun rôle ne porte USER_ROLES_CRUD.');
        self::assertSame($roleEditors, $groupAssigners);

        // Les permissions ne doivent jamais être dupliquées pour un même rôle.
        $duplicates = $db->select(
            'SELECT role_id, extension, name, COUNT(*) AS total
             FROM acl_permissions
             GROUP BY role_id, extension, name
             HAVING COUNT(*) > 1',
        );
        self::assertSame([], $duplicates);
    }
}
