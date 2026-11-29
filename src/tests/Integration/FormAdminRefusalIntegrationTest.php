<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Refus attendus du cycle administratif : validation, preflight périmé,
 * archivage et cloisonnement des Spaces.
 */
final class FormAdminRefusalIntegrationTest extends TestCase
{
    private TestEnvironment $environment;
    private TestDatabase $database;
    private array $rootSession;
    private array $sessions = [];
    private array $formIds = [];
    private ?int $userId = null;
    private ?int $groupId = null;
    private bool $permissionAdded = false;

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

        foreach ($this->formIds as $formId) {
            $db->query('DELETE FROM form_response_bindings WHERE response_id IN '
                . '(SELECT id FROM form_responses WHERE form_id = ' . (int) $formId . ')');
            $db->query('DELETE FROM form_responses WHERE form_id = ' . (int) $formId);
            $db->query('DELETE FROM form_versions WHERE form_id = ' . (int) $formId);
            $db->query('DELETE FROM form_definitions WHERE id = ' . (int) $formId);
        }

        if ($this->permissionAdded) {
            $db->query("DELETE FROM acl_permissions WHERE role_id = 4 AND extension = 'plg_form' AND name = 'VIEW'");
        }
        if ($this->groupId !== null) {
            $db->query('DELETE FROM acl_map WHERE group_id = ' . $this->groupId);
            $db->query('DELETE FROM user_groups_map WHERE group_id = ' . $this->groupId);
            $db->query('DELETE FROM user_groups WHERE id = ' . $this->groupId);
        }
        if ($this->userId !== null) {
            $db->query('DELETE FROM users WHERE id = ' . $this->userId);
        }
        foreach ($this->sessions as $key) {
            $statement = $db->prepare('DELETE FROM sessions WHERE `key` = ?');
            $statement->bind_param('s', $key);
            $statement->execute();
        }
    }

    #[Test]
    public function anInvalidDraftIsRejectedWithoutWriting(): void
    {
        [$formId, $content] = $this->createPublishableForm();
        $content['propriete_inconnue'] = true;

        $response = $this->api($formId . '/draft', RequestMethod::POST, [
            'content' => json_encode($content),
        ]);

        self::assertFalse($response['saved']);
        self::assertFalse($response['validation']['valid']);
        self::assertContains('unknown_property', array_column($response['validation']['errors'], 'code'));

        // Le contenu stocké est resté celui du dernier brouillon valide.
        $stored = $this->storedContent($formId);
        self::assertArrayNotHasKey('propriete_inconnue', $stored);
    }

    #[Test]
    public function thePreviewProjectsTheDraftWithoutWriting(): void
    {
        [$formId, $content] = $this->createPublishableForm();
        $questionId = $content['pages'][0]['sections'][0]['elements'][0]['id'];

        $preview = $this->api($formId . '/preview', RequestMethod::GET);

        self::assertTrue($preview['available'], json_encode($preview));
        self::assertTrue($preview['is_draft']);
        self::assertSame('Votre nom', $preview['content']['pages'][0]['sections'][0]['elements'][0]['label']);
        self::assertArrayHasKey($questionId, $preview['initial_answers']);

        // L'aperçu ne crée aucune réponse ni version supplémentaire.
        self::assertSame(0, (int) $this->database->connection()->query(
            'SELECT COUNT(*) AS total FROM form_responses WHERE form_id = ' . $formId
        )->fetch_assoc()['total']);
    }

    #[Test]
    public function aDraftModifiedAfterPreflightCannotBePublished(): void
    {
        [$formId, $content] = $this->createPublishableForm();

        $preflight = $this->api($formId . '/publish/preflight', RequestMethod::POST);
        self::assertTrue($preflight['valid'], json_encode($preflight));

        // Modifier le brouillon sans repasser par un nouveau preflight.
        $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Votre nom modifié';
        $saved = $this->api($formId . '/draft', RequestMethod::POST, ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $raw = $this->apiRaw($formId . '/publish', RequestMethod::POST, [
            'contentHash' => $preflight['content_hash'],
        ]);

        self::assertSame(409, $raw['code']);
        $body = json_decode($raw['body'], true);
        self::assertSame('FORM_PREFLIGHT_STALE', $body['code'] ?? null);

        $published = $this->database->connection()->query(
            'SELECT COUNT(*) AS total FROM form_versions WHERE form_id = ' . $formId . " AND status = 'published'"
        )->fetch_assoc();
        self::assertSame(0, (int) $published['total']);
    }

    #[Test]
    public function anArchivedFormRefusesSavesAndKeepsItsData(): void
    {
        [$formId, $content] = $this->createPublishableForm();

        $archived = $this->api($formId . '/archive', RequestMethod::POST);
        self::assertSame('archived', $archived['form']['status']);

        $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Trop tard';
        $raw = $this->apiRaw($formId . '/draft', RequestMethod::POST, ['content' => json_encode($content)]);
        $refusal = json_decode($raw['body'], true);
        self::assertTrue(($refusal['is_message'] ?? false) === true || $raw['code'] >= 400, $raw['body']);

        // Les versions restent consultables et le dernier libellé n'a pas changé.
        self::assertNotSame('Trop tard', $this->storedContent($formId)['pages'][0]['sections'][0]['elements'][0]['label']);

        // L'archivage est idempotent.
        $again = $this->api($formId . '/archive', RequestMethod::POST);
        self::assertSame('archived', $again['form']['status']);
    }

    #[Test]
    public function theDirectoryIsLimitedToSpacesWhereTheUserCanView(): void
    {
        // Un formulaire dans le Space site, invisible pour un compte limité au
        // Space racine.
        [$formId] = $this->createPublishableForm(1);

        $this->createViewerOnSpace(2);
        $viewer = $this->session($this->userId, 2);

        $directory = $this->api('', RequestMethod::GET, [], $viewer);
        self::assertNotContains($formId, array_column($directory['forms'], 'id'));

        // Le compte voit le Space site, sans formulaire : le menu reste vide.
        self::assertSame([2], array_column($directory['spaces'], 'id'));
        self::assertFalse($directory['spaces'][0]['can_create']);
    }

    /**
     * Crée un formulaire du Space 2, complète le brouillon et renvoie son ID.
     *
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function createPublishableForm(int $spaceId = 2): array
    {
        $created = $this->api('', RequestMethod::POST, ['spaceId' => $spaceId, 'title' => 'Formulaire de refus']);
        self::assertFalse($created['error'], json_encode($created));

        $formId = (int) $created['form']['id'];
        $this->formIds[] = $formId;
        $content = $created['draft']['content'];
        $content['pages'][0]['sections'][0]['elements'][0]['label'] = ['fr' => 'Votre nom', 'en' => 'Your name'];

        $saved = $this->api($formId . '/draft', RequestMethod::POST, ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        return [$formId, $content];
    }

    /** @return array<string, mixed> */
    private function storedContent(int $formId): array
    {
        $row = $this->database->connection()->query(
            'SELECT content FROM form_versions WHERE form_id = ' . $formId . " AND status = 'draft' LIMIT 1"
        )->fetch_assoc();

        return json_decode((string) ($row['content'] ?? '{}'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Crée un compte avec plg_form__VIEW sur un seul Space. */
    private function createViewerOnSpace(int $spaceId): void
    {
        $db = $this->database->connection();

        $db->query("INSERT INTO users (space_id, first_name, last_name, email, password, params) VALUES "
            . "(" . $spaceId . ", 'Lecture', 'Formulaire', 'form-viewer-" . bin2hex(random_bytes(6)) . "@integration.test', 'unused', '{}')");
        $this->userId = (int) $db->insert_id;

        $db->query("INSERT INTO user_groups (space_id, parent_id, type, name) VALUES "
            . "(" . $spaceId . ", 1, 1, 'form-viewer-" . $this->userId . "')");
        $this->groupId = (int) $db->insert_id;

        $db->query('INSERT INTO user_groups_map (user_id, group_id) VALUES (' . $this->userId . ', ' . $this->groupId . ')');
        $db->query('INSERT INTO acl_map (role_id, group_id, space_id) VALUES (4, ' . $this->groupId . ', ' . $spaceId . ')');

        // ROOT reçoit la permission par migration ; on l'ajoute au rôle 4 pour
        // ce scénario, puis on la retire au nettoyage.
        $db->query("INSERT INTO acl_permissions (role_id, extension, name) VALUES (4, 'plg_form', 'VIEW')");
        $this->permissionAdded = true;
    }

    /** @return array{0: string, 1: string} */
    private function session(int $userId, int $spaceId = 2): array
    {
        $key = bin2hex(random_bytes(24));
        $csrf = bin2hex(random_bytes(32));
        $data = serialize(['user_id' => $userId, 'current_space_id' => $spaceId, 'csrf_token' => $csrf]);
        $statement = $this->database->connection()->prepare(
            'INSERT INTO sessions (`key`, `user_id`, `data`) VALUES (?, ?, ?)'
        );
        $statement->bind_param('sis', $key, $userId, $data);
        $statement->execute();
        $this->sessions[] = $key;

        return [$key, $csrf];
    }

    /** @param array<string, mixed> $body @return array<string, mixed> */
    private function api(string $path, RequestMethod $method, array $body = [], ?array $session = null): array
    {
        $raw = $this->apiRaw($path, $method, $body, $session);

        return json_decode($raw['body'], true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $body
     * @param array{0: string, 1: string}|null $session
     * @return array{code: int, body: string}
     */
    private function apiRaw(string $path, RequestMethod $method, array $body = [], ?array $session = null): array
    {
        [$key, $csrf] = $session ?? $this->rootSession;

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
        $response = $application->executeAndGetResponse();

        return ['code' => $response->code, 'body' => $response->body ?? ''];
    }
}
