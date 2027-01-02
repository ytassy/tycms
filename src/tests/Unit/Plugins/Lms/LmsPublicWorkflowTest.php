<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Lms;

use ReflectionMethod;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\Breadcrumb;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Language\PublicLocaleHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Menu\MenuHelper;
use YTassy\Tycms\CoreExts\Core\Helper\ShortCode\ShortCodeHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceHelper;
use YTassy\Tycms\CoreExts\Core\Helper\UserHelper;
use YTassy\Tycms\CoreExts\Core\Models\Menu;
use YTassy\Tycms\CoreExts\Core\Models\MenuItem;
use YTassy\Tycms\CoreExts\Core\Models\Space;
use YTassy\Tycms\Exceptions\NotFoundException;
use YTassy\Tycms\Plugins\Lms\Controllers\LmsPublicController;
use YTassy\Tycms\Plugins\Lms\Helpers\LmsPublicHelper;
use YTassy\Tycms\Plugins\Lms\Permissions;
use YTassy\Tycms\Plugins\Lms\Plugin;
use YTassy\Tycms\Plugins\Lms\WF\WFLmsPublic;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Routing\Router;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

/**
 * Page publique d'un cours (lot 2).
 *
 * Le WF réel est exercé avec un helper partiel : les lectures SQL sont
 * remplacées, la projection localisée et la construction d'URL restent réelles.
 */
final class LmsPublicWorkflowTest extends FrameworkTestCase
{
    public function testThePublicRoutesCarryTheLocaleSegment(): void
    {
        $app = $this->createApplication();
        $router = new Router($app);

        $register = new ReflectionMethod(Router::class, 'registerController');
        $register->invoke($router, new LmsPublicController(new Plugin($app)));

        $route = $router->resolve(new Request(RequestMethod::GET, '/fr/lms/course/5/mon-cours'));
        self::assertNotNull($route);
        self::assertSame('lms_public_course', $route->name);
        self::assertSame('fr', $route->params['locale']);
        self::assertSame('5', $route->params['courseId']);

        $canonical = $router->resolve(new Request(RequestMethod::GET, '/fr/lms/course/5'));
        self::assertNotNull($canonical);
        self::assertSame('lms_public_course_canonical', $canonical->name);

        $lesson = $router->resolve(new Request(RequestMethod::GET, '/fr/lms/lesson/9/ma-lecon'));
        self::assertNotNull($lesson);
        self::assertSame('lms_public_lesson', $lesson->name);
        self::assertSame('9', $lesson->params['lessonId']);

        $lessonCanonical = $router->resolve(new Request(RequestMethod::GET, '/fr/lms/lesson/9'));
        self::assertNotNull($lessonCanonical);
        self::assertSame('lms_public_lesson_canonical', $lessonCanonical->name);

        // Un premier segment qui n'est pas une langue ne doit pas atteindre la page.
        self::assertNull($router->resolve(new Request(RequestMethod::GET, '/quels/lms/course/5/mon-cours')));
    }

    public function testACourseFromAnotherLanguageAnswersNotFound(): void
    {
        $helper = $this->publicHelper();
        $helper->expects(self::never())->method('publishedCourse');

        $this->expectException(NotFoundException::class);

        $this->workflow($helper, locale: 'fr')->coursePage('en', 5, 'mon-cours');
    }

    public function testAnUnknownCourseAnswersNotFound(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedCourse')->with(5, 1)->willReturn(null);

        $this->expectException(NotFoundException::class);

        $this->workflow($helper)->coursePage('fr', 5, 'mon-cours');
    }

    public function testARoleLockedCourseIsHidden(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedCourse')->willReturn($this->courseRow());
        $helper->method('accessFor')->willReturn(['accessible' => false, 'reason' => 'role']);

        $this->expectException(NotFoundException::class);

        $this->workflow($helper)->coursePage('fr', 5, 'mon-cours');
    }

    public function testAMissingOrStaleSlugRedirectsToTheCanonicalUrl(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedCourse')->willReturn($this->courseRow());
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);

        $workflow = $this->workflow($helper);

        self::assertSame('/fr/lms/course/5/mon-cours', $workflow->coursePage('fr', 5, null)['redirect']);
        self::assertSame('/fr/lms/course/5/mon-cours', $workflow->coursePage('fr', 5, 'ancien-slug')['redirect']);
    }

    public function testAPaidCourseKeepsItsPageAndLocksPaidLessons(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedCourse')->willReturn($this->courseRow([
            'price' => 49.0,
            'description' => '{"fr":"<p>Présentation</p>"}',
        ]));
        $helper->method('accessFor')->willReturn(['accessible' => false, 'reason' => 'payment']);
        $helper->method('programme')->with(5)->willReturn([$this->topicGroup()]);

        $page = $this->workflow($helper)->coursePage('fr', 5, 'mon-cours');

        self::assertNull($page['redirect']);
        self::assertTrue($page['course']['locked']);
        self::assertSame('Mon cours', $page['course']['title']);
        self::assertSame('<p>Présentation</p>', $page['course']['description']);

        $lessons = $page['topics'][0]['lessons'];
        self::assertFalse($lessons[0]['locked'], 'Une leçon gratuite reste lisible.');
        self::assertTrue($lessons[1]['locked'], 'Une leçon payante est verrouillée.');
    }

    public function testAFreeCourseOpensAllItsLessons(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedCourse')->willReturn($this->courseRow());
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);
        $helper->method('programme')->willReturn([$this->topicGroup()]);

        $page = $this->workflow($helper)->coursePage('fr', 5, 'mon-cours');

        // Un cours gratuit ouvre toutes ses leçons, même celles marquées payantes.
        self::assertFalse($page['course']['locked']);
        self::assertFalse($page['topics'][0]['lessons'][1]['locked']);
    }

    public function testTheCoursePageDecodesCommonLanguageTitleAndDescriptions(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedCourse')->willReturn($this->courseRow([
            'title' => '"Mon cours"',
            'short_description' => '"Une présentation courte."',
            'description' => '"<p>Présentation</p>"',
        ]));
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);
        $helper->method('programme')->willReturn([]);
        $helper->method('progressForCourses')->willReturn([]);

        $page = $this->workflow($helper)->coursePage('fr', 5, 'mon-cours');

        self::assertSame('Mon cours', $page['course']['title']);
        self::assertSame('Une présentation courte.', $page['course']['shortDescription']);
        self::assertSame('<p>Présentation</p>', $page['course']['description']);
    }

    public function testALessonWithAMissingRoleIsHidden(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedCourse')->willReturn($this->courseRow());
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);
        $helper->method('programme')->willReturn([$this->topicGroup(firstLessonRole: 4)]);

        $page = $this->workflow($helper)->coursePage('fr', 5, 'mon-cours');

        $lessons = $page['topics'][0]['lessons'];
        self::assertCount(1, $lessons, 'La leçon réservée à un rôle non détenu est masquée.');
        self::assertSame(11, $lessons[0]['id']);
    }

    public function testALessonRoleHeldKeepsTheLessonVisible(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedCourse')->willReturn($this->courseRow());
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);
        $helper->method('programme')->willReturn([$this->topicGroup(firstLessonRole: 4)]);

        $page = $this->workflow($helper, roles: [4])->coursePage('fr', 5, 'mon-cours');

        self::assertCount(2, $page['topics'][0]['lessons']);
    }

    public function testALessonWithoutContentIsNotListed(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedCourse')->willReturn($this->courseRow());
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);
        $helper->method('programme')->willReturn([$this->topicGroup(firstLessonHasContent: false)]);

        $page = $this->workflow($helper)->coursePage('fr', 5, 'mon-cours');

        // Elle répondrait 404 : pas de lien mort dans le programme.
        self::assertCount(1, $page['topics'][0]['lessons']);
        self::assertSame(11, $page['topics'][0]['lessons'][0]['id']);
    }

    public function testATopicWithAMissingRoleHidesAllItsLessons(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedCourse')->willReturn($this->courseRow());
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);
        $helper->method('programme')->willReturn([$this->topicGroup(topicRole: 4)]);

        $page = $this->workflow($helper)->coursePage('fr', 5, 'mon-cours');

        self::assertSame([], $page['topics'], 'Un topic réservé est masqué avec ses leçons.');
    }

    public function testTheBreadcrumbUsesTheRootMenuEntry(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedCourse')->willReturn($this->courseRow());
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);
        $helper->method('programme')->willReturn([]);
        $helper->method('breadcrumbConfig')->with(7)->willReturn([
            'menuItemId' => 3,
            'showCourse' => true,
            'showTopic' => false,
            'showLesson' => true,
        ]);

        $menus = $this->createMock(MenuHelper::class);
        $menus->method('getPublicUrlFromMenuItem')->with(3, 1, 'fr')->willReturn('/fr/programme');
        $menus->method('getMenuItemAndMenu')->with(3)->willReturn([$this->menu(), $this->menuItem('Revenir au programme')]);

        $page = $this->workflow($helper, services: [MenuHelper::class => $menus])->coursePage('fr', 5, 'mon-cours');

        $breadcrumb = $page['breadcrumb'];
        self::assertInstanceOf(Breadcrumb::class, $breadcrumb);
        self::assertCount(2, $breadcrumb->items);
        self::assertSame('Revenir au programme', $breadcrumb->items[0]->label);
        self::assertSame('/fr/programme', $breadcrumb->items[0]->url);
        self::assertSame('Mon cours', $breadcrumb->items[1]->label);
        self::assertNull($breadcrumb->items[1]->url, 'L’élément courant n’a pas d’URL.');
    }

    public function testTheBreadcrumbIsOmittedWithoutMenuReference(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedCourse')->willReturn($this->courseRow());
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);
        $helper->method('programme')->willReturn([]);
        $helper->method('breadcrumbConfig')->willReturn(null);

        $page = $this->workflow($helper)->coursePage('fr', 5, 'mon-cours');

        self::assertNull($page['breadcrumb']);
    }

    public function testTheBreadcrumbIsOmittedWhenTheMenuIsNotVisible(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedCourse')->willReturn($this->courseRow());
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);
        $helper->method('programme')->willReturn([]);
        $helper->method('breadcrumbConfig')->willReturn([
            'menuItemId' => 3,
            'showCourse' => true,
            'showTopic' => false,
            'showLesson' => true,
        ]);

        $menus = $this->createMock(MenuHelper::class);
        $menus->method('getPublicUrlFromMenuItem')->willReturn(null);

        $page = $this->workflow($helper, services: [MenuHelper::class => $menus])->coursePage('fr', 5, 'mon-cours');

        self::assertNull($page['breadcrumb']);
    }

    public function testTheLessonPageRendersItsContentAndSidebar(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedLesson')->with(9, 1)->willReturn($this->lessonRow());
        $helper->method('programme')->willReturn([$this->topicGroup()]);
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);
        $helper->method('progressStatuses')->willReturn([10 => ['status' => 1, 'completedAt' => '2026-12-01 10:00:00']]);
        $helper->method('progressForLesson')->willReturn(null);
        $helper->method('progressForCourses')->willReturn([]);
        $helper->method('breadcrumbConfig')->willReturn(null);

        $page = $this->workflow($helper)->lessonPage('fr', 9, 'ma-lecon');

        self::assertNull($page['redirect']);
        self::assertSame('Ma leçon', $page['title']);
        self::assertSame('<p>Le contenu</p>', $page['lesson']['content']);
        self::assertNull($page['acceptance']);
        self::assertSame('Mon cours', $page['course']['title']);

        $sidebar = $page['topics'][0]['lessons'];
        self::assertTrue($sidebar[0]['validated'], 'La progression de la barre latérale suit le compte.');
        self::assertTrue($sidebar[0]['modified'], 'Une leçon modifiée depuis la validation est signalée.');
    }

    public function testAMarkdownLessonIsAlsoRenderedPublicly(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedLesson')->with(9, 1)->willReturn($this->lessonRow([
            'contentType' => 'markdown',
            'content' => '{"fr":"<h1>Leçon Markdown</h1><p>Contenu</p>"}',
        ]));
        $helper->method('programme')->willReturn([$this->topicGroup()]);
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);
        $helper->method('progressStatuses')->willReturn([]);
        $helper->method('progressForLesson')->willReturn(null);
        $helper->method('progressForCourses')->willReturn([]);
        $helper->method('breadcrumbConfig')->willReturn(null);

        $page = $this->workflow($helper)->lessonPage('fr', 9, 'ma-lecon');

        self::assertNull($page['redirect']);
        self::assertSame('<h1>Leçon Markdown</h1><p>Contenu</p>', $page['lesson']['content']);
    }

    public function testCommonLanguageLocalizedStringsAreDecoded(): void
    {
        $helper = $this->publicHelper();

        // Forme JSON d'un texte commun (language = *) : le JSON a ses guillemets
        // et ses échappements, la valeur affichée ne doit pas les conserver.
        self::assertSame('Mon cours', $helper->localized('"Mon cours"', 'fr'));
        self::assertSame('<p>Le contenu</p>', $helper->localized('"<p>Le contenu</p>"', 'fr'));

        // Une chaîne simple qui n'est pas du JSON reste une valeur commune.
        self::assertSame('Mon cours', $helper->localized('Mon cours', 'fr'));

        // Un objet localisé classique continue de sélectionner la langue.
        self::assertSame('Mon cours', $helper->localized('{"fr":"Mon cours","en":"My course"}', 'fr'));
        self::assertSame('My course', $helper->localized('{"fr":"Mon cours","en":"My course"}', 'en'));
    }

    public function testTheLessonPageDecodesCommonLanguageTitleAndContent(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedLesson')->with(9, 1)->willReturn($this->lessonRow([
            'title' => '"L’énergie et l’humain"',
            'content' => '"<p>L’être humain est composé d’une structure énergétique.</p>"',
            'courseTitle' => '"Reiki 1er degré"',
        ]));
        $helper->method('programme')->willReturn([]);
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);
        $helper->method('progressForCourses')->willReturn([]);
        $helper->method('breadcrumbConfig')->willReturn(null);

        $page = $this->workflow($helper)->lessonPage('fr', 9, 'ma-lecon');

        self::assertSame('L’énergie et l’humain', $page['title']);
        self::assertSame('<p>L’être humain est composé d’une structure énergétique.</p>', $page['lesson']['content']);
        self::assertSame('Reiki 1er degré', $page['course']['title']);
    }

    public function testALessonWhoseCommonLanguageContentIsEmptyIsNotFound(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedLesson')->willReturn($this->lessonRow(['content' => '""']));
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);

        $this->expectException(NotFoundException::class);

        $this->workflow($helper)->lessonPage('fr', 9, 'ma-lecon');
    }

    public function testTheLessonContentUsesThePageEditorShortCodeConverter(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedLesson')->willReturn($this->lessonRow([
            'content' => '"<p>[[DIAGRAM,width=70%]]flowchart LR A--&gt;B[[/DIAGRAM]]</p>"',
        ]));
        $helper->method('programme')->willReturn([]);
        $helper->method('accessFor')->willReturn(['accessible' => true, 'reason' => null]);
        $helper->method('progressForCourses')->willReturn([]);
        $helper->method('breadcrumbConfig')->willReturn(null);

        $shortCodes = $this->createMock(ShortCodeHelper::class);
        $shortCodes->expects(self::once())
            ->method('applyShortCodes')
            ->with(
                self::callback(static fn(string $html): bool => str_contains($html, '[[DIAGRAM,width=70%]]')),
                1,
            )
            ->willReturn('<div class="tytools-mermaid">diagramme</div>');

        $page = $this->workflow(
            $helper,
            services: [ShortCodeHelper::class => $shortCodes],
        )->lessonPage('fr', 9, 'ma-lecon');

        self::assertSame('<div class="tytools-mermaid">diagramme</div>', $page['lesson']['content']);
    }

    public function testALessonFromAnotherLanguageAnswersNotFound(): void
    {
        $helper = $this->publicHelper();
        $helper->expects(self::never())->method('publishedLesson');

        $this->expectException(NotFoundException::class);

        $this->workflow($helper, locale: 'fr')->lessonPage('en', 9, 'ma-lecon');
    }

    public function testAnUnknownLessonAnswersNotFound(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedLesson')->willReturn(null);

        $this->expectException(NotFoundException::class);

        $this->workflow($helper)->lessonPage('fr', 9, 'ma-lecon');
    }

    public function testALessonReservedToAMissingRoleIsHidden(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedLesson')->willReturn($this->lessonRow(['lessonRoleId' => 4]));

        $this->expectException(NotFoundException::class);

        $this->workflow($helper)->lessonPage('fr', 9, 'ma-lecon');
    }

    public function testAPaidLessonOfAnUnownedCourseAnswersNotFound(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedLesson')->willReturn($this->lessonRow(['price' => 49.0, 'lessonType' => 'paid']));
        $helper->method('accessFor')->willReturn(['accessible' => false, 'reason' => 'payment']);

        $this->expectException(NotFoundException::class);

        $this->workflow($helper)->lessonPage('fr', 9, 'ma-lecon');
    }

    public function testAStaleLessonSlugRedirectsToTheCanonicalUrl(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedLesson')->willReturn($this->lessonRow());

        $page = $this->workflow($helper)->lessonPage('fr', 9, 'ancien-slug');

        self::assertSame('/fr/lms/lesson/9/ma-lecon', $page['redirect']);
    }

    public function testUnacceptedPrerequisitesOpenTheAcceptancePortal(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedLesson')->willReturn($this->lessonRow(['required' => [11]]));
        $helper->method('acceptancesForLessons')->with(5, [11])->willReturn([]);
        $helper->method('lessonTitles')->with([11])->willReturn([11 => '{"fr":"Leçon préalable"}']);
        $helper->method('acceptanceTemplates')->willReturn([
            'message' => '<p>Bonjour %user_name%, vous devez accepter :</p>%acceptance_lessons%',
            'lessonTemplate' => '<a href="%url%">%title%</a> (%course_title%)',
        ]);
        $helper->method('acceptanceLessons')->with([11], 1, 'fr')->willReturn([
            11 => [
                'id' => 11,
                'title' => 'Leçon préalable',
                'url' => '/fr/lms/lesson/11/prealable',
                'courseTitle' => 'Cours préalable',
            ],
        ]);

        $page = $this->workflow($helper)->lessonPage('fr', 9, 'ma-lecon');

        self::assertNotNull($page['acceptance']);
        self::assertSame([
            ['id' => 11, 'title' => 'Leçon préalable', 'url' => '/fr/lms/lesson/11/prealable'],
        ], $page['acceptance']['missing']);
        self::assertTrue($page['acceptance']['loggedIn']);
        self::assertStringContainsString('Bonjour', $page['acceptance']['messageHtml']);
        self::assertStringContainsString('/fr/lms/lesson/11/prealable', $page['acceptance']['messageHtml']);
        self::assertStringContainsString('Cours préalable', $page['acceptance']['messageHtml']);
    }

    public function testAcceptedPrerequisitesLetTheLessonOpen(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedLesson')->willReturn($this->lessonRow(['required' => [11]]));
        $helper->method('acceptancesForLessons')->willReturn([11 => (object) ['lesson_id' => 11]]);
        $helper->method('programme')->willReturn([]);
        $helper->method('progressForCourses')->willReturn([]);

        $page = $this->workflow($helper)->lessonPage('fr', 9, 'ma-lecon');

        self::assertNull($page['acceptance']);
    }

    public function testTheLessonBreadcrumbAddsTheTopicWhenConfigured(): void
    {
        $helper = $this->publicHelper();
        $helper->method('publishedLesson')->willReturn($this->lessonRow());
        $helper->method('programme')->willReturn([]);
        $helper->method('progressForCourses')->willReturn([]);
        $helper->method('breadcrumbConfig')->willReturn([
            'menuItemId' => 3,
            'showCourse' => true,
            'showTopic' => true,
            'showLesson' => true,
        ]);

        $menus = $this->createMock(MenuHelper::class);
        $menus->method('getPublicUrlFromMenuItem')->willReturn('/fr/programme');
        $menus->method('getMenuItemAndMenu')->willReturn([$this->menu(), $this->menuItem('Revenir au programme')]);

        $page = $this->workflow($helper, services: [MenuHelper::class => $menus])->lessonPage('fr', 9, 'ma-lecon');

        $labels = array_map(static fn ($item): string => $item->label, $page['breadcrumb']->items);
        self::assertSame(['Revenir au programme', 'Mon cours', 'Module 1', 'Ma leçon'], $labels);
        self::assertNull($page['breadcrumb']->items[3]->url, 'La leçon courante n’a pas d’URL.');
    }

    private function lessonRow(array $values = []): object
    {
        return (object) [
            'id' => 9,
            'course_id' => 5,
            'topic_id' => 2,
            'title' => $values['title'] ?? '{"fr":"Ma leçon"}',
            'slug' => 'ma-lecon',
            'content_type' => $values['contentType'] ?? 'rich_text',
            'content' => $values['content'] ?? '{"fr":"<p>Le contenu</p>"}',
            'video_url' => null,
            'lesson_type' => $values['lessonType'] ?? 'free',
            'lesson_role_id' => $values['lessonRoleId'] ?? null,
            'required_lesson_ids' => ($values['required'] ?? []) === [] ? null : json_encode($values['required']),
            'ordering' => 0,
            'modified' => '2026-12-05 09:00:00',
            'topic_title' => $values['topicTitle'] ?? '{"fr":"Module 1"}',
            'topic_role_id' => null,
            'course_title' => $values['courseTitle'] ?? '{"fr":"Mon cours"}',
            'course_slug' => 'mon-cours',
            'price' => $values['price'] ?? 0.0,
            'owner_space_id' => 1,
            'publication_role_id' => null,
            'category_id' => 7,
        ];
    }

    // ---------------------------------------------------------------------
    // Constructeurs de test
    // ---------------------------------------------------------------------

    /** @param array<string,BaseApplicationItem> $services */
    private function workflow(
        LmsPublicHelper $helper,
        string $locale = 'fr',
        array $services = [],
        array $roles = [],
    ): WFLmsPublic {
        $app = $this->createApplication();

        // La page leçon lit le compte courant pour la progression et l'acceptation.
        $session = $this->createMock(Session::class);
        $session->method('getUserId')->willReturn(5);
        (new ReflectionProperty(Application::class, 'session'))->setValue($app, $session);

        $space = new Space($app);
        $space->id = 1;
        $space->title = 'Espace principal';

        $spaces = $this->createMock(SpaceHelper::class);
        $spaces->method('getCurrentSpace')->willReturn($space);

        // PublicLocaleHelper est final : la langue est posée directement sur l'instance réelle.
        $locales = new PublicLocaleHelper($app);
        (new ReflectionProperty(PublicLocaleHelper::class, 'locale'))->setValue($locales, $locale);

        $acl = $this->createMock(AclHelper::class);
        $acl->method('hasGlobalPermission')->willReturnCallback(
            static fn (string $permission): bool => $permission !== Permissions::EDIT,
        );
        $acl->method('hasGlobalRole')->willReturnCallback(
            static fn (int $roleId): bool => in_array($roleId, $roles, true),
        );
        $users = $this->createStub(UserHelper::class);
        $users->method('getUser')->willReturn(null);

        $workflow = new LmsPublicWorkflowStub($app);
        $workflow->services = [
            LmsPublicHelper::class => $helper,
            SpaceHelper::class => $spaces,
            PublicLocaleHelper::class => $locales,
            AclHelper::class => $acl,
            UserHelper::class => $users,
            ...$services,
        ];
        $this->installExtensionServices($app, $workflow->services);

        return $workflow;
    }

    /** Helper partiel : les lectures SQL sont stubbées, la projection reste réelle. */
    private function publicHelper(): LmsPublicHelper
    {
        return $this->createPartialMock(LmsPublicHelper::class, [
            'publishedCourse',
            'publishedLesson',
            'accessFor',
            'programme',
            'progressForCourses',
            'progressStatuses',
            'progressForLesson',
            'acceptancesForLessons',
            'lessonTitles',
            'acceptanceTemplates',
            'acceptanceLessons',
            'breadcrumbConfig',
        ]);
    }

    /** @param array<string,mixed> $values */
    private function courseRow(array $values = []): object
    {
        return (object) [
            'id' => 5,
            'space_id' => 1,
            'title' => '{"fr":"Mon cours","en":"My course"}',
            'slug' => 'mon-cours',
            'short_description' => '{"fr":"Une présentation courte."}',
            'description' => null,
            'image' => null,
            'video_url' => null,
            'price' => 0.0,
            'sale_price' => null,
            'currency' => 'EUR',
            'featured' => false,
            'ordering' => 0,
            'category_id' => 7,
            'access_role_id' => null,
            ...$values,
        ];
    }

    private function topicGroup(
        ?int $topicRole = null,
        ?int $firstLessonRole = null,
        bool $firstLessonHasContent = true,
    ): array {
        return [
            'topic' => (object) ['id' => 2, 'title' => '{"fr":"Module 1"}', 'access_role_id' => $topicRole],
            'lessons' => [
                (object) [
                    'id' => 10,
                    'title' => '{"fr":"Leçon gratuite"}',
                    'slug' => 'lecon-gratuite',
                    'lesson_type' => 'free',
                    'access_role_id' => $firstLessonRole,
                    'has_content' => $firstLessonHasContent,
                    'modified' => '2026-12-05 09:00:00',
                    'content_type' => 'rich_text',
                    'video_url' => null,
                    'required_lesson_ids' => [],
                ],
                (object) [
                    'id' => 11,
                    'title' => '{"fr":"Leçon payante"}',
                    'slug' => 'lecon-payante',
                    'lesson_type' => 'paid',
                    'access_role_id' => null,
                    'has_content' => true,
                    'modified' => '2026-12-05 09:00:00',
                    'content_type' => 'rich_text',
                    'video_url' => null,
                    'required_lesson_ids' => [],
                ],
            ],
        ];
    }

    private function menu(): Menu
    {
        $menu = new Menu($this->createApplication());
        $menu->space_id = 1;

        return $menu;
    }

    private function menuItem(string $title): MenuItem
    {
        $item = new MenuItem($this->createApplication());
        $item->title = $title;
        $item->status = 1;

        return $item;
    }
}

/** Stub de WF : seules les dépendances partagées changent. */
final class LmsPublicWorkflowStub extends WFLmsPublic
{
    /** @var array<class-string,BaseApplicationItem> */
    public array $services = [];

    protected function renderLessonContent(object $lesson, int $spaceId, string $locale): string
    {
        return $this->lmsPublicHelper->localized($lesson->content, $locale);
    }

    public function getSharedExtensionsClass(string $className): BaseApplicationItem
    {
        return $this->services[$className];
    }
}
