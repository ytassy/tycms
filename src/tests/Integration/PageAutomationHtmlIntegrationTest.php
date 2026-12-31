<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderContext;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageComponentRegistry;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderMode;
use YTassy\Tycms\CoreExts\Core\Models\Page;
use YTassy\Tycms\CoreExts\Core\PageComponents\AutomationHtml;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Composant HTML de scénario : rendu transitoire, purifié et sans run.
 */
final class PageAutomationHtmlIntegrationTest extends TestCase
{
    private TestEnvironment $environment;
    private TestDatabase $database;
    private array $rootSession;
    private ?int $scenarioId = null;
    private ?string $scenarioKey = null;

    protected function setUp(): void
    {
        $this->environment = TestEnvironment::load();
        $this->database = new TestDatabase($this->environment);
        TestFixtures::assertPrepared($this->database);
        $this->rootSession = $this->session(1);
    }

    protected function tearDown(): void
    {
        $db = $this->database->connection();

        if ($this->scenarioId !== null) {
            $scenarioId = (int) $this->scenarioId;
            $db->query('DELETE FROM automation_run_steps WHERE run_id IN '
                . '(SELECT id FROM automation_runs WHERE scenario_id = ' . $scenarioId . ')');
            $db->query('DELETE FROM automation_runs WHERE scenario_id = ' . $scenarioId);
            $db->query('DELETE FROM automation_triggers WHERE scenario_id = ' . $scenarioId);
            $db->query('DELETE FROM automation_versions WHERE scenario_id = ' . $scenarioId);
            $db->query('DELETE FROM automation_scenarios WHERE id = ' . $scenarioId);
        }

        $statement = $db->prepare('DELETE FROM sessions WHERE `key` = ?');
        $statement->bind_param('s', $this->rootSession[0]);
        $statement->execute();
    }

    #[Test]
    public function scenarioHtmlIsSanitizedWithoutCreatingARun(): void
    {
        $key = $this->createScenario(<<<'DSL'
function main() { return '<p>Bonjour</p><script>alert(1)</script><a href="https://example.test" onclick="vol">lien</a>'; }
DSL);

        $html = $this->render($this->application(), $key);

        self::assertStringContainsString('<p>Bonjour</p>', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringContainsString('href="https://example.test"', $html);
        self::assertStringContainsString('rel="noopener noreferrer"', $html);

        self::assertSame(0, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM automation_runs WHERE scenario_id = %',
            [$this->scenarioId],
        )->total);
    }

    #[Test]
    public function editorListsThePublishedAuthorScenario(): void
    {
        $key = $this->createScenario('function main() { return "<p>X</p>"; }');

        $app = $this->application();
        $registry = $app->getOrAddSharedExtensionsClass(PageComponentRegistry::class);
        $editor = $registry->prepareEditor(2);

        self::assertContains($key, array_column($editor['context']->plg_core_page_scenarios, 'value'));
        self::assertTrue(property_exists($editor['forms'], 'core.automation-html'));
    }

    #[Test]
    public function nonTextualOutputProducesNothing(): void
    {
        $key = $this->createScenario('function main() { return ["html" => "<p>X</p>"]; }');

        self::assertSame('', $this->render($this->application(), $key));
    }

    #[Test]
    public function writeActionIsRefusedWithoutARun(): void
    {
        $key = $this->createScenario(
            'function main() { return core::sendMail("a@example.test", "sujet", "corps"); }',
        );

        self::assertSame('', $this->render($this->application(), $key));
        self::assertSame(0, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM automation_runs WHERE scenario_id = %',
            [$this->scenarioId],
        )->total);
    }

    #[Test]
    public function scenarioOutsideAuthorModeProducesNothing(): void
    {
        $key = $this->createScenario(
            'function main() { return "<p>X</p>"; }',
            'trigger',
            1,
        );

        self::assertSame('', $this->render($this->application(), $key));
    }

    private function render(Application $app, string $key): string
    {
        $page = new Page($app);
        $page->id = 12;
        $page->space_id = 2;
        $page->status = 1;

        $context = new PageRenderContext(
            (int) $page->id,
            (int) $page->space_id,
            'fr',
            PageRenderMode::PUBLIC,
            static fn (array $items): string => '',
            static fn (object $props): bool => true,
            static fn (object $props): string => '',
            static fn (mixed $value): string => (string) $value,
        );

        return (new AutomationHtml($app))->render(
            (object) ['id' => 'c_1', 'props' => (object) ['scenario_key' => $key]],
            $context,
        );
    }

    private function createScenario(
        string $source,
        string $principalMode = 'author',
        int $executionUserId = 1,
    ): string {
        $this->scenarioKey = 'page_html_' . bin2hex(random_bytes(4));
        $db = $this->db();

        $db->execute(
            "INSERT INTO automation_scenarios
                (space_id, `key`, name, description, status, principal_mode, execution_user_id, created_by, created)
             VALUES (2, %, %, '', 'active', %, %, 1, current_timestamp())",
            [$this->scenarioKey, 'Page HTML ' . $this->scenarioKey, $principalMode, $executionUserId],
        );
        $this->scenarioId = $db->getLastInsertId();
        $db->execute(
            "INSERT INTO automation_versions
                (scenario_id, version_number, status, compile_status, source, source_hash,
                 ast, language_version, diagnostics, created_by, created, published_by, published_at)
             VALUES (%, 1, 'published', 'ok', %, %, NULL, 2, NULL, 1, current_timestamp(), 1, current_timestamp())",
            [$this->scenarioId, $source, hash('sha256', $source)],
        );
        $versionId = $db->getLastInsertId();
        $db->execute(
            'UPDATE automation_scenarios SET published_version_id = %, draft_version_id = % WHERE id = %',
            [$versionId, $versionId, $this->scenarioId],
        );
        $db->execute(
            "INSERT INTO automation_triggers
                (scenario_id, space_id, trigger_id, entry_function, config, secret_hash, enabled, created)
             VALUES (%, 2, 'core.page.component.render', 'main', '{}', NULL, 1, current_timestamp())",
            [$this->scenarioId],
        );

        return $this->scenarioKey;
    }

    private function application(): Application
    {
        [$key, $csrf] = $this->rootSession;
        $request = new Request(
            method: RequestMethod::GET,
            uri: '/',
            body: [],
            headers: ['X-CSRF-Token' => $csrf],
            cookies: ['session_key' => $key],
            host: TestFixtures::SITE_HOST,
        );
        $application = new Application($this->environment->configuration());
        $application->initialiseOrThrow($request);

        return $application;
    }

    private function db(): Database
    {
        $application = new Application($this->environment->configuration());
        $db = new Database($application);
        (new ReflectionProperty(Application::class, 'database'))->setValue($application, $db);

        return $db;
    }

    /** @return array{0: string, 1: string} */
    private function session(int $userId): array
    {
        $key = bin2hex(random_bytes(24));
        $csrf = bin2hex(random_bytes(32));
        $data = serialize(['user_id' => $userId, 'current_space_id' => 2, 'csrf_token' => $csrf]);
        $statement = $this->database->connection()->prepare(
            'INSERT INTO sessions (`key`, `user_id`, `data`) VALUES (?, ?, ?)',
        );
        $statement->bind_param('sis', $key, $userId, $data);
        $statement->execute();

        return [$key, $csrf];
    }
}
