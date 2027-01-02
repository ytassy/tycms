<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Lms;

use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Menu\MenuHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceHelper;
use YTassy\Tycms\CoreExts\Core\Models\Menu;
use YTassy\Tycms\CoreExts\Core\Models\MenuItem;
use YTassy\Tycms\CoreExts\Core\Models\Space;
use YTassy\Tycms\Plugins\Lms\Helpers\LmsCatalogueHelper;
use YTassy\Tycms\Plugins\Lms\Models\LmsCategory;
use YTassy\Tycms\Plugins\Lms\Models\LmsCourse;
use YTassy\Tycms\Plugins\Lms\Models\LmsLesson;
use YTassy\Tycms\Plugins\Lms\Models\LmsTopic;
use YTassy\Tycms\Plugins\Lms\Permissions;
use YTassy\Tycms\Plugins\Lms\WF\WFLmsCatalogue;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

/**
 * Règles du WF d'administration du LMS (lot 1D).
 *
 * Les helpers sont mockés : ces tests portent sur les contrôles métier du WF
 * (profondeur des catégories, publication multi-Spaces, contenu des leçons et
 * permissions), pas sur le SQL des helpers.
 */
final class LmsCatalogueWorkflowTest extends FrameworkTestCase
{
    // ---------------------------------------------------------------------
    // Profondeur des catégories
    // ---------------------------------------------------------------------

    public function testThirdCategoryLevelIsRefused(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCategory')->willReturnMap([
            [20, 1, $this->category(['id' => 20, 'parentId' => 30])],
        ]);
        $helper->expects(self::never())->method('createCategory');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->saveCategory((object) [
            'parentId' => 20,
            'title' => 'Sous-catégorie',
        ]);
    }

    public function testParentCategoryFromAnotherSpaceIsRefused(): void
    {
        // Un parent absent du Space courant renvoie null : l'écriture est refusée.
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCategory')->willReturn(null);
        $helper->expects(self::never())->method('createCategory');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->saveCategory((object) [
            'parentId' => 99,
            'title' => 'Sous-catégorie',
        ]);
    }

    public function testCategoryCannotBeItsOwnParent(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCategory')->willReturnMap([
            [10, 1, $this->category(['id' => 10])],
        ]);
        $helper->expects(self::never())->method('updateCategory');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->saveCategory((object) [
            'id' => 10,
            'parentId' => 10,
            'title' => 'Culture',
        ]);
    }

    public function testCategoryContainingSubcategoriesCannotBecomeASubcategory(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCategory')->willReturnMap([
            [10, 1, $this->category(['id' => 10])],
            [20, 1, $this->category(['id' => 20])],
        ]);
        $helper->method('countCategoryChildren')->with(10)->willReturn(2);
        $helper->expects(self::never())->method('updateCategory');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->saveCategory((object) [
            'id' => 10,
            'parentId' => 20,
            'title' => 'Culture',
        ]);
    }

    public function testRootCategoryIsSavedWithItsBreadcrumbOptions(): void
    {
        $saved = $this->category(['id' => 10, 'breadcrumbMenuId' => 3]);

        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->expects(self::once())->method('createCategory')->with(self::callback(
            static fn (array $data): bool => $data['parent_id'] === null
                && $data['slug'] === 'culture'
                && $data['breadcrumb_menu_item_id'] === 3
                && $data['breadcrumb_show_course'] === true
                && $data['breadcrumb_show_topic'] === false
                && $data['breadcrumb_show_lesson'] === true,
        ), self::anything(), self::anything())->willReturn($saved);

        $menu = new Menu($this->createApplication());
        $menu->space_id = 1;
        $item = new MenuItem($this->createApplication());
        $item->status = 1;
        $item->extension = 'plg_core';
        $item->type = 'page';

        $menus = $this->createMock(MenuHelper::class);
        $menus->method('getMenuItemAndMenu')->with(3)->willReturn([$menu, $item]);

        $result = $this->workflow($helper, services: [MenuHelper::class => $menus])
            ->saveCategory((object) [
                'title' => 'Culture',
                'breadcrumbMenuId' => 3,
                'showCourse' => true,
                'showTopic' => false,
                'showLesson' => true,
            ]);

        self::assertSame(10, $result['id']);
    }

    public function testDeleteRefusesACategoryThatContainsSubcategories(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCategory')->with(10, 1)->willReturn($this->category(['id' => 10]));
        $helper->method('countCategoryChildren')->with(10)->willReturn(1);
        $helper->expects(self::never())->method('deleteCategory');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->deleteCategory(10);
    }

    public function testDeleteRefusesACategoryThatContainsPublishedCourses(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCategory')->with(10, 1)->willReturn($this->category(['id' => 10]));
        $helper->method('countCategoryChildren')->with(10)->willReturn(0);
        $helper->method('countCategoryPublications')->with(10)->willReturn(2);
        $helper->expects(self::never())->method('deleteCategory');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->deleteCategory(10);
    }

    public function testAnEmptyLocalizedDescriptionIsAccepted(): void
    {
        // Le formulaire envoie `{}` quand la description reste vide : champ vide, pas refus.
        $saved = $this->category(['id' => 10]);

        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->expects(self::once())->method('createCategory')->with(self::callback(
            static fn (array $data): bool => $data['description'] === null,
        ), self::anything(), self::anything())->willReturn($saved);

        $result = $this->workflow($helper)->saveCategory((object) [
            'title' => 'Culture',
            'description' => (object) [],
        ]);

        self::assertSame(10, $result['id']);
    }

    public function testAnEmptyRequiredTitleIsReportedAsRequired(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->expects(self::never())->method('createCategory');

        try {
            $this->workflow($helper)->saveCategory((object) ['title' => (object) []]);
            self::fail('Un titre vide doit être refusé.');
        } catch (ExceptionResponse $exception) {
            // Un objet localisé vide reste un champ vide : le message doit guider l'utilisateur.
            self::assertSame('Le titre est obligatoire.', $exception->getResponse()->getMessage());
        }
    }

    public function testAnEmptyCourseDescriptionIsAccepted(): void
    {
        $saved = $this->course(['id' => 12]);

        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCategory')->willReturn($this->category(['id' => 7]));
        $helper->method('slugExists')->willReturn(false);
        $helper->method('createCourse')->with(self::callback(
            static fn (array $data): bool => $data['description'] === null
                && $data['short_description'] === null,
        ), self::anything(), self::anything())->willReturn($saved);
        $helper->method('publicationsForCourse')->willReturn([]);

        $payload = $this->coursePayload([['spaceId' => 1, 'categoryId' => 7]]);
        $payload->description = (object) [];
        $payload->shortDescription = (object) [];

        $this->workflow($helper)->saveCourse($payload);
    }

    public function testCourseAcceptancePrerequisitesAreSaved(): void
    {
        $saved = $this->course(['id' => 12]);

        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCategory')->willReturn($this->category(['id' => 7]));
        $helper->method('findLesson')->with(3, 1)->willReturn($this->lesson(['id' => 3, 'courseId' => 2]));
        $helper->method('slugExists')->willReturn(false);
        $helper->expects(self::once())->method('createCourse')->with(self::callback(
            static fn (array $data): bool => $data['required_lesson_ids'] === [3],
        ), self::anything(), self::anything())->willReturn($saved);
        $helper->method('publicationsForCourse')->willReturn([]);

        $payload = $this->coursePayload([['spaceId' => 1, 'categoryId' => 7]]);
        $payload->requiredLessonIds = [3];

        $this->workflow($helper)->saveCourse($payload);
    }

    public function testCategoryAcceptanceTemplatesAreSaved(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('slugExists')->willReturn(false);
        $helper->expects(self::once())->method('createCategory')->with(self::callback(
            static fn (array $data): bool => is_object($data['acceptance_message'])
                && ($data['acceptance_message']->fr ?? '') === 'Bonjour %user_name%,'
                && is_object($data['acceptance_lesson_template'])
                && ($data['acceptance_lesson_template']->fr ?? '') === '%title% : %url%',
        ), self::anything(), self::anything())->willReturn($this->category(['id' => 12]));

        $this->workflow($helper)->saveCategory((object) [
            'title' => 'Reiki',
            'acceptanceMessage' => (object) ['fr' => 'Bonjour %user_name%,'],
            'acceptanceLessonTemplate' => (object) ['fr' => '%title% : %url%'],
        ]);
    }

    // ---------------------------------------------------------------------
    // Publication multi-Spaces
    // ---------------------------------------------------------------------

    public function testOwnerSpacePublicationIsRequired(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCategory')->with(7, 2)->willReturn($this->category(['id' => 7, 'spaceId' => 2]));
        $helper->expects(self::never())->method('createCourse');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->saveCourse($this->coursePayload([
            ['spaceId' => 2, 'categoryId' => 7],
        ]));
    }

    public function testPublicationInAnUnwritableSpaceIsRefused(): void
    {
        // Le Space 3 n'accorde pas EDIT : le WF refuse avant toute écriture.
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->expects(self::never())->method('createCourse');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->saveCourse($this->coursePayload([
            ['spaceId' => 1, 'categoryId' => 7],
            ['spaceId' => 3, 'categoryId' => 8],
        ]));
    }

    public function testPublicationCategoryMustBelongToItsSpace(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCategory')->with(7, 1)->willReturn(null);
        $helper->expects(self::never())->method('createCourse');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->saveCourse($this->coursePayload([
            ['spaceId' => 1, 'categoryId' => 7],
        ]));
    }

    public function testAPublicationSpaceCannotBeDuplicated(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCategory')->willReturnCallback(
            fn (int $categoryId): LmsCategory => $this->category(['id' => $categoryId]),
        );
        $helper->expects(self::never())->method('createCourse');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->saveCourse($this->coursePayload([
            ['spaceId' => 1, 'categoryId' => 7],
            ['spaceId' => 1, 'categoryId' => 8],
        ]));
    }

    public function testPaidCourseIgnoresTheFreeRole(): void
    {
        $saved = $this->course(['id' => 12, 'price' => 50.0]);

        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCategory')->willReturn($this->category(['id' => 7]));
        $helper->method('slugExists')->willReturn(false);
        $helper->method('createCourse')->willReturn($saved);
        $helper->method('publicationsForCourse')->willReturn([]);
        // Un cours payant ne doit pas conserver le rôle gratuit envoyé par le client.
        $helper->expects(self::once())->method('replacePublications')->with(self::anything(), self::callback(
            static fn (array $rows): bool => count($rows) === 1
                && $rows[0]['space_id'] === 1
                && $rows[0]['access_role_id'] === null,
        ));

        $result = $this->workflow($helper)->saveCourse($this->coursePayload([
            ['spaceId' => 1, 'categoryId' => 7, 'accessRoleId' => 9],
        ], price: 50));

        self::assertSame(12, $result['id']);
    }

    public function testFreeCourseRefusesARoleFromAnotherSpace(): void
    {
        $spaces = $this->createMock(SpaceHelper::class);
        $spaces->method('getCurrentSpace')->willReturn($this->space());
        // Le Space 1 ne contient pas le rôle 9 : le rôle libre est refusé.
        $spaces->method('getRolesForSpace')->with(1)->willReturn([]);

        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCategory')->willReturn($this->category(['id' => 7]));
        $helper->expects(self::never())->method('createCourse');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper, $spaces)->saveCourse($this->coursePayload([
            ['spaceId' => 1, 'categoryId' => 7, 'accessRoleId' => 9],
        ]));
    }

    public function testCourseWithOrdersCannotBeDeleted(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCourse')->with(4, 1)->willReturn($this->course(['id' => 4]));
        $helper->method('countCourseOrders')->with(4)->willReturn(1);
        $helper->expects(self::never())->method('deleteCourse');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->deleteCourse(4);
    }

    public function testATopicRoleMustBelongToTheOwnerSpace(): void
    {
        $spaces = $this->createMock(SpaceHelper::class);
        $spaces->method('getCurrentSpace')->willReturn($this->space());
        // Le rôle 9 appartient à un autre espace : il n'est pas proposé ici.
        $spaces->method('getRolesForSpace')->with(1)->willReturn([]);

        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCourse')->with(1, 1)->willReturn($this->course(['id' => 1]));
        $helper->expects(self::never())->method('createTopic');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper, $spaces)->saveTopic((object) [
            'courseId' => 1,
            'title' => 'Module 1',
            'accessRoleId' => 9,
        ]);
    }

    public function testATopicRoleIsSavedAndExposed(): void
    {
        $role = (object) ['id' => 4, 'name' => 'Membre'];
        $saved = $this->topic(['id' => 2]);

        $spaces = $this->createMock(SpaceHelper::class);
        $spaces->method('getCurrentSpace')->willReturn($this->space());
        $spaces->method('getRolesForSpace')->with(1)->willReturn([4 => $role]);

        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCourse')->with(1, 1)->willReturn($this->course(['id' => 1]));
        $helper->expects(self::once())->method('createTopic')->with(self::callback(
            static fn (array $data): bool => $data['access_role_id'] === 4,
        ), self::anything())->willReturn($saved);

        $this->workflow($helper, $spaces)->saveTopic((object) [
            'courseId' => 1,
            'title' => 'Module 1',
            'accessRoleId' => 4,
        ]);
    }

    public function testALessonRoleMustBelongToTheOwnerSpace(): void
    {
        $spaces = $this->createMock(SpaceHelper::class);
        $spaces->method('getCurrentSpace')->willReturn($this->space());
        $spaces->method('getRolesForSpace')->with(1)->willReturn([]);

        $helper = $this->lessonScope();
        $helper->expects(self::never())->method('createLesson');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper, $spaces)->saveLesson($this->lessonPayload(['accessRoleId' => 9]));
    }

    public function testALessonRoleIsSaved(): void
    {
        $saved = $this->lesson(['id' => 31, 'title' => 'Deuxième leçon', 'slug' => 'deuxieme-lecon']);

        $spaces = $this->createMock(SpaceHelper::class);
        $spaces->method('getCurrentSpace')->willReturn($this->space());
        $spaces->method('getRolesForSpace')->with(1)->willReturn([4 => (object) ['id' => 4, 'name' => 'Membre']]);

        $helper = $this->lessonScope();
        $helper->method('lessonSlugExists')->willReturn(false);
        $helper->expects(self::once())->method('createLesson')->with(self::callback(
            static fn (array $data): bool => $data['access_role_id'] === 4,
        ), self::anything())->willReturn($saved);

        $this->workflow($helper, $spaces)->saveLesson($this->lessonPayload(['accessRoleId' => 4]));
    }

    // ---------------------------------------------------------------------
    // Contenu des leçons
    // ---------------------------------------------------------------------

    public function testPageContentTypeIsRefused(): void
    {
        $helper = $this->lessonScope();
        $helper->expects(self::never())->method('createLesson');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->saveLesson($this->lessonPayload(['contentType' => 'page']));
    }

    public function testLessonTopicMustBelongToTheChosenCourse(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCourse')->with(1, 1)->willReturn($this->course(['id' => 1]));
        $helper->method('findTopic')->with(2, 1)->willReturn($this->topic(['id' => 2, 'courseId' => 2]));
        $helper->expects(self::never())->method('createLesson');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->saveLesson($this->lessonPayload());
    }

    public function testLessonTitleIsRequired(): void
    {
        $helper = $this->lessonScope();
        $helper->expects(self::never())->method('createLesson');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->saveLesson($this->lessonPayload(['title' => '']));
    }

    public function testLessonTypeMustBeFreeOrPaid(): void
    {
        $helper = $this->lessonScope();
        $helper->expects(self::never())->method('createLesson');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper)->saveLesson($this->lessonPayload(['lessonType' => 'gift']));
    }

    public function testRequiredLessonCanBelongToAnotherCourse(): void
    {
        $saved = $this->lesson(['id' => 31, 'title' => 'Deuxième leçon', 'slug' => 'deuxieme-lecon']);
        $helper = $this->lessonScope();
        $helper->method('findLesson')->with(3, 1)->willReturn($this->lesson(['id' => 3, 'courseId' => 2]));
        $helper->method('lessonSlugExists')->willReturn(false);
        $helper->expects(self::once())->method('createLesson')->with(self::callback(
            static fn (array $data): bool => $data['required_lesson_ids'] === [3],
        ), self::anything())->willReturn($saved);

        $this->workflow($helper)->saveLesson($this->lessonPayload(['requiredLessonIds' => [3]]));
    }

    public function testALessonCannotRequireItself(): void
    {
        $existing = $this->lesson(['id' => 5, 'title' => 'Déjà là', 'slug' => 'deja-la']);

        $helper = $this->lessonScope();
        $helper->expects(self::once())->method('findLesson')->with(5, 1)->willReturn($existing);
        $helper->method('lessonSlugExists')->willReturn(false);
        // L'auto-prérequis est ignoré, pas enregistré.
        $helper->expects(self::once())->method('updateLesson')->with(
            self::anything(),
            self::callback(static fn (array $data): bool => $data['required_lesson_ids'] === null),
            self::anything(),
        )->willReturn($existing);

        $this->workflow($helper)->saveLesson($this->lessonPayload([
            'id' => 5,
            'title' => 'Déjà là',
            'requiredLessonIds' => [5],
        ]));
    }

    public function testALessonWithoutContentIsAccepted(): void
    {
        $saved = $this->lesson(['id' => 31, 'title' => 'Sans contenu', 'slug' => 'sans-contenu']);

        $helper = $this->lessonScope();
        $helper->method('lessonSlugExists')->willReturn(false);
        $helper->expects(self::once())->method('createLesson')->with(self::callback(
            static fn (array $data): bool => $data['content'] === null,
        ), self::anything())->willReturn($saved);

        $payload = $this->lessonPayload(['title' => 'Sans contenu']);
        $payload->content = (object) [];

        $this->workflow($helper)->saveLesson($payload);
    }

    public function testLessonInternalNoteIsSanitizedAndSaved(): void
    {
        $saved = $this->lesson(['id' => 31, 'title' => 'Note interne']);

        $helper = $this->lessonScope();
        $helper->method('lessonSlugExists')->willReturn(false);
        $helper->expects(self::once())->method('createLesson')->with(self::callback(
            static fn (array $data): bool => $data['keep_note'] === '<p>Note interne</p>',
        ), self::anything())->willReturn($saved);

        $this->workflow($helper)->saveLesson($this->lessonPayload([
            'keepNote' => '<p>Note interne</p><script>alert(1)</script>',
        ]));
    }

    public function testMarkdownLessonRendersHtmlAndStoresItsSource(): void
    {
        $saved = $this->lesson(['id' => 31, 'title' => 'Leçon Markdown']);

        $helper = $this->lessonScope();
        $helper->method('lessonSlugExists')->willReturn(false);
        $helper->expects(self::once())->method('createLesson')->with(self::callback(
            static function (array $data): bool {
                $source = $data['content_markdown'];
                $html = $data['content'];
                $sourceText = $source instanceof \stdClass ? ($source->fr ?? '') : '';
                $htmlText = $html instanceof \stdClass ? ($html->fr ?? '') : '';

                return $data['content_type'] === 'markdown'
                    && $sourceText === '# Titre'
                    && str_contains($htmlText, '<h1>Titre</h1>');
            },
        ), self::anything())->willReturn($saved);

        $this->workflow($helper)->saveLesson($this->lessonPayload([
            'contentType' => 'markdown',
            'contentMarkdown' => (object) ['fr' => '# Titre'],
        ]));
    }

    public function testRichTextLessonIsSavedWithNormalizedValues(): void
    {
        $saved = $this->lesson([
            'id' => 31,
            'title' => 'Deuxième leçon',
            'slug' => 'deuxieme-lecon',
            'requiredLessonIds' => [3],
        ]);

        $helper = $this->lessonScope();
        $helper->method('findLesson')->with(3, 1)->willReturn($this->lesson(['id' => 3]));
        $helper->method('lessonSlugExists')->willReturn(false);
        $helper->expects(self::once())->method('createLesson')->with(self::callback(
            static fn (array $data): bool => $data['content_type'] === 'rich_text'
                && $data['page_id'] === null
                && $data['lesson_type'] === 'free'
                && $data['required_lesson_ids'] === [3]
                && $data['in_all_lessons'] === true
                && $data['slug'] === 'deuxieme-lecon',
        ), self::anything())->willReturn($saved);

        $result = $this->workflow($helper)->saveLesson($this->lessonPayload([
            'title' => 'Deuxième leçon',
            'requiredLessonIds' => [3],
        ]));

        self::assertSame(31, $result['id']);
        self::assertSame('rich_text', $result['item']['contentType']);
        self::assertSame([3], $result['item']['requiredLessonIds']);
    }

    // ---------------------------------------------------------------------
    // Permissions
    // ---------------------------------------------------------------------

    public function testDirectoryRequiresTheViewPermission(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->expects(self::never())->method('categoriesForSpace');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper, acl: $this->acl())->directory();
    }

    public function testViewOnlyCannotSaveACategory(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->expects(self::never())->method('createCategory');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper, acl: $this->acl(Permissions::VIEW))
            ->saveCategory((object) ['title' => 'Culture']);
    }

    public function testAcceptancesRequireTheirOwnPermission(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        // VIEW seul ne suffit plus : les acceptations portent des données personnelles.
        $helper->expects(self::never())->method('acceptancesForSpace');

        $this->expectException(ExceptionResponse::class);

        $this->workflow($helper, acl: $this->acl(Permissions::VIEW))->acceptances();
    }

    public function testAcceptancesAreListedWithTheirPermission(): void
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->expects(self::once())->method('acceptancesForSpace')->with(1)->willReturn([
            (object) [
                'id' => 8,
                'accepted_at' => '2026-12-01 09:30:00',
                'content_hash' => 'abc123',
                'lesson_title' => '{"fr":"Première leçon"}',
                'course_title' => '{"fr":"Mon cours"}',
                'first_name' => 'Camille',
                'last_name' => 'Martin',
                'email' => 'camille@example.test',
            ],
        ]);

        $result = $this->workflow($helper, acl: $this->acl(Permissions::VIEW, Permissions::ACCEPTANCES))
            ->acceptances();

        self::assertCount(1, $result);
        self::assertSame('Camille Martin', $result[0]['user']);
        self::assertSame('camille@example.test', $result[0]['email']);
        self::assertSame(['fr' => 'Première leçon'], $result[0]['lessonTitle']);
        self::assertSame('abc123', $result[0]['contentHash']);
    }

    // ---------------------------------------------------------------------
    // Constructeurs de test
    // ---------------------------------------------------------------------

    /** @param array<string,BaseApplicationItem> $services */
    private function workflow(
        LmsCatalogueHelper $helper,
        ?SpaceHelper $spaces = null,
        array $services = [],
        ?AclHelper $acl = null,
    ): LmsCatalogueWorkflowStub {
        $app = $this->createApplication();

        $session = $this->createMock(Session::class);
        $session->method('getUserId')->willReturn(5);
        (new ReflectionProperty(Application::class, 'session'))->setValue($app, $session);

        $workflow = new LmsCatalogueWorkflowStub($app);

        $workflow->services = [
            LmsCatalogueHelper::class => $helper,
            AclHelper::class => $acl ?? $this->acl(Permissions::VIEW, Permissions::EDIT),
            SpaceHelper::class => $spaces ?? $this->spaceHelper(),
            ...$services,
        ];
        $this->installExtensionServices($app, $workflow->services);

        return $workflow;
    }

    private function spaceHelper(): SpaceHelper
    {
        $spaces = $this->createMock(SpaceHelper::class);
        $spaces->method('getCurrentSpace')->willReturn($this->space());

        return $spaces;
    }

    private function acl(string ...$allowed): AclHelper
    {
        $acl = $this->createMock(AclHelper::class);

        $acl->method('hasGlobalPermission')->willReturnCallback(
            static fn (string $permission): bool => in_array($permission, $allowed, true),
        );
        $acl->method('getSpacesHavingGlobalPermission')->willReturnCallback(
            static fn (string $permission): array => in_array($permission, $allowed, true) ? [1, 2] : [],
        );

        return $acl;
    }

    private function space(): Space
    {
        $space = new Space($this->createApplication());
        $space->id = 1;
        $space->title = 'Espace principal';

        return $space;
    }

    /** @param array<string,mixed> $values */
    private function category(array $values = []): LmsCategory
    {
        $category = new LmsCategory($this->createApplication());
        $category->id = $values['id'] ?? 10;
        $category->space_id = $values['spaceId'] ?? 1;
        $category->parent_id = $values['parentId'] ?? null;
        $category->title = $values['title'] ?? 'Culture';
        $category->description = null;
        $category->acceptance_message = null;
        $category->acceptance_lesson_template = null;
        $category->slug = 'culture';
        $category->published = true;
        $category->ordering = 0;
        $category->breadcrumb_menu_item_id = $values['breadcrumbMenuId'] ?? null;
        $category->breadcrumb_show_course = true;
        $category->breadcrumb_show_topic = false;
        $category->breadcrumb_show_lesson = true;

        return $category;
    }

    /** @param array<string,mixed> $values */
    private function course(array $values = []): LmsCourse
    {
        $course = new LmsCourse($this->createApplication());
        $course->id = $values['id'] ?? 12;
        $course->space_id = 1;
        $course->title = ['fr' => 'Mon cours'];
        $course->slug = 'mon-cours';
        $course->short_description = null;
        $course->description = null;
        $course->image = null;
        $course->video_url = null;
        $course->price = $values['price'] ?? 0.0;
        $course->sale_price = null;
        $course->currency = 'EUR';
        $course->featured = false;
        $course->published = true;
        $course->ordering = 0;
        $course->required_lesson_ids = null;

        return $course;
    }

    /** @param array<string,mixed> $values */
    private function topic(array $values = []): LmsTopic
    {
        $topic = new LmsTopic($this->createApplication());
        $topic->id = $values['id'] ?? 2;
        $topic->course_id = $values['courseId'] ?? 1;
        $topic->title = ['fr' => 'Module 1'];
        $topic->description = null;
        $topic->access_role_id = $values['accessRoleId'] ?? null;
        $topic->published = true;
        $topic->ordering = 0;

        return $topic;
    }

    /** @param array<string,mixed> $values */
    private function lesson(array $values = []): LmsLesson
    {
        $lesson = new LmsLesson($this->createApplication());
        $lesson->id = $values['id'] ?? 30;
        $lesson->course_id = $values['courseId'] ?? 1;
        $lesson->topic_id = $values['topicId'] ?? 2;
        $lesson->title = ['fr' => $values['title'] ?? 'Première leçon'];
        $lesson->slug = $values['slug'] ?? 'premiere-lecon';
        $lesson->content_type = 'rich_text';
        $lesson->content = ['fr' => '<p>Contenu</p>'];
        $lesson->page_id = null;
        $lesson->video_url = null;
        $lesson->lesson_type = $values['lessonType'] ?? 'free';
        $lesson->access_role_id = $values['accessRoleId'] ?? null;
        $lesson->required_lesson_ids = $values['requiredLessonIds'] ?? null;
        $lesson->in_all_lessons = true;
        $lesson->published = true;
        $lesson->ordering = 0;

        return $lesson;
    }

    /** Contexte commun de l'édition d'une leçon : cours 1 et topic 2. */
    private function lessonScope(): LmsCatalogueHelper
    {
        $helper = $this->createMock(LmsCatalogueHelper::class);
        $helper->method('findCourse')->with(1, 1)->willReturn($this->course(['id' => 1]));
        $helper->method('findTopic')->with(2, 1)->willReturn($this->topic(['id' => 2]));

        return $helper;
    }

    /** @param list<array<string,mixed>> $publications */
    private function coursePayload(array $publications, float $price = 0): object
    {
        return (object) [
            'title' => 'Mon cours',
            'price' => $price,
            'currency' => 'EUR',
            'publications' => $publications,
        ];
    }

    /** @param array<string,mixed> $values */
    private function lessonPayload(array $values = []): object
    {
        $payload = [
            'courseId' => 1,
            'topicId' => 2,
            'title' => 'Deuxième leçon',
            'content' => '<p>Contenu</p>',
            'contentType' => 'rich_text',
            'lessonType' => 'free',
            'inAllLessons' => true,
        ];

        return (object) array_merge($payload, $values);
    }
}

/**
 * Stub de WF : les tests fournissent eux-mêmes les helpers mockés. Le WF réel
 * reste utilisé, seules ses dépendances changent.
 */
final class LmsCatalogueWorkflowStub extends WFLmsCatalogue
{
    /** @var array<class-string,BaseApplicationItem> */
    public array $services = [];

    public function getSharedExtensionsClass(string $className): BaseApplicationItem
    {
        return $this->services[$className];
    }
}
