<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Lms;

use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\Plugins\Lms\Helpers\LmsLessonFormatter;
use YTassy\Tycms\Plugins\Lms\Helpers\LmsPublicHelper;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

/** Rendu dynamique des anciens marqueurs de leçon. */
final class LmsLessonFormatterTest extends FrameworkTestCase
{
    public function testLegacyAccessMarkersUseTyCmsRoles(): void
    {
        $lesson = $this->lesson([
            'content' => '{"fr":"<p>[TEXT_AL]Public[/TEXT_AL][TEXT_AL2]Membre[/TEXT_AL2][/**2]Réservé**/</p>"}',
        ]);

        $member = $this->formatter(roles: [3])->format($lesson, 1, 'fr');
        self::assertStringContainsString('Public', $member);
        self::assertStringContainsString('Membre', $member);
        self::assertStringContainsString('Réservé', $member);

        $guest = $this->formatter()->format($lesson, 1, 'fr');
        self::assertStringContainsString('Public', $guest);
        self::assertStringNotContainsString('Membre', $guest);
        self::assertStringNotContainsString('Réservé', $guest);
    }

    public function testLegacyNotesAreCollected(): void
    {
        $lesson = $this->lesson([
            'content' => '{"fr":"<p>Texte[NOTE,Note importante]</p>"}',
        ]);

        $html = $this->formatter()->format($lesson, 1, 'fr');

        self::assertStringContainsString('<sup class="tycms-note-ref">1</sup>', $html);
        self::assertStringContainsString('class="tycms-notes"', $html);
        self::assertStringContainsString('<li>Note importante</li>', $html);
        self::assertStringNotContainsString('[NOTE,', $html);
    }

    public function testLegacyLinkAndMediaMarkersAreDelegatedToCoreShortcodes(): void
    {
        $lesson = $this->lesson([
            'content' => '{"fr":"<p>[YT,https://example.test/page,Mon lien]</p><p>[VIDEO,bunny:123/abc-def]</p>"}',
        ]);

        $html = $this->formatter()->format($lesson, 1, 'fr');

        self::assertStringContainsString('[[LINK,https://example.test/page,Mon lien]]', $html);
        self::assertStringContainsString('[[VIDEO,bunny:123/abc-def]]', $html);
    }

    public function testLegacySectionBuilderBecomesBootstrapTabs(): void
    {
        $lesson = $this->lesson([
            'content' => '{"fr":"<p>[SECTION_BUILDER,h3, #ff0000 Premier|Un, #00ff00 Deux|Deux]</p><p>[SB_1]Contenu A[/SB_1][SB_2]Contenu B[/SB_2]</p><p>[/SECTION_BUILDER]</p>"}',
        ]);

        $html = $this->formatter()->format($lesson, 1, 'fr');

        self::assertStringContainsString('class="section-builder d-print-none"', $html);
        self::assertStringContainsString('nav-tabs', $html);
        self::assertStringContainsString('Premier', $html);
        self::assertStringContainsString('Deux', $html);
        self::assertStringContainsString('Contenu A', $html);
        self::assertStringContainsString('Contenu B', $html);
        self::assertStringContainsString('show active', $html);
        self::assertStringNotContainsString('[SB_1]', $html);
    }

    public function testLegacyLessonAndButtonMarkersResolveByLegacyId(): void
    {
        $included = $this->lesson([
            'id' => 101,
            'legacy_id' => 501,
            'content' => '{"fr":"<p>Contenu inclus</p>"}',
        ]);
        $lesson = $this->lesson([
            'content' => '{"fr":"<p>[LESSON,501]</p><p>[LESSON_BTN,501,ma-classe,Aller]</p>"}',
        ]);

        $html = $this->formatter(legacyLessons: [501 => $included])->format($lesson, 1, 'fr');

        self::assertStringContainsString('Contenu inclus', $html);
        self::assertStringContainsString('class="ma-classe"', $html);
        self::assertStringContainsString('Aller', $html);
        self::assertStringContainsString('/fr/lms/lesson/101/lecon-test', $html);
    }

    public function testLegacyAllLessonsIncludesOnlyPrintableLessons(): void
    {
        $main = $this->lesson(['content' => '{"fr":"<p>[ALL_LESSONS,1]</p>"}']);
        $included = $this->lesson([
            'id' => 101,
            'legacy_id' => 501,
            'content' => '{"fr":"<p>Contenu inclus</p>"}',
        ]);
        $programme = [[
            'topic' => (object) ['id' => 1, 'title' => '{"fr":"Module"}', 'access_role_id' => null],
            'lessons' => [
                (object) ['id' => 100, 'title' => '{"fr":"Courante"}', 'slug' => 'lecon-test', 'lesson_type' => 'free', 'access_role_id' => null, 'has_content' => true, 'in_all_lessons' => true, 'has_all_lessons' => false, 'locked' => false],
                (object) ['id' => 101, 'title' => '{"fr":"Incluse"}', 'slug' => 'lecon-test', 'lesson_type' => 'free', 'access_role_id' => null, 'has_content' => true, 'in_all_lessons' => true, 'has_all_lessons' => false, 'locked' => false],
                (object) ['id' => 102, 'title' => '{"fr":"Hors impression"}', 'slug' => 'hors', 'lesson_type' => 'free', 'access_role_id' => null, 'has_content' => true, 'in_all_lessons' => false, 'has_all_lessons' => false, 'locked' => false],
                (object) ['id' => 103, 'title' => '{"fr":"Récursive"}', 'slug' => 'recursive', 'lesson_type' => 'free', 'access_role_id' => null, 'has_content' => true, 'in_all_lessons' => true, 'has_all_lessons' => true, 'locked' => false],
            ],
        ]];

        $html = $this->formatter(
            programme: $programme,
            published: [101 => $included],
        )->format($main, 1, 'fr');

        self::assertStringContainsString('Module', $html);
        self::assertStringContainsString('Incluse', $html);
        self::assertStringContainsString('Contenu inclus', $html);
        self::assertStringContainsString('[[PRINT_BTN]]', $html);
        self::assertStringNotContainsString('Hors impression', $html);
        self::assertStringNotContainsString('Récursive', $html);
    }

    public function testAcceptanceMarkersUseTheCurrentLessonAcceptance(): void
    {
        $lesson = $this->lesson([
            'content' => '{"fr":"<p>[IF_ACCEPTED]Acceptée**/[IF_NOT_ACCEPTED]À accepter[ACCEPT_BTN,btn btn-success,Je valide,J\'accepte]**/</p>"}',
        ]);

        $pending = $this->formatter()->format($lesson, 1, 'fr');
        self::assertStringContainsString('À accepter', $pending);
        self::assertStringContainsString('lms/lesson-accept-self', $pending);
        self::assertStringContainsString('Je valide', $pending);
        self::assertStringNotContainsString('Acceptée', $pending);
        self::assertStringNotContainsString('[ACCEPT_BTN', $pending);

        $accepted = $this->formatter(acceptances: [
            100 => (object) ['accepted_at' => '2026-12-01 10:00:00'],
        ])->format($lesson, 1, 'fr');
        self::assertStringContainsString('Acceptée', $accepted);
        self::assertStringNotContainsString('À accepter', $accepted);
        self::assertStringNotContainsString('lms/lesson-accept-self', $accepted);
    }

    public function testAcceptanceButtonDecodesLegacyEntitiesInItsLabels(): void
    {
        $lesson = $this->lesson([
            'content' => '{"fr":"<p>[IF_NOT_ACCEPTED][ACCEPT_BTN,btn btn-success,Je valide,J&#039;accepte la charte]**/</p>"}',
        ]);

        $html = $this->formatter()->format($lesson, 1, 'fr');
        self::assertSame(1, preg_match('/data-page-props="([^"]+)"/', $html, $matches));
        $props = json_decode(html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true, 8, JSON_THROW_ON_ERROR);

        self::assertSame("J'accepte la charte", $props['checkboxLabel']);
    }

    /** @param array<string,mixed> $values */
    private function lesson(array $values = []): object
    {
        return (object) [
            'id' => $values['id'] ?? 100,
            'legacy_id' => $values['legacy_id'] ?? 500,
            'course_id' => $values['course_id'] ?? 10,
            'topic_id' => $values['topic_id'] ?? 20,
            'title' => $values['title'] ?? '{"fr":"Leçon test"}',
            'slug' => $values['slug'] ?? 'lecon-test',
            'content' => $values['content'] ?? '{"fr":"<p>Contenu</p>"}',
            'video_url' => $values['video_url'] ?? null,
            'lesson_type' => $values['lesson_type'] ?? 'free',
            'lesson_role_id' => $values['lesson_role_id'] ?? null,
            'required_lesson_ids' => $values['required_lesson_ids'] ?? null,
            'topic_title' => '{"fr":"Module"}',
            'topic_role_id' => $values['topic_role_id'] ?? null,
            'course_title' => '{"fr":"Cours"}',
            'course_slug' => 'cours',
            'price' => $values['price'] ?? 0.0,
            'owner_space_id' => $values['owner_space_id'] ?? 1,
            'publication_role_id' => $values['publication_role_id'] ?? null,
            'category_id' => 7,
            'in_all_lessons' => $values['in_all_lessons'] ?? true,
            'has_all_lessons' => $values['has_all_lessons'] ?? false,
        ];
    }

    /**
     * @param list<int> $roles
     * @param array<int,object> $acceptances
     * @param list<array> $programme
     * @param array<int,object> $published
     * @param array<int,object> $legacyLessons
     * @param array<int,object> $legacyCourses
     */
    private function formatter(
        array $roles = [],
        array $acceptances = [],
        array $programme = [],
        array $published = [],
        array $legacyLessons = [],
        array $legacyCourses = [],
    ): LmsLessonFormatterTestHelper {
        $app = $this->createApplication();

        $session = $this->createMock(Session::class);
        $session->method('getUserId')->willReturn(5);
        (new ReflectionProperty(Application::class, 'session'))->setValue($app, $session);

        $public = $this->createPartialMock(LmsPublicHelper::class, [
            'accessFor',
            'acceptancesForLessons',
            'programme',
            'publishedLesson',
            'publishedCourse',
            'lessonUrl',
            'courseUrl',
        ]);
        $public->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);
        $public->method('acceptancesForLessons')->willReturn($acceptances);
        $public->method('programme')->willReturn($programme);
        $public->method('publishedLesson')->willReturnCallback(
            static fn(int $id, int $space): ?object => $published[$id] ?? null,
        );
        $public->method('publishedCourse')->willReturnCallback(
            static fn(int $id, int $space): ?object => $legacyCourses[$id] ?? null,
        );
        $public->method('lessonUrl')->willReturnCallback(
            static fn(string $locale, int $id, string $slug): string => '/' . $locale . '/lms/lesson/' . $id . '/' . $slug,
        );
        $public->method('courseUrl')->willReturnCallback(
            static fn(string $locale, int $id, string $slug): string => '/' . $locale . '/lms/course/' . $id . '/' . $slug,
        );

        $acl = $this->createMock(AclHelper::class);
        $acl->method('hasGlobalRole')->willReturnCallback(
            static fn(int $roleId, ...$rest): bool => in_array($roleId, $roles, true),
        );

        $formatter = new LmsLessonFormatterTestHelper($app);
        $formatter->services = [
            LmsPublicHelper::class => $public,
            AclHelper::class => $acl,
        ];
        $this->installExtensionServices($app, $formatter->services);
        $formatter->legacyLessons = $legacyLessons;
        $formatter->legacyCourses = $legacyCourses;

        return $formatter;
    }
}

final class LmsLessonFormatterTestHelper extends LmsLessonFormatter
{
    /** @var array<class-string,BaseApplicationItem> */
    public array $services = [];
    /** @var array<int,object> */
    public array $legacyLessons = [];
    /** @var array<int,object> */
    public array $legacyCourses = [];

    public function getSharedExtensionsClass(string $className): BaseApplicationItem
    {
        return $this->services[$className];
    }

    protected function findPublishedLessonByLegacy(int $legacyId, int $spaceId): ?object
    {
        return $this->legacyLessons[$legacyId] ?? null;
    }

    protected function findPublishedCourseByLegacy(int $legacyId, int $spaceId): ?object
    {
        return $this->legacyCourses[$legacyId] ?? null;
    }

    protected function roleForViewlevel(int $viewlevelId, int $spaceId): ?int
    {
        return null;
    }
}
