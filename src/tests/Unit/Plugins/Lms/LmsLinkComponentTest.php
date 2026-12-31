<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Lms;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderMode;
use YTassy\Tycms\CoreExts\Core\Models\Page;
use YTassy\Tycms\Plugins\Lms\Helpers\LmsPublicHelper;
use YTassy\Tycms\Plugins\Lms\PageComponents\LmsLink;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

/** Composant de page « Lien vers un cours ou une leçon » (lot 3). */
final class LmsLinkComponentTest extends FrameworkTestCase
{
    public function testACourseLinkFollowsTheCanonicalUrl(): void
    {
        $component = $this->component(course: $this->courseRow());
        $html = $component->render($this->node(['courseId' => 5]), $this->context());

        self::assertStringContainsString('href="/fr/lms/course/5/mon-cours"', $html);
        self::assertStringContainsString('Mon cours', $html, 'Sans libellé, le titre du cours sert de texte.');
    }

    public function testALessonLinkUsesTheLessonSlug(): void
    {
        $component = $this->component(course: $this->courseRow(), lesson: $this->lessonRow());
        $html = $component->render(
            $this->node(['courseId' => 5, 'lessonId' => 9, 'label' => ['fr' => 'Commencer ici']]),
            $this->context(),
        );

        self::assertStringContainsString('href="/fr/lms/lesson/9/ma-lecon"', $html);
        self::assertStringContainsString('Commencer ici', $html);
    }

    public function testALessonFromAnotherCourseRendersNothing(): void
    {
        $component = $this->component(course: $this->courseRow(), lesson: $this->lessonRow(courseId: 6));

        self::assertSame('', $component->render($this->node(['courseId' => 5, 'lessonId' => 9]), $this->context()));
    }

    public function testAnUnpublishedCourseRendersNothing(): void
    {
        $component = $this->component(course: null);

        self::assertSame('', $component->render($this->node(['courseId' => 5]), $this->context()));
    }

    public function testTheLabelIsEscaped(): void
    {
        $component = $this->component(course: $this->courseRow());
        $html = $component->render(
            $this->node(['courseId' => 5, 'label' => ['fr' => '<script>alert(1)</script>']]),
            $this->context(),
        );

        self::assertStringNotContainsString('<script>', $html);
    }

    // ---------------------------------------------------------------------
    // Constructeurs de test
    // ---------------------------------------------------------------------

    private function component(?object $course, ?object $lesson = null): LmsLinkStub
    {
        $app = $this->createApplication();

        $helper = $this->createPartialMock(LmsPublicHelper::class, ['publishedCourse', 'publishedLesson']);
        $helper->method('publishedCourse')->willReturn($course);
        $helper->method('publishedLesson')->willReturn($lesson);

        $component = new LmsLinkStub($app);
        $component->services = [LmsPublicHelper::class => $helper];
        $this->installExtensionServices($app, $component->services);

        return $component;
    }

    private function courseRow(): object
    {
        return (object) [
            'id' => 5,
            'slug' => 'mon-cours',
            'title' => '{"fr":"Mon cours"}',
        ];
    }

    private function lessonRow(int $courseId = 5): object
    {
        return (object) [
            'id' => 9,
            'course_id' => $courseId,
            'slug' => 'ma-lecon',
            'title' => '{"fr":"Ma leçon"}',
        ];
    }

    /** @param array<string,mixed> $props */
    private function node(array $props): object
    {
        return (object) ['id' => 'node-1', 'type' => 'lms.link', 'props' => (object) $props];
    }

    private function context(): PageRenderContext
    {
        $page = new Page($this->createApplication());
        $page->id = 12;
        $page->space_id = 1;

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
}

/** Stub de composant : seules les dépendances partagées changent. */
final class LmsLinkStub extends LmsLink
{
    /** @var array<class-string,BaseApplicationItem> */
    public array $services = [];

    public function getSharedExtensionsClass(string $className): BaseApplicationItem
    {
        return $this->services[$className];
    }
}
