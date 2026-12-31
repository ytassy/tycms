<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Integration;

use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderMode;
use YTassy\Tycms\CoreExts\Core\Models\Page;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Plugins\Lms\Helpers\LmsPublicHelper;
use YTassy\Tycms\Plugins\Lms\PageComponents\CourseList;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\Integration\TestDatabase;
use YTassy\Tycms\Tests\Support\Integration\TestEnvironment;
use YTassy\Tycms\Tests\Support\Integration\TestFixtures;

/**
 * Liste des cours publique sur une base réelle.
 *
 * Les tests unitaires mockent les lectures SQL : ils ne voient donc pas une
 * colonne oubliée dans un SELECT. Ce test exécute les vraies requêtes du LMS
 * dans une transaction annulée à la fin de chaque scénario.
 */
final class LmsPublicListIntegrationTest extends TestCase
{
    private Application $app;
    private Database $db;
    private int $spaceId;

    protected function setUp(): void
    {
        $environment = TestEnvironment::load();
        TestFixtures::assertPrepared(new TestDatabase($environment));

        $this->spaceId = TestFixtures::SITE_SPACE_ID;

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

    public function testTheListReturnsTheFieldsTheCardNeeds(): void
    {
        $courseId = $this->course('Mon cours', 'mon-cours');

        $result = (new LmsPublicHelper($this->app))->coursesForSpace($this->spaceId, [
            'locale' => 'fr',
        ]);

        $course = $this->find($result['items'], $courseId);
        self::assertNotNull($course, 'Le cours publié doit être listé.');

        // Le rendu de la carte construit son lien avec ce slug : une colonne
        // absente du SELECT produirait « Undefined property: stdClass::$slug ».
        self::assertSame('mon-cours', $course->slug);
    }

    public function testTheCardLinksToTheCanonicalCoursePage(): void
    {
        $this->course('Mon cours', 'mon-cours');

        $html = (new CourseList($this->app))->render(
            (object) ['id' => 'node-1', 'props' => (object) []],
            $this->context(),
        );

        self::assertStringContainsString('href="/fr/lms/course/' . $this->lastCourseId . '/mon-cours"', $html);
        self::assertStringContainsString('Mon cours', $html);
    }

    public function testACourseReservedToAnotherRoleIsHidden(): void
    {
        $this->course('Ouvert', 'ouvert');
        $reservedId = $this->course('Réservé', 'reserve', roleId: $this->foreignRoleId());

        $result = (new LmsPublicHelper($this->app))->coursesForSpace($this->spaceId, ['locale' => 'fr']);

        self::assertNull($this->find($result['items'], $reservedId));
    }

    public function testFeaturedAndAlphabeticalOptionsApply(): void
    {
        $this->course('Zèbre', 'zebre', featured: true);
        $this->course('Abeille', 'abeille');
        $this->course('Vedette B', 'vedette-b', featured: true);

        $helper = new LmsPublicHelper($this->app);

        $featured = $helper->coursesForSpace($this->spaceId, [
            'locale' => 'fr',
            'featured' => true,
            'orderings' => ['alphabetical'],
        ]);
        $titles = array_map(
            fn (array $item): string => $helper->localized($item['course']->title, 'fr'),
            $featured['items'],
        );
        self::assertSame(['Vedette B', 'Zèbre'], $titles, 'La vedette filtre, le tri alphabétique s’applique.');

        $alphabetical = $helper->coursesForSpace($this->spaceId, [
            'locale' => 'fr',
            'orderings' => ['alphabetical'],
        ]);
        $alphabeticalTitles = array_map(
            fn (array $item): string => $helper->localized($item['course']->title, 'fr'),
            $alphabetical['items'],
        );
        self::assertSame(['Abeille', 'Vedette B', 'Zèbre'], array_values($alphabeticalTitles));
    }

    // ---------------------------------------------------------------------
    // Constructeurs de test
    // ---------------------------------------------------------------------

    private int $lastCourseId = 0;

    private ?int $categoryId = null;

    /** Rôle qui n'appartient pas au seul rôle porté par l'utilisateur de test. */
    private function foreignRoleId(): int
    {
        $role = $this->db->selectOneOrNull(
            'SELECT id FROM acl_roles WHERE space_id = % AND id NOT IN (2, 3) ORDER BY id DESC LIMIT 1',
            [TestFixtures::ROOT_SPACE_ID],
        );

        self::assertNotNull($role, 'La base de test doit proposer un rôle ordinaire.');

        return (int) $role->id;
    }

    private function course(
        string $title,
        string $slug,
        bool $featured = false,
        ?int $roleId = null,
    ): int {
        $categoryId = $this->category();

        $this->db->execute(
            'INSERT INTO lms_courses (space_id, title, slug, price, currency, featured, published, ordering)
             VALUES (%, %, %, %, %, %, %, %)',
            [$this->spaceId, json_encode(['fr' => $title]), $slug, 0, 'EUR', $featured ? 1 : 0, 1, 0],
        );
        $courseId = (int) $this->db->getLastInsertId();
        $this->lastCourseId = $courseId;

        $this->db->execute(
            'INSERT INTO lms_course_publications (course_id, space_id, category_id, access_role_id, ordering)
             VALUES (%, %, %, %, %)',
            [$courseId, $this->spaceId, $categoryId, $roleId, 0],
        );

        return $courseId;
    }

    private function category(): int
    {
        if ($this->categoryId !== null) {
            return $this->categoryId;
        }

        $this->db->execute(
            'INSERT INTO lms_categories (space_id, title, slug, published, ordering)
             VALUES (%, %, %, %, %)',
            [$this->spaceId, json_encode(['fr' => 'Catégorie de test']), 'categorie-de-test', 1, 0],
        );

        return $this->categoryId = (int) $this->db->getLastInsertId();
    }

    private function context(): PageRenderContext
    {
        $page = new Page($this->app);
        $page->id = 12;
        $page->space_id = $this->spaceId;

        return new PageRenderContext(
            (int) $page->id,
            (int) $page->space_id,
            'fr',
            PageRenderMode::PUBLIC,
            static fn (array $items): string => '',
            static fn (object $props): bool => true,
            static fn (object $props): string => '',
            static fn (mixed $value): string => is_array($value) ? (string) ($value['fr'] ?? '') : (string) $value,
        );
    }

    /** @param list<array{course:object}> $items */
    private function find(array $items, int $courseId): ?object
    {
        foreach ($items as $item) {
            if ((int) $item['course']->id === $courseId) {
                return $item['course'];
            }
        }

        return null;
    }

    private function sessionStub(int $userId): Session
    {
        $session = $this->createStub(Session::class);
        $session->method('getUserId')->willReturn($userId);
        $session->method('getSpaceId')->willReturn($this->spaceId);

        return $session;
    }
}
