<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Runtime\FormSubmissionToken;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Liste, lecture, modification et suppression des réponses.
 */
final class FormResponseAdminIntegrationTest extends TestCase
{
    private TestEnvironment $environment;
    private TestDatabase $database;
    private array $rootSession;
    private ?int $formId = null;
    private ?int $versionId = null;
    private string $secret;
    /** @var list<int> */
    private array $responseIds = [];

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

        if ($this->formId !== null) {
            $formId = (int) $this->formId;
            $db->query("DELETE FROM event_log WHERE subject_type = 'form' AND subject_id = " . $formId);
            $db->query('DELETE FROM form_consumed_tokens WHERE form_id = ' . $formId);
            if ($this->responseIds !== []) {
                $db->query("DELETE FROM event_log WHERE subject_type = 'form_response' AND subject_id IN ("
                    . implode(',', $this->responseIds) . ')');
            }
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
    public function listReadUpdateAndDeleteAResponse(): void
    {
        $textId = $this->publishForm();
        $submitted = $this->submit([$textId => 'Jean']);
        self::assertSame(200, $submitted['code'], json_encode($submitted['body']));
        $responseId = (int) $this->responseRow()->id;
        $this->responseIds[] = $responseId;
        $submittedAt = $this->responseRow()->submitted_at;

        $list = $this->api(RequestMethod::GET, $this->formId . '/responses?status=submitted&page=1&perPage=20');
        self::assertCount(1, $list['items']);
        self::assertSame(1, $list['total']);
        self::assertSame('Admin Admin', $list['items'][0]['respondent_name']);
        self::assertTrue($list['permissions']['read']);
        self::assertTrue($list['permissions']['edit']);
        self::assertTrue($list['permissions']['delete']);

        $detail = $this->api(RequestMethod::GET, (string) $responseId, [], '/administrator/api/form-responses');
        self::assertSame('Jean', $detail['initial_answers'][$textId]);
        self::assertSame('Jean', $detail['answers'][0]['display']);
        self::assertCount(1, $detail['content']['pages']);
        self::assertNotNull($detail['binding']);
        self::assertSame('plg_form', $detail['binding']['owner_extension']);

        $updated = $this->api(RequestMethod::POST, (string) $responseId, [
            'answers' => json_encode([$textId => 'Marie']),
        ], '/administrator/api/form-responses');
        self::assertTrue($updated['saved'], json_encode($updated));
        self::assertSame('Marie', $updated['response']['answers'][0]['display']);
        self::assertSame($submittedAt, $this->responseRow()->submitted_at);
        self::assertNotNull($this->database->connection()->query(
            "SELECT id FROM event_log WHERE event_type = 'form.response.updated' AND subject_id = " . $responseId
        )->fetch_object());

        $refused = $this->api(RequestMethod::POST, (string) $responseId, [
            'answers' => json_encode([$textId => '']),
        ], '/administrator/api/form-responses');
        self::assertFalse($refused['saved'], json_encode($refused));
        self::assertContains('required', $refused['errors'][$textId]);
        self::assertSame('Marie', json_decode($this->responseRow()->answers, true)[$textId]);

        $deleted = $this->api(RequestMethod::POST, $responseId . '/delete', [], '/administrator/api/form-responses');
        self::assertTrue($deleted['deleted']);
        self::assertNull($this->database->connection()->query(
            'SELECT id FROM form_responses WHERE id = ' . $responseId
        )->fetch_object());
        self::assertNull($this->database->connection()->query(
            'SELECT id FROM form_response_bindings WHERE response_id = ' . $responseId
        )->fetch_object());
        self::assertNotNull($this->database->connection()->query(
            "SELECT id FROM event_log WHERE event_type = 'form.response.deleted' AND subject_id = " . $responseId
        )->fetch_object());
    }

    #[Test]
    public function aDraftResponseCanBeSavedWithoutItsRequiredAnswers(): void
    {
        $textId = $this->publishForm();
        $this->insertDraftResponse([]);
        $responseId = (int) $this->responseRow()->id;
        $this->responseIds[] = $responseId;

        $updated = $this->api(RequestMethod::POST, (string) $responseId, [
            'answers' => json_encode([$textId => null]),
        ], '/administrator/api/form-responses');

        self::assertTrue($updated['saved'], json_encode($updated));
        self::assertNull($updated['response']['initial_answers'][$textId]);
    }

    private function publishForm(): string
    {
        $created = $this->api(RequestMethod::POST, '', ['spaceId' => 2, 'title' => 'Réponses']);
        self::assertFalse($created['error'], json_encode($created));
        $this->formId = (int) $created['form']['id'];
        $content = $created['draft']['content'];
        $text = &$content['pages'][0]['sections'][0]['elements'][0];
        $text['label'] = 'Nom';
        $text['required'] = true;
        $textId = (string) $text['id'];
        unset($text);
        $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';

        $saved = $this->api(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->api(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertTrue($preflight['valid'], json_encode($preflight));

        $published = $this->api(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
        ]);
        self::assertSame('FORM_PUBLISHED', $published['code'] ?? null, json_encode($published));
        $this->versionId = (int) $published['published']['id'];

        return $textId;
    }

    /** @param array<string, mixed> $answers @return array{code: int, body: array<string, mixed>} */
    private function submit(array $answers): array
    {
        $service = new FormSubmissionToken($this->secret);
        $token = $service->issue([
            'form_id' => (int) $this->formId,
            'version_id' => (int) $this->versionId,
            'owner_extension' => 'plg_form',
            'owner_type' => 'page-component',
            'owner_id' => 'page:1;node:test',
            'session_fingerprint' => $service->sessionFingerprint($this->rootSession[1]),
        ]);

        $response = $this->request(
            RequestMethod::POST,
            '/form/api/submissions',
            ['token' => $token, 'answers' => json_encode($answers)],
        );

        return ['code' => $response->code, 'body' => json_decode($response->body ?? '', true) ?? []];
    }

    /** @param array<string, mixed> $body @return array<string, mixed> */
    private function api(
        RequestMethod $method,
        string $path,
        array $body = [],
        string $prefix = '/administrator/api/forms',
    ): array {
        $uri = rtrim($prefix, '/') . ($path === '' ? '' : '/' . ltrim($path, '/'));
        $response = $this->request($method, $uri, $body);

        return json_decode($response->body ?? '', true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $body */
    private function request(RequestMethod $method, string $uri, array $body = []): object
    {
        [$key, $csrf] = $this->rootSession;

        $request = new Request(
            method: $method,
            uri: $uri,
            body: $body,
            headers: ['X-CSRF-Token' => $csrf],
            cookies: ['session_key' => $key],
            host: TestFixtures::SITE_HOST,
        );
        $application = new Application($this->environment->configuration());
        $application->initialiseOrThrow($request);

        return $application->executeAndGetResponse();
    }

    private function responseRow(): object
    {
        $row = $this->database->connection()->query(
            'SELECT * FROM form_responses WHERE form_id = ' . (int) $this->formId . ' ORDER BY id DESC LIMIT 1'
        )->fetch_object();
        self::assertIsObject($row);

        return $row;
    }

    /** @param array<string, mixed> $answers */
    private function insertDraftResponse(array $answers): void
    {
        $statement = $this->database->connection()->prepare(
            "INSERT INTO form_responses
             (space_id, form_id, version_id, respondent_user_id, status, answers, evaluation,
              evaluation_algorithm_version, submission_token_hash, submitted_at, created, created_by)
             VALUES (2, ?, ?, NULL, 'draft', ?, NULL, NULL, NULL, NULL, UTC_TIMESTAMP(), 1)"
        );
        $encoded = json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $statement->bind_param('iis', $this->formId, $this->versionId, $encoded);
        $statement->execute();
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

    private function db(): Database
    {
        $application = new Application($this->environment->configuration());
        $db = new Database($application);
        (new ReflectionProperty(Application::class, 'database'))->setValue($application, $db);

        return $db;
    }
}
