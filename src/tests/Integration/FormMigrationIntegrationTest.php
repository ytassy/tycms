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
 * Publication `migrate` : rapport, confirmations, conversion et atomicité.
 */
final class FormMigrationIntegrationTest extends TestCase
{
    private TestEnvironment $environment;
    private TestDatabase $database;
    private array $rootSession;
    private ?int $formId = null;
    private ?int $versionId = null;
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
    public function migrateRequiresConfirmationThenConvertsTheResponse(): void
    {
        [$content, $ids] = $this->publishInitialForm(function (array &$content): array {
            $text = &$content['pages'][0]['sections'][0]['elements'][0];
            $text['label'] = 'Nom';
            $text['required'] = true;
            unset($text);
            $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';

            $select = $this->question('form.question.select', 'Choix', 'choix', [
                'options_source' => ['mode' => 'static', 'options' => [
                    ['value' => 'a', 'label' => 'A', 'disabled' => false],
                    ['value' => 'b', 'label' => 'B', 'disabled' => false],
                ]],
            ]);
            $remove = $this->question('form.question.text', 'À supprimer', 'a_supprimer', ['max_length' => 255]);
            $hidden = $this->question('form.question.email', 'À masquer', 'a_masquer', ['max_length' => 254]);
            $controlled = $this->question('form.question.text', 'Calculé', 'calcule', ['max_length' => 255]);
            array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [
                $select, $remove, $hidden, $controlled,
            ]);

            return [
                'select' => $select['id'],
                'remove' => $remove['id'],
                'hidden' => $hidden['id'],
                'controlled' => $controlled['id'],
            ];
        });

        $submitted = $this->submit($this->token(), [
            $this->textId($content) => 'Jean',
            $ids['select'] => 'a',
            $ids['remove'] => 'perdu',
            $ids['hidden'] => 'ancien@example.test',
            $ids['controlled'] => 'valeur client',
        ]);
        self::assertSame(200, $submitted['code'], json_encode($submitted['body']));

        $before = $this->responseRow();
        $submittedAt = $before->submitted_at;

        // Nouveau brouillon : texte devenu textarea, question supprimée,
        // question masquée, valeur contrôlée et nouvelle question.
        $draft = $this->admin(RequestMethod::POST, $this->formId . '/draft/from-published');
        $content = $draft['draft']['content'];
        $elements = &$content['pages'][0]['sections'][0]['elements'];
        $elements[0]['type'] = 'form.question.textarea';
        $elements[0]['config'] = ['max_length' => 10_000];

        foreach ($elements as $index => $element) {
            if (($element['id'] ?? null) === $ids['remove']) {
                array_splice($elements, $index, 1);
                break;
            }
        }

        $elements[] = $this->question('form.question.text', 'Nouveau', 'nouveau', ['max_length' => 255]);
        $content['rules'] = [[
            'id' => $this->uuid(),
            'enabled' => true,
            'when' => ['question' => $ids['select'], 'operator' => 'eq', 'value' => 'a'],
            'then' => [
                ['action' => 'hide', 'target' => $ids['hidden']],
                ['action' => 'set_value', 'target' => $ids['controlled'], 'value' => 'calculé'],
            ],
        ]];
        unset($elements);

        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertTrue($preflight['valid'], json_encode($preflight));
        self::assertTrue($preflight['migration']['available'], json_encode($preflight['migration']));
        self::assertSame(1, $preflight['migration']['counts']['submitted']);
        self::assertContains($ids['remove'], $preflight['migration']['required_confirmations']);
        self::assertContains($ids['hidden'], array_column($preflight['migration']['hidden_cleared'], 'question_id'));

        $refused = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'migrate',
        ]);
        self::assertSame('FORM_MIGRATION_CONFIRMATION_REQUIRED', $refused['code'] ?? null, json_encode($refused));

        $unchanged = $this->responseRow();
        self::assertSame($this->versionId, (int) $unchanged->version_id);

        $published = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'migrate',
            'confirmations' => json_encode([$ids['remove']]),
        ]);
        self::assertSame('FORM_PUBLISHED', $published['code'] ?? null, json_encode($published));
        self::assertSame(1, $published['migration']['migrated']);

        $after = $this->responseRow();
        self::assertSame((int) $published['published']['id'], (int) $after->version_id);
        self::assertSame($submittedAt, $after->submitted_at);

        $answers = json_decode($after->answers, true);
        self::assertSame('Jean', $answers[$this->textId($content)]);
        self::assertSame('a', $answers[$ids['select']]);
        self::assertArrayNotHasKey($ids['remove'], $answers);
        self::assertNull($answers[$ids['hidden']]);
        self::assertSame('calculé', $answers[$ids['controlled']]);
    }

    #[Test]
    public function incompatibleTypeBlocksMigrateButNotKeep(): void
    {
        [$content, $ids] = $this->publishInitialForm(function (array &$content): array {
            $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Nom';
            $content['pages'][0]['sections'][0]['elements'][0]['required'] = true;
            $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';
            $number = $this->question('form.question.number', 'Nombre', 'nombre', [
                'integer' => true, 'min' => 0, 'max' => 10, 'step' => 1,
            ]);
            array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$number]);

            return ['number' => $number['id']];
        });

        $submitted = $this->submit($this->token(), [
            $this->textId($content) => 'Jean',
            $ids['number'] => 5,
        ]);
        self::assertSame(200, $submitted['code'], json_encode($submitted['body']));
        $this->versionId = (int) $this->responseRow()->version_id;

        $draft = $this->admin(RequestMethod::POST, $this->formId . '/draft/from-published');
        $content = $draft['draft']['content'];
        foreach ($content['pages'][0]['sections'][0]['elements'] as $index => $element) {
            if (($element['id'] ?? null) === $ids['number']) {
                $content['pages'][0]['sections'][0]['elements'][$index]['type'] = 'form.question.text';
                $content['pages'][0]['sections'][0]['elements'][$index]['config'] = ['max_length' => 255];
            }
        }
        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertFalse($preflight['migration']['available']);
        self::assertContains('FORM_MIGRATION_INCOMPATIBLE', $preflight['migration']['reasons']);

        $refused = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'migrate',
        ]);
        self::assertSame('FORM_MIGRATION_INCOMPATIBLE', $refused['code'] ?? null, json_encode($refused));
        self::assertSame($this->versionId, (int) $this->responseRow()->version_id);

        $kept = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'keep',
        ]);
        self::assertSame('FORM_PUBLISHED', $kept['code'] ?? null, json_encode($kept));
        self::assertSame($this->versionId, (int) $this->responseRow()->version_id);
    }

    #[Test]
    public function migrateKeepsAnOptionThatBecameDisabled(): void
    {
        [$content, $ids] = $this->publishInitialForm(function (array &$content): array {
            $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Nom';
            $content['pages'][0]['sections'][0]['elements'][0]['required'] = true;
            $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';
            $select = $this->question('form.question.select', 'Choix', 'choix', [
                'options_source' => ['mode' => 'static', 'options' => [
                    ['value' => 'a', 'label' => 'A', 'disabled' => false],
                ]],
            ]);
            array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$select]);

            return ['select' => $select['id']];
        });

        $this->assertSame(200, $this->submit($this->token(), [
            $this->textId($content) => 'Jean',
            $ids['select'] => 'a',
        ])['code']);

        $draft = $this->admin(RequestMethod::POST, $this->formId . '/draft/from-published');
        $content = $draft['draft']['content'];
        foreach ($content['pages'][0]['sections'][0]['elements'] as $index => $element) {
            if (($element['id'] ?? null) === $ids['select']) {
                $content['pages'][0]['sections'][0]['elements'][$index]['config']['options_source']['options'][0]['disabled'] = true;
            }
        }
        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertTrue($preflight['migration']['available'], json_encode($preflight['migration']));

        $published = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'migrate',
        ]);
        self::assertSame('FORM_PUBLISHED', $published['code'] ?? null, json_encode($published));

        $answers = json_decode($this->responseRow()->answers, true);
        self::assertSame('a', $answers[$ids['select']]);
    }

    #[Test]
    public function aNewRequiredQuestionWithoutDefaultBlocksMigration(): void
    {
        [$content] = $this->publishInitialForm(function (array &$content): array {
            $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Nom';
            $content['pages'][0]['sections'][0]['elements'][0]['required'] = true;
            $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';

            return [];
        });

        $draft = $this->admin(RequestMethod::POST, $this->formId . '/draft/from-published');
        $content = $draft['draft']['content'];
        $content['pages'][0]['sections'][0]['elements'][] = $this->question(
            'form.question.text',
            'Obligatoire',
            'obligatoire_nouveau',
            ['max_length' => 255],
            required: true,
        );
        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertTrue($preflight['valid'], json_encode($preflight));
        self::assertFalse($preflight['migration']['available']);
        self::assertContains('FORM_MIGRATION_REQUIRED_DEFAULT', $preflight['migration']['reasons']);
    }

    #[Test]
    public function moreThanFiveHundredResponsesRefuseMigrationBeforeWriting(): void
    {
        [$content] = $this->publishInitialForm(function (array &$content): array {
            $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Nom';
            $content['pages'][0]['sections'][0]['elements'][0]['required'] = true;
            $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';

            return [];
        });

        $draft = $this->admin(RequestMethod::POST, $this->formId . '/draft/from-published');
        $content = $draft['draft']['content'];
        $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Nom modifié';
        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $db = $this->database->connection();
        $statement = $db->prepare(
            "INSERT INTO form_responses
             (space_id, form_id, version_id, respondent_user_id, status, answers, evaluation,
              evaluation_algorithm_version, submission_token_hash, submitted_at, created, created_by)
             VALUES (2, ?, ?, NULL, 'draft', '{}', NULL, NULL, NULL, NULL, UTC_TIMESTAMP(), 1)"
        );
        for ($index = 0; $index < 501; $index++) {
            $statement->bind_param('ii', $this->formId, $this->versionId);
            $statement->execute();
        }

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertTrue($preflight['valid'], json_encode($preflight));
        self::assertFalse($preflight['migration']['available']);
        self::assertSame(501, $preflight['migration']['counts']['total']);
        self::assertContains('FORM_MIGRATION_VOLUME_LIMIT', $preflight['migration']['reasons']);

        $refused = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'migrate',
        ]);
        self::assertSame('FORM_MIGRATION_VOLUME_LIMIT', $refused['code'] ?? null, json_encode($refused));

        // Aucune écriture de migration : toutes les réponses restent sur v1.
        self::assertSame(501, (int) $this->database->connection()->query(
            'SELECT COUNT(*) AS total FROM form_responses WHERE form_id = ' . (int) $this->formId
                . ' AND version_id = ' . (int) $this->versionId
        )->fetch_object()->total);
    }

    #[Test]
    public function aContextHiddenFieldBlocksMigrationButNotKeep(): void
    {
        [$content] = $this->publishInitialForm(function (array &$content): array {
            $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Nom';
            $content['pages'][0]['sections'][0]['elements'][0]['required'] = true;
            $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';

            return [];
        });

        $draft = $this->admin(RequestMethod::POST, $this->formId . '/draft/from-published');
        $content = $draft['draft']['content'];
        // Une option dynamique exige un scénario d'affichage à la publication ;
        // la migration reste néanmoins refusée par le rapport de contexte.
        $content['automations']['display_scenario'] = 'events_display';
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [[
            'id' => $this->uuid(),
            'kind' => 'question',
            'type' => 'form.question.hidden',
            'label' => 'Contexte',
            'help' => '',
            'required' => false,
            'default' => null,
            'technical_name' => 'contexte_migration',
            'validation' => [],
            'config' => ['source' => 'context', 'value' => '', 'key' => 'campaign', 'max_length' => 2_048],
            'ui' => [],
        ]]);
        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertTrue($preflight['valid'], json_encode($preflight));
        self::assertFalse($preflight['migration']['available']);
        self::assertContains('FORM_MIGRATION_CONTEXT_UNSUPPORTED', $preflight['migration']['reasons']);

        $refused = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'migrate',
        ]);
        self::assertSame('FORM_MIGRATION_CONTEXT_UNSUPPORTED', $refused['code'] ?? null, json_encode($refused));

        $kept = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'keep',
        ]);
        self::assertSame('FORM_PUBLISHED', $kept['code'] ?? null, json_encode($kept));
    }

    #[Test]
    public function oneIncompatibleResponsePreventsEveryOtherMigration(): void
    {
        [$content, $ids] = $this->publishInitialForm(function (array &$content): array {
            $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Nom';
            $content['pages'][0]['sections'][0]['elements'][0]['required'] = true;
            $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';
            $number = $this->question('form.question.number', 'Nombre', 'nombre', [
                'integer' => true, 'min' => 0, 'max' => 10, 'step' => 1,
            ]);
            array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$number]);

            return ['number' => $number['id']];
        });

        self::assertSame(200, $this->submit($this->token(), [
            $this->textId($content) => 'Jean',
        ])['code']);
        self::assertSame(200, $this->submit($this->token(), [
            $this->textId($content) => 'Marie',
            $ids['number'] => 5,
        ])['code']);
        self::assertCount(2, $this->responseRows());

        $draft = $this->admin(RequestMethod::POST, $this->formId . '/draft/from-published');
        $content = $draft['draft']['content'];
        foreach ($content['pages'][0]['sections'][0]['elements'] as $index => $element) {
            if (($element['id'] ?? null) === $ids['number']) {
                $content['pages'][0]['sections'][0]['elements'][$index]['type'] = 'form.question.text';
                $content['pages'][0]['sections'][0]['elements'][$index]['config'] = ['max_length' => 255];
            }
        }
        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertFalse($preflight['migration']['available']);

        $refused = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'migrate',
        ]);
        self::assertSame('FORM_MIGRATION_INCOMPATIBLE', $refused['code'] ?? null, json_encode($refused));

        foreach ($this->responseRows() as $response) {
            self::assertSame($this->versionId, (int) $response->version_id);
        }

        $second = $this->responseRows()[1];
        $answers = json_decode($second->answers, true);
        self::assertSame(5, $answers[$ids['number']]);
    }

    #[Test]
    public function aDraftResponseToleratesMissingRequiredAnswers(): void
    {
        [$content] = $this->publishInitialForm(function (array &$content): array {
            $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Nom';
            $content['pages'][0]['sections'][0]['elements'][0]['required'] = true;
            $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';

            return [];
        });

        $this->insertDraftResponse([]);

        $draft = $this->admin(RequestMethod::POST, $this->formId . '/draft/from-published');
        $content = $draft['draft']['content'];
        $content['pages'][0]['sections'][0]['elements'][0]['type'] = 'form.question.textarea';
        $content['pages'][0]['sections'][0]['elements'][0]['config'] = ['max_length' => 10_000];
        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertTrue($preflight['migration']['available'], json_encode($preflight['migration']));
        self::assertSame(1, $preflight['migration']['counts']['draft']);

        $published = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'migrate',
        ]);
        self::assertSame('FORM_PUBLISHED', $published['code'] ?? null, json_encode($published));

        $row = $this->responseRows()[0];
        self::assertSame((int) $published['published']['id'], (int) $row->version_id);
        $answers = json_decode($row->answers, true);
        self::assertNull($answers[$this->textId($content)]);
    }

    #[Test]
    public function aRemovedQuestionWithoutValueNeedsNoConfirmation(): void
    {
        [$content, $ids] = $this->publishInitialForm(function (array &$content): array {
            $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Nom';
            $content['pages'][0]['sections'][0]['elements'][0]['required'] = true;
            $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';
            $remove = $this->question('form.question.text', 'Supprimée', 'supprimee', ['max_length' => 255]);
            array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$remove]);

            return ['remove' => $remove['id']];
        });

        self::assertSame(200, $this->submit($this->token(), [
            $this->textId($content) => 'Jean',
            $ids['remove'] => null,
        ])['code']);

        $draft = $this->admin(RequestMethod::POST, $this->formId . '/draft/from-published');
        $content = $draft['draft']['content'];
        foreach ($content['pages'][0]['sections'][0]['elements'] as $index => $element) {
            if (($element['id'] ?? null) === $ids['remove']) {
                array_splice($content['pages'][0]['sections'][0]['elements'], $index, 1);
                break;
            }
        }
        $content['pages'][0]['sections'][0]['elements'][0]['type'] = 'form.question.textarea';
        $content['pages'][0]['sections'][0]['elements'][0]['config'] = ['max_length' => 10_000];
        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertSame([], $preflight['migration']['required_confirmations']);

        $published = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'migrate',
        ]);
        self::assertSame('FORM_PUBLISHED', $published['code'] ?? null, json_encode($published));
    }

    #[Test]
    public function aNewRequiredQuestionWithAValidDefaultIsMigrated(): void
    {
        [$content] = $this->publishInitialForm(function (array &$content): array {
            $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Nom';
            $content['pages'][0]['sections'][0]['elements'][0]['required'] = true;
            $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';

            return [];
        });

        self::assertSame(200, $this->submit($this->token(), [
            $this->textId($content) => 'Jean',
        ])['code']);

        $draft = $this->admin(RequestMethod::POST, $this->formId . '/draft/from-published');
        $content = $draft['draft']['content'];
        $content['pages'][0]['sections'][0]['elements'][0]['type'] = 'form.question.textarea';
        $content['pages'][0]['sections'][0]['elements'][0]['config'] = ['max_length' => 10_000];
        $question = $this->question('form.question.text', 'Nouvelle obligatoire', 'nouvelle_obligatoire', [
            'max_length' => 255,
        ], required: true);
        $question['default'] = 'défaut';
        $content['pages'][0]['sections'][0]['elements'][] = $question;
        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertTrue($preflight['migration']['available'], json_encode($preflight['migration']));

        $published = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'migrate',
        ]);
        self::assertSame('FORM_PUBLISHED', $published['code'] ?? null, json_encode($published));

        $answers = json_decode($this->responseRows()[0]->answers, true);
        self::assertSame('défaut', $answers[$question['id']]);
    }

    #[Test]
    public function anEvaluatedTargetBlocksMigrationButNotKeep(): void
    {
        [$content] = $this->publishInitialForm(function (array &$content): array {
            $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Nom';
            $content['pages'][0]['sections'][0]['elements'][0]['required'] = true;
            $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';

            return [];
        });

        $draft = $this->admin(RequestMethod::POST, $this->formId . '/draft/from-published');
        $content = $draft['draft']['content'];
        $content['evaluation'] = [
            'axes' => [['id' => 'autonomy', 'label' => 'Autonomie', 'coefficient' => 1]],
            'options' => [['id' => 'yes', 'label' => 'Oui', 'score' => 0.5, 'confidence' => 1]],
        ];
        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertTrue($preflight['valid'], json_encode($preflight));
        self::assertFalse($preflight['migration']['available']);
        self::assertContains('FORM_MIGRATION_EVALUATION_UNSUPPORTED', $preflight['migration']['reasons']);

        $refused = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'migrate',
        ]);
        self::assertSame('FORM_MIGRATION_EVALUATION_UNSUPPORTED', $refused['code'] ?? null, json_encode($refused));

        $kept = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'keep',
        ]);
        self::assertSame('FORM_PUBLISHED', $kept['code'] ?? null, json_encode($kept));
    }

    #[Test]
    public function allLossesMustBeConfirmedTogether(): void
    {
        [$content, $ids] = $this->publishInitialForm(function (array &$content): array {
            $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Nom';
            $content['pages'][0]['sections'][0]['elements'][0]['required'] = true;
            $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';
            $first = $this->question('form.question.text', 'Supprimée 1', 'supprimee_1', ['max_length' => 255]);
            $second = $this->question('form.question.text', 'Supprimée 2', 'supprimee_2', ['max_length' => 255]);
            array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [$first, $second]);

            return ['first' => $first['id'], 'second' => $second['id']];
        });

        self::assertSame(200, $this->submit($this->token(), [
            $this->textId($content) => 'Jean',
            $ids['first'] => 'un',
            $ids['second'] => 'deux',
        ])['code']);

        $draft = $this->admin(RequestMethod::POST, $this->formId . '/draft/from-published');
        $content = $draft['draft']['content'];
        $content['pages'][0]['sections'][0]['elements'] = array_values(array_filter(
            $content['pages'][0]['sections'][0]['elements'],
            static fn (array $element): bool => !in_array($element['id'] ?? null, [$ids['first'], $ids['second']], true),
        ));
        $content['pages'][0]['sections'][0]['elements'][0]['type'] = 'form.question.textarea';
        $content['pages'][0]['sections'][0]['elements'][0]['config'] = ['max_length' => 10_000];
        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertCount(2, $preflight['migration']['required_confirmations']);

        $partial = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'migrate',
            'confirmations' => json_encode([$ids['first']]),
        ]);
        self::assertSame('FORM_MIGRATION_CONFIRMATION_REQUIRED', $partial['code'] ?? null, json_encode($partial));
        self::assertSame($this->versionId, (int) $this->responseRows()[0]->version_id);

        $published = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'migrate',
            'confirmations' => json_encode([$ids['first'], $ids['second']]),
        ]);
        self::assertSame('FORM_PUBLISHED', $published['code'] ?? null, json_encode($published));
    }

    #[Test]
    public function dynamicOptionsAlsoBlockMigrationButNotKeep(): void
    {
        [$content] = $this->publishInitialForm(function (array &$content): array {
            $content['pages'][0]['sections'][0]['elements'][0]['label'] = 'Nom';
            $content['pages'][0]['sections'][0]['elements'][0]['required'] = true;
            $content['pages'][0]['sections'][0]['elements'][1]['config']['label'] = 'Envoyer';

            return [];
        });

        $draft = $this->admin(RequestMethod::POST, $this->formId . '/draft/from-published');
        $content = $draft['draft']['content'];
        // Une option dynamique exige un scénario d'affichage à la publication ;
        // la migration reste néanmoins refusée par le rapport de contexte.
        $content['automations']['display_scenario'] = 'events_display';
        array_splice($content['pages'][0]['sections'][0]['elements'], 1, 0, [[
            'id' => $this->uuid(),
            'kind' => 'question',
            'type' => 'form.question.select',
            'label' => 'Événements',
            'help' => '',
            'required' => false,
            'default' => null,
            'technical_name' => 'evenements_dynamiques',
            'validation' => [],
            'config' => ['options_source' => ['mode' => 'automation', 'scenario_key' => 'events']],
            'ui' => [],
        ]]);
        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertTrue($preflight['valid'], json_encode($preflight));
        self::assertFalse($preflight['migration']['available']);
        self::assertContains('FORM_MIGRATION_CONTEXT_UNSUPPORTED', $preflight['migration']['reasons']);

        $refused = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'migrate',
        ]);
        self::assertSame('FORM_MIGRATION_CONTEXT_UNSUPPORTED', $refused['code'] ?? null, json_encode($refused));

        $kept = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
            'mode' => 'keep',
        ]);
        self::assertSame('FORM_PUBLISHED', $kept['code'] ?? null, json_encode($kept));
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>} */
    private function publishInitialForm(callable $configure): array
    {
        $created = $this->admin(RequestMethod::POST, '', ['spaceId' => 2, 'title' => 'Migration']);
        self::assertFalse($created['error'], json_encode($created));
        $this->formId = (int) $created['form']['id'];
        $content = $created['draft']['content'];
        $ids = $configure($content);

        $saved = $this->admin(RequestMethod::POST, $this->formId . '/draft', ['content' => json_encode($content)]);
        self::assertTrue($saved['saved'], json_encode($saved));

        $preflight = $this->admin(RequestMethod::POST, $this->formId . '/publish/preflight');
        self::assertTrue($preflight['valid'], json_encode($preflight));

        $published = $this->admin(RequestMethod::POST, $this->formId . '/publish', [
            'contentHash' => $preflight['content_hash'],
        ]);
        self::assertSame('FORM_PUBLISHED', $published['code'] ?? null, json_encode($published));
        $this->versionId = (int) $published['published']['id'];

        return [$content, $ids];
    }

    /** @return array<string, mixed> */
    private function question(
        string $type,
        string $label,
        string $technicalName,
        array $config,
        bool $required = false,
    ): array {
        return [
            'id' => $this->uuid(),
            'kind' => 'question',
            'type' => $type,
            'label' => $label,
            'help' => '',
            'required' => $required,
            'default' => null,
            'technical_name' => $technicalName,
            'validation' => [],
            'config' => $config,
            'ui' => [],
        ];
    }

    /** @param array<string, mixed> $content */
    private function textId(array $content): string
    {
        return (string) $content['pages'][0]['sections'][0]['elements'][0]['id'];
    }

    private function responseRow(): object
    {
        $row = $this->database->connection()->query(
            'SELECT * FROM form_responses WHERE form_id = ' . (int) $this->formId . ' ORDER BY id DESC LIMIT 1'
        )->fetch_object();
        self::assertIsObject($row);

        return $row;
    }

    /** @return list<object> */
    private function responseRows(): array
    {
        $result = $this->database->connection()->query(
            'SELECT * FROM form_responses WHERE form_id = ' . (int) $this->formId . ' ORDER BY id ASC'
        );
        $rows = [];

        while ($row = $result->fetch_object()) {
            $rows[] = $row;
        }

        return $rows;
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

        return ['code' => $response->code, 'body' => json_decode($response->body ?? '', true) ?? []];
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
