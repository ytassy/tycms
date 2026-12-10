<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\Helper\Fonts\FontHelper;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Vérifie l'état courant des typographies après les migrations.
 *
 * Le test part de la base préparée par `tools/test_db_prepare.php --reset` :
 * il ne rejoue aucune migration et se contente des invariants attendus d'une
 * installation à jour.
 */
final class FontDefaultsMigrationTest extends TestCase
{
    public function testPreparedDatabaseUsesCurrentFontIdentifiersAndStillReadsLegacyOnes(): void
    {
        $environment = TestEnvironment::load();
        $database = new TestDatabase($environment);
        TestFixtures::assertPrepared($database);

        $app = new Application($environment->configuration());
        $db = new Database($app);

        // Les configurations Main à jour ne doivent plus contenir les identifiants
        // historiques : seules les polices système actuelles ou installées restent.
        $legacyIdentifiers = ['system', 'nunito', 'bona_nova'];
        $rows = $db->select('SELECT space_id, params FROM config WHERE extension = % ORDER BY space_id', ['tpl_main']);
        self::assertNotSame([], $rows, 'Aucune configuration Main à vérifier.');

        foreach ($rows as $row) {
            $params = json_decode($row->params, true, flags: JSON_THROW_ON_ERROR);
            foreach (['theme_font_family', 'theme_heading_font_family'] as $field) {
                self::assertArrayHasKey($field, $params, "Space {$row->space_id} : {$field} absent.");
                self::assertNotContains(
                    $params[$field],
                    $legacyIdentifiers,
                    "Space {$row->space_id} : {$field} conserve un identifiant historique.",
                );
            }
        }

        // Les anciennes valeurs restent lisibles pour les configurations non migrées.
        $fonts = new FontHelper($app);
        self::assertSame('arial', $fonts->normalizeId('system'));
        self::assertSame('arial', $fonts->normalizeId('nunito'));
        self::assertSame('georgia', $fonts->normalizeId('bona_nova'));
        self::assertSame('verdana', $fonts->normalizeId('verdana'));
    }
}
