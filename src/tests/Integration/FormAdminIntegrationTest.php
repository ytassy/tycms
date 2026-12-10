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
 * Cycle administratif réel d'un formulaire sur la base d'intégration.
 *
 * Le test couvre la création, le brouillon, la publication `keep`, la
 * publication identique et la modification après publication.
 */
final class FormAdminIntegrationTest extends TestCase
{
    private TestEnvironment $environment;
    private TestDatabase $database;
    private array $rootSession;
    private ?int $createdFormId = null;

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

        if ($this->createdFormId !== null) {
            $formId = (int) $this->createdFormId;
            $db->query("DELETE FROM event_log WHERE subject_type = 'form' AND subject_id = " . $formId);
            $db->query('DELETE FROM form_response_bindings WHERE response_id IN '
                . '(SELECT id FROM form_responses WHERE form_id = ' . $formId . ')');
            $db->query('DELETE FROM form_responses WHERE form_id = ' . $formId);
            $db->query('DELETE FROM form_versions WHERE form_id = ' . $formId);
            $db->query('DELETE FROM form_definitions WHERE id = ' . $formId);
        }

        $statement = $db->prepare('DELETE FROM sessions WHERE `key` = ?');
        $statement->bind_param('s', $this->rootSession[0]);
        $statement->execute();
    }

    #[Test]
    public function theAdministrativeCycleCreatesSavesPublishesAndUpdatesAVersion(): void
    {
        // Le catalogue alimente l'éditeur : kinds, capacités et config par défaut.
        $catalogue = $this->api('types', RequestMethod::GET);
        self::assertCount(25, $catalogue['types']);
        $byId = array_column($catalogue['types'], null, 'id');
        self::assertSame('question', $byId['form.question.text']['kind']);
        self::assertSame('static', $byId['form.static.heading']['kind']);
        self::assertSame('technical', $byId['form.technical.submit']['kind']);
        self::assertSame('content', $byId['form.static.text']['content_key']);
        self::assertSame(500, $byId['form.question.select']['max_options']);
        self::assertSame('fa-solid fa-caret-down', $byId['form.question.select']['icon']);
        self::assertSame('fa-solid fa-list', $byId['form.question.select']['category_icon']);
        self::assertSame('fa-solid fa-bolt', $byId['form.technical.submit']['category_icon']);
        self::assertContains('placeholder', $byId['form.question.select']['ui_keys']);
        self::assertSame(['placeholder'], $byId['form.question.select']['localized_ui_paths']);
        self::assertSame([], $byId['form.technical.submit']['ui_keys']);

        $created = $this->api('', RequestMethod::POST, ['spaceId' => 2, 'title' => 'Inscription atelier']);
        self::assertFalse($created['error'], json_encode($created));

        $this->createdFormId = (int) $created['form']['id'];
        self::assertSame('Inscription atelier', $created['form']['admin_title']);
        self::assertSame('draft', $created['draft']['status']);
        self::assertSame(1, $created['draft']['version_number']);
        self::assertNull($created['published']);
        self::assertCount(1, $created['draft']['content']['pages']);

        // Compléter le libellé de la question rend le brouillon publiable.
        $content = $created['draft']['content'];
        $content['pages'][0]['sections'][0]['elements'][0]['label'] = ['fr' => 'Votre nom', 'en' => 'Your name'];

        $saved = $this->api($this->createdFormId . '/draft', RequestMethod::POST, [
            'content' => json_encode($content),
            'title' => 'Inscription atelier (modifié)',
        ]);
        self::assertTrue($saved['saved'], json_encode($saved));
        self::assertSame([], $saved['validation']['errors']);
        self::assertSame('Inscription atelier (modifié)', $saved['form']['admin_title']);

        $preflight = $this->api($this->createdFormId . '/publish/preflight', RequestMethod::POST);
        self::assertTrue($preflight['valid'], json_encode($preflight));
        self::assertFalse($preflight['unchanged']);

        $published = $this->api($this->createdFormId . '/publish', RequestMethod::POST, [
            'contentHash' => $preflight['content_hash'],
        ]);
        self::assertSame("FORM_PUBLISHED", $published["code"], json_encode($published));
        self::assertSame((int) $created["draft"]["id"], (int) $published["form"]["published_version_id"]);
        self::assertNull($published['form']['draft_version_id']);

        // Un nouveau brouillon identique ne peut pas être publié une seconde fois.
        $draft = $this->api($this->createdFormId . '/draft/from-published', RequestMethod::POST);
        self::assertSame(2, $draft['draft']['version_number']);

        $samePreflight = $this->api($this->createdFormId . '/publish/preflight', RequestMethod::POST);
        self::assertTrue($samePreflight['unchanged']);

        $unchanged = $this->api($this->createdFormId . '/publish', RequestMethod::POST, [
            'contentHash' => $samePreflight['content_hash'],
        ]);
        self::assertSame('FORM_VERSION_UNCHANGED', $unchanged['code']);

        // Une modification réelle produit une nouvelle version publiée et
        // archive l'ancienne.
        $draftContent = $draft['draft']['content'];
        $draftContent['pages'][0]['sections'][0]['elements'][0]['label'] = ['fr' => 'Votre nom complet', 'en' => 'Your full name'];
        $updated = $this->api($this->createdFormId . '/draft', RequestMethod::POST, ['content' => json_encode($draftContent)]);
        self::assertTrue($updated['saved'], json_encode($updated));

        $secondPreflight = $this->api($this->createdFormId . '/publish/preflight', RequestMethod::POST);
        self::assertFalse($secondPreflight['unchanged']);
        self::assertNotSame($preflight['content_hash'], $secondPreflight['content_hash']);

        $secondPublication = $this->api($this->createdFormId . '/publish', RequestMethod::POST, [
            'contentHash' => $secondPreflight['content_hash'],
        ]);
        self::assertSame("FORM_PUBLISHED", $secondPublication["code"], json_encode($secondPublication));
        self::assertSame(2, (int) $secondPublication['published']['version_number']);

        $db = $this->database->connection();
        $archived = $db->query(
            'SELECT status FROM form_versions WHERE form_id = ' . $this->createdFormId . ' AND version_number = 1'
        )->fetch_assoc();
        self::assertSame('archived', $archived['status']);

        $events = $this->database->connection()->query(
            "SELECT event_type FROM event_log WHERE subject_type = 'form' AND subject_id = "
            . (int) $this->createdFormId . ' ORDER BY id'
        );
        $types = [];
        while ($event = $events->fetch_object()) $types[] = $event->event_type;

        self::assertContains('form.definition.created', $types);
        self::assertSame(2, count(array_keys($types, 'form.definition.published', true)));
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

    /** @param array<string, mixed> $body @return array<string, mixed> */
    private function api(string $path, RequestMethod $method, array $body = []): array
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
        $configuration = $this->environment->configuration();
        $application = new Application($configuration);
        $application->initialiseOrThrow($request);

        return json_decode($application->executeAndGetResponse()->body ?? '', true, flags: JSON_THROW_ON_ERROR);
    }
}
