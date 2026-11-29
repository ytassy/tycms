<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Security\Configuration;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Vérifie la configuration de sécurité courante des Spaces.
 *
 * La base préparée a déjà reçu toutes les migrations : le test contrôle
 * l'ensemble normalisé attendu et le refus d'une configuration incomplète.
 */
final class SecurityConfigurationMigrationTest extends TestCase
{
    public function testPreparedSpacesHaveANormalizedSecurityConfiguration(): void
    {
        $environment = TestEnvironment::load();
        $database = new TestDatabase($environment);
        TestFixtures::assertPrepared($database);

        $app = new Application($environment->configuration());
        $db = new Database($app);

        $rows = $db->select('SELECT space_id, params FROM config WHERE extension = % ORDER BY space_id', ['plg_security']);
        self::assertNotSame([], $rows, 'Aucune configuration de sécurité à vérifier.');

        foreach ($rows as $row) {
            $actual = json_decode($row->params, true, flags: JSON_THROW_ON_ERROR);

            // L'ancien indicateur `enabled` a disparu et toutes les clés actuelles
            // sont présentes : une configuration partielle bloquerait le Space.
            self::assertArrayNotHasKey('enabled', $actual, "Space {$row->space_id} : ancien indicateur présent.");
            self::assertSame([], array_diff_key($actual, Configuration::defaults()), "Space {$row->space_id} : clé inconnue.");
            self::assertSame([], array_diff_key(Configuration::defaults(), $actual), "Space {$row->space_id} : clé absente.");
            self::assertEquals(Configuration::normalize($actual), $actual, "Space {$row->space_id} : valeurs non normalisées.");

            // Les deux options WAF restent de vrais booléens JSON.
            self::assertIsBool($actual['waf_use_root']);
            self::assertIsBool($actual['waf_skip_root']);
        }

        // Une configuration incomplète ou portant un ancien champ est refusée.
        try {
            Configuration::normalize(['enabled' => false]);
            self::fail('Une configuration de sécurité incomplète doit être refusée.');
        } catch (RuntimeException) {
            self::assertTrue(true);
        }
    }
}
