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
 * Vérifie la configuration initiale de la template Main du Space racine.
 *
 * La base préparée contient déjà cette configuration : le test la lit telle
 * quelle, sans rejouer la migration qui l'a créée.
 */
final class MainTemplateInitialConfigTest extends TestCase
{
    public function testPreparedRootSpaceHasTheExpectedMainTemplateConfiguration(): void
    {
        $environment = TestEnvironment::load();
        $database = new TestDatabase($environment);
        TestFixtures::assertPrepared($database);

        $app = new Application($environment->configuration());
        $db = new Database($app);

        $row = $db->selectOneOrNull(
            'SELECT params FROM config WHERE space_id = % AND extension = %',
            [TestFixtures::ROOT_SPACE_ID, 'tpl_main'],
        );
        self::assertNotNull($row, 'La configuration Main du Space racine est absente.');

        $config = json_decode($row->params, true, flags: JSON_THROW_ON_ERROR);

        // Les références éditoriales et le logo par défaut restent ceux de l'installation.
        self::assertSame(1, $config['main_menu_id']);
        self::assertSame(3, $config['footer_page_id']);
        self::assertSame(ASSETS_CORE_PATH . '/tpl_main/images/my_logo.webp', $config['logo']);
        self::assertSame('© {space} {year}', $config['email_footer_text']);
        self::assertSame('georgia', $config['theme_heading_font_family']);
        self::assertSame('', $config['theme_custom_compiled_css']);
    }
}
