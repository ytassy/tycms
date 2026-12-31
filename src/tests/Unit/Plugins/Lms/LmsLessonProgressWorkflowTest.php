<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Lms;

use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Helper\Language\PublicLocaleHelper;
use YTassy\Tycms\Plugins\Lms\Helpers\LmsProgressHelper;
use YTassy\Tycms\Plugins\Lms\Helpers\LmsPublicHelper;
use YTassy\Tycms\Plugins\Lms\WF\WFLmsLessonProgress;
use YTassy\Tycms\Plugins\Lms\WF\WFLmsPublic;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

/** Validation et acceptation d'une leçon (lot 3). */
final class LmsLessonProgressWorkflowTest extends FrameworkTestCase
{
    public function testValidatingALessonWritesTheProgressAndReturnsItsState(): void
    {
        $progress = $this->createMock(LmsProgressHelper::class);
        $progress->expects(self::once())->method('validateLesson')->with(5, 9)
            ->willReturn(['status' => 1, 'completedAt' => '2026-12-08 10:00:00']);

        $state = $this->workflow($progress)->setValidated(9, true);

        self::assertSame(['lessonId' => 9, 'status' => 1, 'completedAt' => '2026-12-08 10:00:00'], $state);
    }

    public function testUnvalidatingALessonRemovesTheProgress(): void
    {
        $progress = $this->createMock(LmsProgressHelper::class);
        $progress->expects(self::once())->method('invalidateLesson')->with(5, 9);
        $progress->expects(self::never())->method('validateLesson');

        $state = $this->workflow($progress)->setValidated(9, false);

        self::assertSame(['lessonId' => 9, 'status' => 0, 'completedAt' => null], $state);
    }

    public function testAVisitorCannotValidateALesson(): void
    {
        $progress = $this->createMock(LmsProgressHelper::class);
        $progress->expects(self::never())->method('validateLesson');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($progress, userId: 0)->setValidated(9, true);
    }

    public function testAcceptingHashesThePrerequisiteContents(): void
    {
        $progress = $this->createMock(LmsProgressHelper::class);
        $progress->expects(self::once())->method('acceptLessons')->with(5, self::callback(
            static fn (array $hashes): bool => array_keys($hashes) === [11]
                && $hashes[11] === hash('sha256', '{"fr":"<p>Prérequis</p>"}'),
        ))->willReturn([11]);

        $result = $this->workflow($progress, required: [11])->accept(9);

        self::assertSame(9, $result['lessonId']);
        self::assertSame([11], $result['accepted']);
    }

    public function testAcceptingWithoutPrerequisiteWritesNothing(): void
    {
        $progress = $this->createMock(LmsProgressHelper::class);
        $progress->expects(self::never())->method('acceptLessons');

        $result = $this->workflow($progress)->accept(9);

        self::assertSame(['lessonId' => 9, 'accepted' => [], 'pending' => []], $result);
    }

    public function testAVisitorCannotAccept(): void
    {
        $progress = $this->createMock(LmsProgressHelper::class);
        $progress->expects(self::never())->method('acceptLessons');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($progress, userId: 0, required: [11])->accept(9);
    }

    public function testAcceptingTheCurrentLessonHashesItsOwnContent(): void
    {
        $progress = $this->createMock(LmsProgressHelper::class);
        $progress->expects(self::once())->method('acceptLessons')->with(5, self::callback(
            static fn (array $hashes): bool => array_keys($hashes) === [9]
                && $hashes[9] === hash('sha256', '{"fr":"<p>Prérequis</p>"}'),
        ))->willReturn([9]);

        $result = $this->workflow($progress)->acceptSelf(9);

        self::assertSame(9, $result['lessonId']);
        self::assertSame([9], $result['accepted']);
        self::assertSame([], $result['pending']);
    }

    public function testAVisitorCannotAcceptTheCurrentLesson(): void
    {
        $progress = $this->createMock(LmsProgressHelper::class);
        $progress->expects(self::never())->method('acceptLessons');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($progress, userId: 0)->acceptSelf(9);
    }

    /** @param list<int> $required */
    private function workflow(LmsProgressHelper $progress, int $userId = 5, array $required = []): WFLmsLessonProgressStub
    {
        $app = $this->createApplication();

        $session = $this->createMock(Session::class);
        $session->method('getUserId')->willReturn($userId);
        (new ReflectionProperty(Application::class, 'session'))->setValue($app, $session);

        $locales = new PublicLocaleHelper($app);
        (new ReflectionProperty(PublicLocaleHelper::class, 'locale'))->setValue($locales, 'fr');

        // La leçon est fournie par le WF public : elle est considérée accessible ici.
        $lesson = (object) [
            'id' => 9,
            'slug' => 'ma-lecon',
            'required_lesson_ids' => $required === [] ? null : json_encode($required),
        ];
        $publicWf = $this->createPartialMock(WFLmsPublic::class, ['accessibleLesson']);
        $publicWf->method('accessibleLesson')->willReturn($lesson);

        $public = $this->createPartialMock(LmsPublicHelper::class, ['lessonContents', 'acceptancesForLessons']);
        $public->method('lessonContents')->willReturnCallback(
            static fn (array $ids): array => array_fill_keys($ids, '{"fr":"<p>Prérequis</p>"}'),
        );
        // Les prérequis viennent d'être acceptés : plus rien ne reste en attente.
        $public->method('acceptancesForLessons')->willReturnCallback(
            static fn (int $userId, array $ids): array => array_fill_keys($ids, (object) []),
        );

        $workflow = new WFLmsLessonProgressStub($app);
        $workflow->services = [
            WFLmsPublic::class => $publicWf,
            LmsPublicHelper::class => $public,
            LmsProgressHelper::class => $progress,
            PublicLocaleHelper::class => $locales,
        ];
        $this->installExtensionServices($app, $workflow->services);

        return $workflow;
    }
}

/** Stub de WF : seules les dépendances partagées changent. */
final class WFLmsLessonProgressStub extends WFLmsLessonProgress
{
    /** @var array<class-string,BaseApplicationItem> */
    public array $services = [];

    public function getSharedExtensionsClass(string $className): BaseApplicationItem
    {
        return $this->services[$className];
    }
}
