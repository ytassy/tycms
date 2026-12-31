<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Préparation d'affichage : patches appliqués sans run ni outbox.
 */
final class FormPreparationIntegrationTest extends TestCase
{
    private TestEnvironment $environment;
    private TestDatabase $database;
    private array $rootSession;
    private ?int $scenarioId = null;
    private ?string $scenarioKey = null;
    private string $selectId;
    private string $textId;
    private string $staticId;

    protected function setUp(): void
    {
        $this->environment = TestEnvironment::load();
        $this->database = new TestDatabase($this->environment);
        TestFixtures::assertPrepared($this->database);
        $this->rootSession = $this->session(1);
        $this->selectId = $this->uuid();
        $this->textId = $this->uuid();
        $this->staticId = $this->uuid();
    }

    protected function tearDown(): void
    {
        $db = $this->database->connection();

        if ($this->scenarioId !== null) {
            $scenarioId = (int) $this->scenarioId;
            $db->query('DELETE FROM automation_run_steps WHERE run_id IN '
                . '(SELECT id FROM automation_runs WHERE scenario_id = ' . $scenarioId . ')');
            $db->query('DELETE FROM automation_runs WHERE scenario_id = ' . $scenarioId);
            if ($this->scenarioKey !== null) {
                $db->query("DELETE FROM automation_events WHERE space_id = 2 AND target_scenario_key = '"
                    . $db->real_escape_string($this->scenarioKey) . "'");
            }
            $db->query('DELETE FROM automation_triggers WHERE scenario_id = ' . $scenarioId);
            $db->query('DELETE FROM automation_versions WHERE scenario_id = ' . $scenarioId);
            $db->query('DELETE FROM automation_scenarios WHERE id = ' . $scenarioId);
        }

        $statement = $db->prepare('DELETE FROM sessions WHERE `key` = ?');
        $statement->bind_param('s', $this->rootSession[0]);
        $statement->execute();
    }

    #[Test]
    public function preparationPatchesTheProjectionWithoutCreatingARun(): void
    {
        $this->createScenario();
        $content = $this->content();

        $app = $this->application();
        $plugin = $app->getExtensions()['plg_form'] ?? null;
        self::assertNotNull($plugin);

        $prepared = $plugin->getPublicRuntime()->prepareRuntimeContent(
            $content,
            'fr',
            2,
            [
                'form_id' => 999,
                'version_id' => 999,
                'owner_extension' => 'plg_form',
                'owner_type' => 'test',
                'owner_id' => 'page:1',
                'visitor_user_id' => null,
                'run_preparation' => true,
            ],
        );

        $elements = [];
        foreach ($prepared['pages'][0]['sections'][0]['elements'] as $element) {
            $elements[$element['id']] = $element;
        }

        self::assertSame('static', $elements[$this->selectId]['config']['options_source']['mode']);
        self::assertSame('prepared', $elements[$this->selectId]['config']['options_source']['options'][0]['value']);
        self::assertSame('Libellé préparé', $elements[$this->textId]['label']);
        self::assertSame('Aide préparée', $elements[$this->textId]['help']);
        self::assertSame('Invite préparée', $elements[$this->textId]['ui']['placeholder']);
        self::assertSame('Texte préparé', $elements[$this->staticId]['content']);

        self::assertSame(0, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM automation_runs WHERE scenario_id = %',
            [$this->scenarioId],
        )->total);
        self::assertSame(0, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM automation_events WHERE target_scenario_key = %',
            [$this->scenarioKey],
        )->total);
    }

    #[Test]
    public function anInvalidPatchMakesTheFormUnavailableWithoutARun(): void
    {
        $this->createScenario('function main() { return ["patches" => [["target" => "inconnu", "kind" => "label", "value" => "x"]]]; }');
        $content = $this->content();

        try {
            $this->prepare($content);
            self::fail('La préparation invalide aurait dû être refusée.');
        } catch (\YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeException $exception) {
            self::assertSame('preparation_failed', $exception->errorCode);
        }

        self::assertSame(0, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM automation_runs WHERE scenario_id = %',
            [$this->scenarioId],
        )->total);
    }

    #[Test]
    public function aWriteActionIsRefusedWithoutARun(): void
    {
        $this->createScenario('function main() { return core::sendMail("a@example.test", "sujet", "corps"); }');
        $content = $this->content();

        try {
            $this->prepare($content);
            self::fail('Une écriture aurait dû être refusée.');
        } catch (\YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeException $exception) {
            self::assertSame('preparation_failed', $exception->errorCode);
        }

        self::assertSame(0, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM automation_runs WHERE scenario_id = %',
            [$this->scenarioId],
        )->total);
    }

    /** @param array<string, mixed> $content @return array<string, mixed> */
    private function prepare(array $content): array
    {
        $app = $this->application();
        $plugin = $app->getExtensions()['plg_form'] ?? null;
        self::assertNotNull($plugin);

        return $plugin->getPublicRuntime()->prepareRuntimeContent(
            $content,
            'fr',
            2,
            [
                'form_id' => 999,
                'version_id' => 999,
                'owner_extension' => 'plg_form',
                'owner_type' => 'test',
                'owner_id' => 'page:1',
                'visitor_user_id' => null,
                'run_preparation' => true,
            ],
        );
    }

    private function content(): array
    {
        return [
            'schema_version' => 1,
            'pages' => [[
                'id' => $this->uuid(),
                'kind' => 'page',
                'title' => '',
                'sections' => [[
                    'id' => $this->uuid(),
                    'kind' => 'section',
                    'title' => '',
                    'show_title' => false,
                    'elements' => [
                        [
                            'id' => $this->selectId,
                            'kind' => 'question',
                            'type' => 'form.question.select',
                            'label' => 'Ancien libellé',
                            'help' => '',
                            'required' => false,
                            'default' => null,
                            'technical_name' => 'choix',
                            'validation' => [],
                            'config' => ['options_source' => ['mode' => 'static', 'options' => [
                                ['value' => 'old', 'label' => 'Ancien', 'disabled' => false],
                            ]]],
                            'ui' => [],
                        ],
                        [
                            'id' => $this->textId,
                            'kind' => 'question',
                            'type' => 'form.question.text',
                            'label' => 'Ancien libellé',
                            'help' => '',
                            'required' => false,
                            'default' => null,
                            'technical_name' => 'nom',
                            'validation' => [],
                            'config' => ['max_length' => 255],
                            'ui' => ['placeholder' => 'Ancienne invite'],
                        ],
                        [
                            'id' => $this->staticId,
                            'kind' => 'static',
                            'type' => 'form.static.text',
                            'label' => '',
                            'help' => '',
                            'content' => 'Ancien texte',
                            'ui' => [],
                        ],
                    ],
                ]],
            ]],
            'rules' => [],
            'evaluation' => null,
            'automations' => [
                'submission_scenario' => null,
                'display_scenario' => $this->scenarioKey,
            ],
            'settings' => [
                'store_responses' => true,
                'show_scenario_result' => false,
                'require_authentication' => false,
                'one_response_per_user' => false,
                'success_message' => 'Merci',
                'previous_label' => 'Précédent',
                'next_label' => 'Suivant',
                'max_width' => null,
                'background_color' => null,
                'background_text' => 'dark',
                'after_submit' => ['mode' => 'message', 'redirect_path' => ''],
            ],
        ];
    }

    private function createScenario(?string $source = null): void
    {
        $this->scenarioKey = 'display_test_' . bin2hex(random_bytes(4));
        $source ??= 'function main() { return ["patches" => ['
            . '["target" => "choix", "kind" => "options", "options" => ['
            . '["value" => "prepared", "label" => "Préparé", "disabled" => false]]],'
            . '["target" => "nom", "kind" => "label", "value" => "Libellé préparé"],'
            . '["target" => "nom", "kind" => "help", "value" => "Aide préparée"],'
            . '["target" => "nom", "kind" => "placeholder", "value" => "Invite préparée"],'
            . '["target" => "' . $this->staticId . '", "kind" => "text", "value" => "Texte préparé"]'
            . ']]; }';
        $db = $this->db();

        $db->execute(
            "INSERT INTO automation_scenarios
                (space_id, `key`, name, description, status, principal_mode, execution_user_id, created_by, created)
             VALUES (2, %, %, '', 'active', 'author', 1, 1, current_timestamp())",
            [$this->scenarioKey, 'Préparation ' . $this->scenarioKey],
        );
        $this->scenarioId = $db->getLastInsertId();
        $db->execute(
            "INSERT INTO automation_versions
                (scenario_id, version_number, status, compile_status, source, source_hash,
                 ast, schema_version, grammar_version, diagnostics, created_by, created, published_by, published_at)
             VALUES (%, 1, 'published', 'ok', %, %, NULL, 1, 1, NULL, 1, current_timestamp(), 1, current_timestamp())",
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
             VALUES (%, 2, 'form.display.prepare', 'main', '{}', NULL, 1, current_timestamp())",
            [$this->scenarioId],
        );
    }

    private function application(): Application
    {
        [$key, $csrf] = $this->rootSession;
        $request = new Request(
            method: RequestMethod::GET,
            uri: '/administrator/api/forms',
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

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /** @return array{0: string, 1: string} */
    private function session(int $userId): array
    {
        $key = bin2hex(random_bytes(24));
        $csrf = bin2hex(random_bytes(32));
        $data = serialize(['user_id' => $userId, 'current_space_id' => 2, 'csrf_token' => $csrf]);
        $statement = $this->database->connection()->prepare(
            'INSERT INTO sessions (`key`, `user_id`, `data`) VALUES (?, ?, ?)'
        );
        $statement->bind_param('sis', $key, $userId, $data);
        $statement->execute();

        return [$key, $csrf];
    }
}
