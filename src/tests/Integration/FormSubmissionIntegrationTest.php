<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Form\Helper\FormRateLimiter;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderMode;
use YTassy\Tycms\CoreExts\Core\Models\Page;
use YTassy\Tycms\CoreExts\Form\Runtime\FormSubmissionToken;
use YTassy\Tycms\CoreExts\Form\PageComponents\UserForm;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Soumission publique de bout en bout : jeton, validation, persistance et rejeu.
 */
final class FormSubmissionIntegrationTest extends TestCase
{
    private TestEnvironment $environment;
    private TestDatabase $database;
    private array $rootSession;
    private ?int $formId = null;
    private ?int $versionId = null;
    private ?string $questionId = null;
    private ?string $controlledId = null;
    private ?string $hiddenId = null;
    private ?string $selectId = null;
    private ?int $scenarioId = null;
    private ?string $scenarioKey = null;
    private string $secret;

    protected function setUp(): void
    {
        $this->environment = TestEnvironment::load();
        $this->database = new TestDatabase($this->environment);
        TestFixtures::assertPrepared($this->database);
        $this->secret = (string) $this->environment->configuration()->secret;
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
            if ($this->scenarioKey !== null) {
                $db->query("DELETE FROM automation_events WHERE space_id = 2 AND target_scenario_key = '"
                    . $db->real_escape_string($this->scenarioKey) . "'");
            }
            $db->query('DELETE FROM automation_triggers WHERE scenario_id = ' . $scenarioId);
            $db->query('DELETE FROM automation_versions WHERE scenario_id = ' . $scenarioId);
            $db->query('DELETE FROM automation_scenarios WHERE id = ' . $scenarioId);
        }

        if ($this->formId !== null) {
            $formId = (int) $this->formId;
            $db->query("DELETE FROM event_log WHERE subject_type = 'form' AND subject_id = " . $formId);
            $db->query('DELETE FROM form_consumed_tokens WHERE form_id = ' . $formId);
            $db->query("DELETE FROM event_log WHERE subject_type = 'form_response' AND subject_id IN "
                . '(SELECT id FROM form_responses WHERE form_id = ' . $formId . ')');
            $db->query('DELETE FROM form_response_bindings WHERE response_id IN '
                . '(SELECT id FROM form_responses WHERE form_id = ' . $formId . ')');
            $db->query('DELETE FROM form_responses WHERE form_id = ' . $formId);
            $db->query('DELETE FROM form_versions WHERE form_id = ' . $formId);
            $db->query('DELETE FROM form_definitions WHERE id = ' . $formId);
        }

        $db->query('DELETE FROM form_rate_limits');

        $statement = $db->prepare('DELETE FROM sessions WHERE `key` = ?');
        $statement->bind_param('s', $this->rootSession[0]);
        $statement->execute();
    }

    #[Test]
    public function aValidSubmissionCreatesOneResponseAndReplayIsIdempotent(): void
    {
        $this->publishForm();
        $token = $this->token();

        $first = $this->submit($token, [$this->questionId => 'Jean']);
        self::assertSame(200, $first['code'], json_encode($first['body']));
        self::assertTrue($first['body']['submitted']);
        self::assertStringContainsString('Merci', $first['body']['message']);

        $rows = $this->db()->select(
            'SELECT * FROM form_responses WHERE form_id = %',
            [$this->formId],
        );
        self::assertCount(1, $rows);
        self::assertSame('submitted', $rows[0]->status);
        self::assertSame(['Jean'], array_values(json_decode($rows[0]->answers, true)));
        self::assertSame(hash('sha256', $token), $rows[0]->submission_token_hash);
        self::assertNotNull($rows[0]->submitted_at);

        $event = $this->db()->selectOneOrNull(
            "SELECT * FROM event_log WHERE event_type = 'form.response.submitted' AND subject_id = %",
            [(int) $rows[0]->id],
        );
        self::assertNotNull($event);
        $eventData = json_decode((string) $event->data, true);
        self::assertSame($this->formId, $eventData['form']['id']);
        self::assertArrayNotHasKey('answers', $eventData);

        $binding = $this->db()->selectOneOrNull(
            'SELECT * FROM form_response_bindings WHERE response_id = %',
            [(int) $rows[0]->id],
        );
        self::assertNotNull($binding);
        self::assertSame('plg_form', $binding->owner_extension);
        self::assertSame('page:1;node:test', $binding->owner_id);

        // Le même jeton renvoie le même succès sans créer de seconde ligne.
        $replay = $this->submit($token, [$this->questionId => 'Jean']);
        self::assertSame(200, $replay['code'], json_encode($replay['body']));
        self::assertTrue($replay['body']['submitted']);
        self::assertSame(1, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM form_responses WHERE form_id = %',
            [$this->formId],
        )->total);
        self::assertSame(1, (int) $this->db()->selectOneOrNull(
            "SELECT COUNT(*) AS total FROM event_log WHERE event_type = 'form.response.submitted' AND subject_id = %",
            [(int) $rows[0]->id],
        )->total);
    }

    #[Test]
    public function aDeletedResponseCannotBeRecreatedWithTheSameToken(): void
    {
        $this->publishForm();
        $token = $this->token();
        $first = $this->submit($token, [$this->questionId => 'Jean']);
        self::assertSame(200, $first['code'], json_encode($first['body']));

        $row = $this->db()->selectOneOrNull(
            'SELECT * FROM form_responses WHERE form_id = % ORDER BY id DESC LIMIT 1',
            [$this->formId],
        );
        self::assertNotNull($row);

        $deleted = $this->deleteResponse((int) $row->id);
        self::assertTrue($deleted['deleted']);
        self::assertSame(0, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM form_responses WHERE form_id = %',
            [$this->formId],
        )->total);

        $replay = $this->submit($token, [$this->questionId => 'Jean']);
        self::assertSame(200, $replay['code'], json_encode($replay['body']));
        self::assertTrue($replay['body']['submitted']);
        self::assertSame(0, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM form_responses WHERE form_id = %',
            [$this->formId],
        )->total);
        self::assertSame(1, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM form_consumed_tokens WHERE form_id = %',
            [$this->formId],
        )->total);
    }

    #[Test]
    public function aNonStoringFormRunsAScenarioAndDisplaysItsReturn(): void
    {
        $this->createScenario();
        $this->publishForm(function (array &$content): void {
            $content['settings']['store_responses'] = false;
            $content['settings']['show_scenario_result'] = true;
            $content['settings']['success_message'] = 'Merci.';
            $content['automations']['submission_scenario'] = $this->scenarioKey;
        });

        $submitted = $this->submit($this->token(), [$this->questionId => 'Jean']);
        self::assertSame(200, $submitted['code'], json_encode($submitted['body']));
        self::assertTrue($submitted['body']['submitted']);
        self::assertStringContainsString('Message scénario', $submitted['body']['message']);
        self::assertSame('success', $submitted['body']['automation']['status'], json_encode($submitted['body']));
        self::assertSame('Message scénario', $submitted['body']['automation']['output']);

        self::assertSame(0, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM form_responses WHERE form_id = %',
            [$this->formId],
        )->total);
        self::assertSame(1, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM form_consumed_tokens WHERE form_id = %',
            [$this->formId],
        )->total);
        self::assertSame(1, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM automation_runs WHERE scenario_id = %',
            [$this->scenarioId],
        )->total);
    }

    #[Test]
    public function aStoredResponseCanBeReadByTechnicalName(): void
    {
        $this->createScenario('function main() { return form::getAnswer($input->response_id, "nom"); }');
        $this->publishForm(function (array &$content): void {
            $content['pages'][0]['sections'][0]['elements'][0]['technical_name'] = 'nom';
            $content['automations']['submission_scenario'] = $this->scenarioKey;
            $content['settings']['show_scenario_result'] = true;
        });

        $submitted = $this->submit($this->token(), [$this->questionId => 'Jean']);
        self::assertSame(200, $submitted['code'], json_encode($submitted['body']));
        self::assertTrue($submitted['body']['submitted']);
        self::assertSame('success', $submitted['body']['automation']['status'], json_encode($submitted['body']));
        self::assertSame('Jean', $submitted['body']['automation']['output']);
        self::assertStringContainsString('Jean', $submitted['body']['message']);
        self::assertSame(1, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM form_responses WHERE form_id = %',
            [$this->formId],
        )->total);
    }

    #[Test]
    public function aPreparedOptionIsRevalidatedAtSubmission(): void
    {
        $this->createScenario(
            'function main() { return ["patches" => [["target" => "choix", "kind" => "options", '
                . '"options" => [["value" => "prepared", "label" => "Préparé", "disabled" => false]]]]]; }',
            'form.display.prepare',
        );
        $this->publishForm(function (array &$content): void {
            $this->selectId = $this->uuid();
            array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [[
                'id' => $this->selectId,
                'kind' => 'question',
                'type' => 'form.question.select',
                'label' => 'Choix',
                'help' => '',
                'required' => false,
                'default' => null,
                'technical_name' => 'choix',
                'validation' => [],
                'config' => [
                    'options_source' => ['mode' => 'automation', 'scenario_key' => $this->scenarioKey],
                ],
                'ui' => [],
            ]]);
            $content['automations']['display_scenario'] = $this->scenarioKey;
        });

        $accepted = $this->submit($this->token(), [
            $this->questionId => 'Jean',
            $this->selectId => 'prepared',
        ]);
        self::assertSame(200, $accepted['code'], json_encode($accepted['body']));
        self::assertTrue($accepted['body']['submitted']);

        $refused = $this->submit($this->token(), [
            $this->questionId => 'Jean',
            $this->selectId => 'stale',
        ]);
        self::assertSame(422, $refused['code'], json_encode($refused['body']));
        self::assertArrayHasKey($this->selectId, $refused['body']['errors'] ?? []);
        self::assertSame(1, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM form_responses WHERE form_id = %',
            [$this->formId],
        )->total);
    }

    #[Test]
    public function aScenarioFailureLeavesTheStoredResponseInPlace(): void
    {
        $this->createScenario('function main() { return form::getAnswer($input->response_id, "absent"); }');
        $this->publishForm(function (array &$content): void {
            $content['automations']['submission_scenario'] = $this->scenarioKey;
            $content['settings']['show_scenario_result'] = true;
        });

        $submitted = $this->submit($this->token(), [$this->questionId => 'Jean']);
        self::assertSame(200, $submitted['code'], json_encode($submitted['body']));
        self::assertTrue($submitted['body']['submitted']);
        self::assertSame('failed', $submitted['body']['automation']['status']);
        self::assertSame(1, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM form_responses WHERE form_id = %',
            [$this->formId],
        )->total);
    }

    #[Test]
    public function aResponseMapFromTheScenarioIsDisplayedWithItsLevel(): void
    {
        $this->createScenario('function main() { return res::warning("Réponse bien prise en compte."); }');
        $this->publishForm(function (array &$content): void {
            $content['settings']['store_responses'] = false;
            $content['settings']['show_scenario_result'] = true;
            $content['settings']['success_message'] = 'Merci.';
            $content['automations']['submission_scenario'] = $this->scenarioKey;
        });

        $submitted = $this->submit($this->token(), [$this->questionId => 'Jean']);
        self::assertSame(200, $submitted['code'], json_encode($submitted['body']));
        self::assertTrue($submitted['body']['submitted']);
        self::assertSame('success', $submitted['body']['automation']['status']);
        self::assertSame('WARNING', $submitted['body']['automation']['level']);
        self::assertSame('Réponse bien prise en compte.', $submitted['body']['automation']['message']);
        self::assertTrue($submitted['body']['automation']['show']);
        self::assertStringNotContainsString('Réponse bien prise en compte.', $submitted['body']['message']);
    }

    #[Test]
    public function anInvalidAnswerReturns422AndWritesNothing(): void
    {
        $this->publishForm();

        $refused = $this->submit($this->token(), []);

        self::assertSame(422, $refused['code'], json_encode($refused['body']));
        self::assertFalse($refused['body']['submitted']);
        self::assertContains('required', $refused['body']['errors'][$this->questionId]);
        self::assertSame(0, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM form_responses WHERE form_id = %',
            [$this->formId],
        )->total);
    }

    #[Test]
    public function aForgedTokenIsRefused(): void
    {
        $this->publishForm();
        $token = $this->token();
        $last = substr($token, -1);
        $token = substr($token, 0, -1) . ($last === 'A' ? 'B' : 'A');

        $refused = $this->submit($token, [$this->questionId => 'Jean']);

        self::assertSame(400, $refused['code'], json_encode($refused['body']));
        self::assertSame('invalid_token', $refused['body']['code']);
        self::assertSame(0, (int) $this->db()->selectOneOrNull(
            'SELECT COUNT(*) AS total FROM form_responses WHERE form_id = %',
            [$this->formId],
        )->total);
    }

    #[Test]
    public function thePageComponentExposesProjectedContentAndToken(): void
    {
        $this->publishForm();

        $application = new Application($this->environment->configuration());
        $application->initialiseOrThrow(new Request(host: TestFixtures::SITE_HOST));

        $page = new Page($application);
        $page->id = 1;
        $page->space_id = 2;

        $context = new PageRenderContext(
            pageId: (int) $page->id,
            spaceId: (int) $page->space_id,
            locale: 'fr',
            mode: PageRenderMode::PUBLIC,
            renderChildren: static fn (): string => '',
            visibility: static fn (): bool => true,
            classes: static fn (): string => '',
            projectText: static fn (mixed $value): string => is_string($value) ? $value : '',
        );

        $component = new UserForm($application);
        $props = $component->getPublicProps((object) [
            'id' => 'node-1',
            'props' => (object) ['form_id' => $this->formId],
        ], $context);

        self::assertFalse($props->unavailable ?? false);
        self::assertNotSame('', $props->token);
        self::assertSame('create', $props->mode);
        self::assertArrayHasKey($this->questionId, $props->initial_answers);
        self::assertSame('Votre nom', $props->content['pages'][0]['sections'][0]['elements'][0]['label']);
        self::assertSame('Envoyer', $props->content['pages'][0]['sections'][0]['elements'][1]['config']['label']);
    }

    #[Test]
    public function theRateLimiterStopsAfterTheConfiguredLimit(): void
    {
        $application = new Application($this->environment->configuration());
        (new ReflectionProperty(Application::class, 'database'))->setValue($application, new Database($application));
        $limiter = $application->getOrAddSharedExtensionsClass(FormRateLimiter::class);
        self::assertInstanceOf(FormRateLimiter::class, $limiter);

        $bucket = $limiter->fingerprint($this->secret, 999, 600);

        self::assertTrue($limiter->hit($bucket, 'submission', 600, 2));
        self::assertTrue($limiter->hit($bucket, 'submission', 600, 2));
        self::assertFalse($limiter->hit($bucket, 'submission', 600, 2));
    }

    #[Test]
    public function conditionsRecomputeControlledValuesAndNullHiddenAnswers(): void
    {
        $this->publishForm(function (array &$content): void {
            $elements = &$content['pages'][0]['sections'][0]['elements'];
            $controlled = [
                'id' => $this->uuid(),
                'kind' => 'question',
                'type' => 'form.question.text',
                'label' => 'Valeur calculée',
                'help' => '',
                'required' => false,
                'default' => null,
                'technical_name' => 'valeur_calculee',
                'validation' => [],
                'config' => ['max_length' => 255],
                'ui' => [],
            ];
            $hidden = [
                'id' => $this->uuid(),
                'kind' => 'question',
                'type' => 'form.question.email',
                'label' => 'E-mail masqué',
                'help' => '',
                'required' => true,
                'default' => null,
                'technical_name' => 'email_masque',
                'validation' => [],
                'config' => ['max_length' => 254],
                'ui' => [],
            ];
            array_splice($elements, 1, 0, [$controlled, $hidden]);
            $this->controlledId = $controlled['id'];
            $this->hiddenId = $hidden['id'];

            $content['rules'] = [[
                'id' => $this->uuid(),
                'enabled' => true,
                'when' => ['question' => $this->questionId, 'operator' => 'is_not_empty'],
                'then' => [
                    ['action' => 'set_value', 'target' => $this->controlledId, 'value' => 'calculé'],
                    ['action' => 'hide', 'target' => $this->hiddenId],
                ],
            ]];
        });

        $submitted = $this->submit($this->token(), [
            $this->questionId => 'cache',
            $this->controlledId => 'valeur client',
            $this->hiddenId => 'pas-un-email',
        ]);
        self::assertSame(200, $submitted['code'], json_encode($submitted['body']));

        $row = $this->db()->selectOneOrNull(
            'SELECT answers FROM form_responses WHERE form_id = % AND version_id = %',
            [$this->formId, $this->versionId],
        );
        self::assertNotNull($row);
        $answers = json_decode($row->answers, true);

        self::assertSame('cache', $answers[$this->questionId]);
        self::assertSame('calculé', $answers[$this->controlledId]);
        self::assertNull($answers[$this->hiddenId]);
    }

    private function createScenario(
        string $source = 'function main() { return "Message scénario"; }',
        string $triggerId = 'form.response.submitted',
    ): void
    {
        $this->scenarioKey = 'form_test_' . bin2hex(random_bytes(4));
        $db = $this->db();

        $db->execute(
            "INSERT INTO automation_scenarios
                (space_id, `key`, name, description, status, principal_mode, execution_user_id, created_by, created)
             VALUES (2, %, %, '', 'active', 'author', 1, 1, current_timestamp())",
            [$this->scenarioKey, 'Test formulaire ' . $this->scenarioKey],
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
             VALUES (%, 2, %, 'main', '{}', NULL, 1, current_timestamp())",
            [$this->scenarioId, $triggerId],
        );
    }

    private function publishForm(?callable $configure = null): void
    {
        $created = $this->admin(RequestMethod::POST, '', ['spaceId' => 2, 'title' => 'Soumission publique']);
        self::assertFalse($created['error'], json_encode($created));

        $this->formId = (int) $created['form']['id'];
        $content = $created['draft']['content'];
        $question = &$content['pages'][0]['sections'][0]['elements'][0];
        $question['label'] = 'Votre nom';
        $question['required'] = true;
        $this->questionId = $question['id'];
        unset($question);
        $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';

        if ($configure !== null) $configure($content);

        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertTrue($preflight['valid'], json_encode($preflight));

        $published = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
        ]);
        self::assertSame('FORM_PUBLISHED', $published['code'] ?? null, json_encode($published));
        $this->versionId = (int) $published['published']['id'];
    }

    private function token(): string
    {
        $service = new FormSubmissionToken($this->secret);

        return $service->issue([
            'form_id' => (int) $this->formId,
            'version_id' => (int) $this->versionId,
            'owner_extension' => 'plg_form',
            'owner_type' => 'page-component',
            'owner_id' => 'page:1;node:test',
            'session_fingerprint' => $service->sessionFingerprint($this->rootSession[1]),
        ]);
    }

    /**
     * @param array<string, mixed> $answers
     * @return array{code: int, body: array<string, mixed>}
     */
    private function submit(string $token, array $answers): array
    {
        [$key, $csrf] = $this->rootSession;

        $request = new Request(
            method: RequestMethod::POST,
            uri: '/form/api/submissions',
            body: ['token' => $token, 'answers' => json_encode($answers)],
            headers: ['X-CSRF-Token' => $csrf],
            cookies: ['session_key' => $key],
            host: TestFixtures::SITE_HOST,
        );
        $application = new Application($this->environment->configuration());
        $application->initialiseOrThrow($request);
        $response = $application->executeAndGetResponse();

        return [
            'code' => $response->code,
            'body' => json_decode($response->body ?? '', true) ?? [],
        ];
    }

    /** @param array<string, mixed> $body @return array<string, mixed> */
    private function admin(RequestMethod $method, string $path, array $body = []): array
    {
        [$key, $csrf] = $this->rootSession;

        $request = new Request(
            method: $method,
            uri: '/administrator/api/forms' . ($path === '' ? '' : '/' . $path),
            body: $body,
            headers: ['X-CSRF-Token' => $csrf],
            cookies: ['session_key' => $key],
            host: TestFixtures::SITE_HOST,
        );
        $application = new Application($this->environment->configuration());
        $application->initialiseOrThrow($request);

        return json_decode($application->executeAndGetResponse()->body ?? '', true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private function deleteResponse(int $responseId): array
    {
        [$key, $csrf] = $this->rootSession;

        $request = new Request(
            method: RequestMethod::POST,
            uri: '/administrator/api/form-responses/' . $responseId . '/delete',
            body: [],
            headers: ['X-CSRF-Token' => $csrf],
            cookies: ['session_key' => $key],
            host: TestFixtures::SITE_HOST,
        );
        $application = new Application($this->environment->configuration());
        $application->initialiseOrThrow($request);

        return json_decode($application->executeAndGetResponse()->body ?? '', true, flags: JSON_THROW_ON_ERROR);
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

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private function db(): Database
    {
        $application = new Application($this->environment->configuration());
        $db = new Database($application);
        (new ReflectionProperty(Application::class, 'database'))->setValue($application, $db);

        return $db;
    }
}
