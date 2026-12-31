<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormResponseView;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeException;
use YTassy\Tycms\CoreExts\Form\ExtensionApiAdapter\V1\FormResponseService;
use YTassy\Tycms\DB\Database;

use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Persistance d'une réponse et de sa liaison d'hôte.
 *
 * Le test ne vérifie pas d'ACL : c'est le rôle du WF appelant.
 */
final class FormResponseServiceIntegrationTest extends TestCase
{
    private TestEnvironment $environment;
    private TestDatabase $database;
    private Application $application;
    private Database $db;
    private int $definitionId = 0;
    private int $versionId = 0;

    protected function setUp(): void
    {
        $this->environment = TestEnvironment::load();
        $this->database = new TestDatabase($this->environment);
        TestFixtures::assertPrepared($this->database);

        $this->application = new Application($this->environment->configuration());
        $this->db = new Database($this->application);
        (new ReflectionProperty(Application::class, 'database'))->setValue($this->application, $this->db);

        $this->db->execute(
            'INSERT INTO form_definitions (space_id, admin_title, status, created) VALUES (%, %, %, now())',
            [2, 'Formulaire du service', 'active'],
        );
        $this->definitionId = $this->db->getLastInsertId();

        $this->db->execute(
            'INSERT INTO form_versions
             (form_id, version_number, status, content, content_hash, schema_version, created, published_at)
             VALUES (%, %, %, %, %, %, now(), now())',
            [$this->definitionId, 1, 'published', '{}', str_repeat('a', 64), 1],
        );
        $this->versionId = $this->db->getLastInsertId();
    }

    protected function tearDown(): void
    {
        $db = $this->database->connection();

        $statements = [
            'DELETE FROM form_consumed_tokens WHERE form_id = ?',
            'DELETE FROM form_response_bindings WHERE response_id IN '
                . '(SELECT id FROM form_responses WHERE form_id = ?)',
            'DELETE FROM form_responses WHERE form_id = ?',
            'DELETE FROM form_versions WHERE form_id = ?',
            'DELETE FROM form_definitions WHERE id = ?',
        ];

        foreach ($statements as $sql) {
            $statement = $db->prepare($sql);
            $statement->bind_param('i', $this->definitionId);
            $statement->execute();
        }
    }

    #[Test]
    public function aSubmittedResponseAndItsBindingArePersisted(): void
    {
        $service = $this->service();

        $responseId = $service->createSubmitted(
            $this->definitionId,
            $this->versionId,
            ['q-text' => 'Jean', 'q-checkbox' => []],
            1,
            hash('sha256', 'jeton-unique-' . bin2hex(random_bytes(8))),
            ['owner_extension' => 'plg_form', 'owner_type' => 'page-component', 'owner_id' => 'page:1;node:abc'],
        );

        $row = $this->db->selectOneOrNull('SELECT * FROM form_responses WHERE id = %', [$responseId]);
        self::assertNotNull($row);
        self::assertSame(2, (int) $row->space_id);
        self::assertSame($this->definitionId, (int) $row->form_id);
        self::assertSame($this->versionId, (int) $row->version_id);
        self::assertSame('submitted', $row->status);
        self::assertSame(['q-text' => 'Jean', 'q-checkbox' => []], json_decode($row->answers, true));
        self::assertNotNull($row->submitted_at);

        $binding = $this->db->selectOneOrNull(
            'SELECT * FROM form_response_bindings WHERE response_id = %',
            [$responseId],
        );
        self::assertNotNull($binding);
        self::assertSame('plg_form', $binding->owner_extension);
        self::assertSame('page-component', $binding->owner_type);
        self::assertSame('page:1;node:abc', $binding->owner_id);

        $view = $service->findById($responseId);
        self::assertInstanceOf(FormResponseView::class, $view);
        self::assertSame($this->definitionId, $view->form_id);
        self::assertSame($this->versionId, $view->version_id);
        self::assertSame('submitted', $view->status);
        self::assertSame(
            ['q-text' => 'Jean', 'q-checkbox' => []],
            $service->readAnswers($responseId),
        );
    }

    #[Test]
    public function theSameSubmissionTokenCannotCreateTwoResponses(): void
    {
        $service = $this->service();
        $tokenHash = hash('sha256', 'jeton-rejoue-' . bin2hex(random_bytes(8)));

        $service->createSubmitted($this->definitionId, $this->versionId, ['q' => 1], null, $tokenHash);

        $this->expectException(FormRuntimeException::class);
        $service->createSubmitted($this->definitionId, $this->versionId, ['q' => 1], null, $tokenHash);
    }

    #[Test]
    public function aNonPublishedVersionIsRefused(): void
    {
        $this->db->execute("UPDATE form_versions SET status = 'draft' WHERE id = %", [$this->versionId]);

        $this->expectException(\InvalidArgumentException::class);
        $this->service()->createSubmitted($this->definitionId, $this->versionId, []);
    }

    #[Test]
    public function anInvalidBindingIsRefusedBeforeAnyInsert(): void
    {
        try {
            $this->service()->createSubmitted(
                $this->definitionId,
                $this->versionId,
                ['q' => 1],
                null,
                null,
                ['owner_extension' => 'invalide', 'owner_type' => 'page-component', 'owner_id' => 'x'],
            );
            self::fail('Liaison invalide acceptée.');
        } catch (\InvalidArgumentException) {
            self::assertSame(0, (int) $this->db->selectOneOrNull(
                'SELECT COUNT(*) AS total FROM form_responses WHERE form_id = %',
                [$this->definitionId],
            )->total);
        }
    }

    private function service(): FormResponseService
    {
        $service = $this->application->getOrAddSharedExtensionsClass(FormResponseService::class);
        self::assertInstanceOf(FormResponseService::class, $service);

        return $service;
    }

}
