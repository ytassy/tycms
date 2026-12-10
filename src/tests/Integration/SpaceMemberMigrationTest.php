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
 * Vérifie l'option d'attribution automatique du rôle Membre après migrations.
 *
 * La base est déjà à jour : le test contrôle que chaque Space porte un choix
 * booléen exploitable, sans rejouer la migration qui l'a initialisé.
 */
final class SpaceMemberMigrationTest extends TestCase
{
    public function testEveryPreparedSpaceStoresABooleanRegistrationMemberChoice(): void
    {
        $environment = TestEnvironment::load();
        $database = new TestDatabase($environment);
        TestFixtures::assertPrepared($database);

        $app = new Application($environment->configuration());
        $db = new Database($app);

        // Tous les Spaces existants doivent exposer un vrai booléen JSON : un
        // entier ou une chaîne ferait échouer la lecture faite à l'inscription.
        $rows = $db->select('SELECT id, medias_dir, params FROM spaces ORDER BY id');
        self::assertNotSame([], $rows, 'Aucun Space à vérifier.');

        $choices = [];
        $mediaDirectories = [];
        foreach ($rows as $row) {
            $params = json_decode($row->params, true, flags: JSON_THROW_ON_ERROR);
            self::assertArrayHasKey(
                'registration_auto_member_role',
                $params,
                "Space {$row->id} : option d'attribution absente.",
            );
            self::assertIsBool(
                $params['registration_auto_member_role'],
                "Space {$row->id} : l'option doit rester un booléen JSON.",
            );

            $choices[(int) $row->id] = $params['registration_auto_member_role'];
            $mediaDirectories[] = (string) $row->medias_dir;
        }

        // Les dossiers de médias restent uniques, y compris pour les Spaces initiaux.
        self::assertSame(count($mediaDirectories), count(array_unique($mediaDirectories)));

        // Les Spaces de démonstration conservent le comportement historique.
        self::assertTrue($choices[1] ?? null);
        self::assertTrue($choices[2] ?? null);
    }
}
