<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Plugins\Lms\Helpers\LmsProgressHelper;
use YTassy\Tycms\Plugins\Lms\Helpers\LmsPublicHelper;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Progression et acceptation d'une leçon sur une base réelle.
 *
 * Les tests unitaires mockent l'écriture : ce test vérifie les vraies requêtes
 * et leur idempotence, dans une transaction annulée après chaque scénario.
 */
final class LmsLessonProgressIntegrationTest extends TestCase
{
    private Application $app;
    private Database $db;
    private int $spaceId;
    private int $userId;

    protected function setUp(): void
    {
        $environment = TestEnvironment::load();
        TestFixtures::assertPrepared(new TestDatabase($environment));

        // L'espace est posé avant le stub de session qui le renvoie.
        $this->spaceId = TestFixtures::SITE_SPACE_ID;
        $this->userId = 1;

        $this->app = new Application($environment->configuration());
        $this->app->initialiseOrThrow(
            new Request(method: RequestMethod::GET, uri: '/'),
            initializeSession: false,
            session: $this->sessionStub(1),
            registerRoutes: false,
        );

        $this->db = $this->app->getDatabase();
        $this->db->execute('START TRANSACTION');
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->execute('ROLLBACK');
        }
    }

    public function testValidationIsIdempotentAndVisibleInTheSidebarStates(): void
    {
        $lessonId = $this->lesson();

        $progress = new LmsProgressHelper($this->app);
        $progress->validateLesson($this->userId, $lessonId);
        $first = $this->progressRow($lessonId);

        $progress->validateLesson($this->userId, $lessonId);
        $second = $this->progressRow($lessonId);

        self::assertSame($first, $second, 'Revalider une leçon ne crée pas de seconde ligne.');
        self::assertSame(1, (int) $second['status']);

        $statuses = (new LmsPublicHelper($this->app))->progressStatuses([$lessonId]);
        self::assertSame(1, $statuses[$lessonId]['status']);
        self::assertNotNull($statuses[$lessonId]['completedAt']);
    }

    public function testAcceptanceStoresOnlyTheContentFingerprint(): void
    {
        $lessonId = $this->lesson();

        $hash = hash('sha256', '{"fr":"<p>Prérequis</p>"}');
        $progress = new LmsProgressHelper($this->app);
        $accepted = $progress->acceptLessons($this->userId, [$lessonId => $hash]);
        $progress->acceptLessons($this->userId, [$lessonId => $hash]);

        self::assertSame([$lessonId], $accepted);

        $rows = $this->db->select(
            'SELECT user_id, lesson_id, content_hash, accepted_at FROM lms_lesson_acceptances
              WHERE user_id = % AND lesson_id = %',
            [$this->userId, $lessonId],
        );

        self::assertCount(1, $rows, 'Une acceptation ne se duplique pas.');
        self::assertSame($hash, $rows[0]->content_hash);
        self::assertNull($this->progressRow($lessonId)['completed_at'] ?? null, 'Accepter ne valide pas la leçon.');
    }

    // ---------------------------------------------------------------------
    // Constructeurs de test
    // ---------------------------------------------------------------------

    private function lesson(): int
    {
        $this->db->execute(
            'INSERT INTO lms_categories (space_id, title, slug, published, ordering) VALUES (%, %, %, %, %)',
            [$this->spaceId, json_encode(['fr' => 'Catégorie']), 'categorie', 1, 0],
        );
        $categoryId = (int) $this->db->getLastInsertId();

        $this->db->execute(
            'INSERT INTO lms_courses (space_id, title, slug, price, currency, published, ordering)
             VALUES (%, %, %, %, %, %, %)',
            [$this->spaceId, json_encode(['fr' => 'Cours']), 'cours', 0, 'EUR', 1, 0],
        );
        $courseId = (int) $this->db->getLastInsertId();

        $this->db->execute(
            'INSERT INTO lms_course_publications (course_id, space_id, category_id, ordering) VALUES (%, %, %, %)',
            [$courseId, $this->spaceId, $categoryId, 0],
        );

        $this->db->execute(
            'INSERT INTO lms_topics (course_id, title, published, ordering) VALUES (%, %, %, %)',
            [$courseId, json_encode(['fr' => 'Module']), 1, 0],
        );
        $topicId = (int) $this->db->getLastInsertId();

        $this->db->execute(
            'INSERT INTO lms_lessons (course_id, topic_id, title, slug, content_type, content, lesson_type, published, ordering)
             VALUES (%, %, %, %, %, %, %, %, %)',
            [$courseId, $topicId, json_encode(['fr' => 'Leçon']), 'lecon', 'rich_text',
                json_encode(['fr' => '<p>Contenu</p>']), 'free', 1, 0],
        );

        return (int) $this->db->getLastInsertId();
    }

    /** @return array<string,mixed> */
    private function progressRow(int $lessonId): array
    {
        $row = $this->db->selectOneOrNull(
            'SELECT status, completed_at FROM lms_lesson_progress WHERE user_id = % AND lesson_id = %',
            [$this->userId, $lessonId],
        );

        return $row === null ? [] : (array) $row;
    }

    private function sessionStub(int $userId): Session
    {
        $session = $this->createStub(Session::class);
        $session->method('getUserId')->willReturn($userId);
        $session->method('getSpaceId')->willReturn($this->spaceId);

        return $session;
    }
}
