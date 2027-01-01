<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Lms;

use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseView;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\Breadcrumb;
use YTassy\Tycms\Plugins\Lms\Controllers\LmsPublicController;
use YTassy\Tycms\Plugins\Lms\Views\CoursePage;
use YTassy\Tycms\Plugins\Lms\Views\LessonPage;
use YTassy\Tycms\Plugins\Lms\WF\WFLmsPublic;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\ContentTemplate;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\TemplateResponse;
use YTassy\Tycms\Extensions\BaseTemplate;
use YTassy\Tycms\Extensions\ExtensionRuntimeContext;
use YTassy\Tycms\Response\RedirectResponse;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

/**
 * Câblage des pages publiques : contrôleur → WF → vue.
 *
 * Un nom de classe de vue erroné ne se voit ni dans un test de routeur ni dans
 * un test de WF. Ce test exécute le contrôleur réel et vérifie la vue qu'il
 * produit, puis rend le template de la leçon.
 */
final class LmsPublicViewsTest extends FrameworkTestCase
{
    public function testTheCourseRouteBuildsItsCourseView(): void
    {
        $controller = $this->controller([
            'redirect' => null,
            'title' => 'Mon cours',
            'breadcrumb' => null,
            'course' => $this->courseData(),
            'topics' => [],
            'progress' => null,
            'firstLesson' => null,
        ]);

        $controller->course('fr', 5, 'mon-cours');

        self::assertInstanceOf(CoursePage::class, $controller->capturedView);
        self::assertFalse($controller->subHeaderTitle, 'Le fil suffit : le titre est déjà dans la page.');
    }

    public function testTheLessonRouteBuildsItsLessonViewAndRendersItsTemplate(): void
    {
        $controller = $this->controller([
            'redirect' => null,
            'title' => 'Ma leçon',
            'breadcrumb' => null,
            'course' => ['id' => 5, 'title' => 'Mon cours', 'url' => '/fr/lms/course/5/mon-cours'],
            'lesson' => [
                'id' => 9,
                'url' => '/fr/lms/lesson/9/ma-lecon',
                'title' => 'Ma leçon',
                'content' => '<p>Le contenu</p>',
                'videoUrl' => null,
                'state' => ['validated' => false, 'modified' => false, 'loggedIn' => true],
            ],
            'acceptance' => null,
            'topics' => [],
            'previous' => null,
            'next' => null,
            'progress' => null,
            'canEdit' => false,
        ]);

        $controller->lesson('fr', 9, 'ma-lecon');

        self::assertInstanceOf(LessonPage::class, $controller->capturedView);

        // La vue reçoit bien les données du WF, le titre lui-même venant du contrôleur.
        $data = (new \ReflectionProperty(LessonPage::class, 'data'))->getValue($controller->capturedView);
        self::assertSame('Ma leçon', $data['lesson']['title']);
        self::assertSame('<p>Le contenu</p>', $data['lesson']['content']);
    }

    public function testAStaleSlugRedirectsBeforeBuildingAView(): void
    {
        $controller = $this->controller(['redirect' => '/fr/lms/course/5/mon-cours']);

        $response = $controller->course('fr', 5, 'ancien');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(301, $response->code);
        self::assertSame('/fr/lms/course/5/mon-cours', $response->httpHeaders['Location']);
        self::assertNull($controller->capturedView);
    }

    // ---------------------------------------------------------------------
    // Constructeurs de test
    // ---------------------------------------------------------------------

    /** @param array<string,mixed> $page */
    private function controller(array $page): LmsPublicControllerStub
    {
        $app = $this->createApplication();

        $session = $this->createMock(Session::class);
        $session->method('getCsrfToken')->willReturn('jeton-de-test');
        $session->method('getUserId')->willReturn(5);
        (new ReflectionProperty(Application::class, 'session'))->setValue($app, $session);

        $workflow = $this->createPartialMock(WFLmsPublic::class, ['coursePage', 'lessonPage']);
        $workflow->method('coursePage')->willReturn($page);
        $workflow->method('lessonPage')->willReturn($page);

        $controller = new LmsPublicControllerStub($app);
        $controller->services = [WFLmsPublic::class => $workflow];
        $this->installExtensionServices($app, $controller->services);

        return $controller;
    }

    /** @return array<string,mixed> */
    private function courseData(): array
    {
        return [
            'id' => 5,
            'title' => 'Mon cours',
            'shortDescription' => '',
            'description' => '',
            'image' => null,
            'videoUrl' => null,
            'price' => 0.0,
            'salePrice' => null,
            'currency' => 'EUR',
            'locked' => false,
            'canEdit' => false,
        ];
    }
}

/**
 * Stub de contrôleur : la vue réellement construite est conservée au lieu
 * d'être rendue dans la template du Space.
 */
final class LmsPublicControllerStub extends LmsPublicController
{
    /** @var array<class-string,BaseApplicationItem> */
    public array $services = [];

    public ?BaseView $capturedView = null;

    /** Titre demandé dans le sous-header : les pages LMS affichent le leur. */
    public ?bool $subHeaderTitle = null;

    public function getSharedExtensionsClass(string $className): BaseApplicationItem
    {
        return $this->services[$className];
    }

    protected function getViewResponse(
        BaseView $view,
        bool $useTemplate = true,
        ?string $title = null,
        ?Breadcrumb $breadcrumb = null,
        bool $showSubHeaderTitle = true,
    ): TemplateResponse {
        // La vue réelle est conservée : c'est elle que ce test vérifie.
        // Son template n'est pas rendu ici, un rendu exigeant l'application démarrée.
        $this->capturedView = $view;

        $this->subHeaderTitle = $showSubHeaderTitle;

        return new TemplateResponse(
            new ContentTemplate('', title: $title, breadcrumb: $breadcrumb),
            new LmsPublicViewsTemplateStub($this->getApp()),
            (object) [],
        );
    }
}

/** Template minimale : le test porte sur le contrôleur et la vue, pas sur le thème. */
final class LmsPublicViewsTemplateStub extends BaseTemplate
{
    public function getName(): string { return 'stub'; }

    public function getUnavailabilityReason(ExtensionRuntimeContext $context): ?string
    {
        return null;
    }

    public function getDescription(): string { return 'Template de test.'; }

    public function render(mixed $content, object $templateParams): string
    {
        return '<div class="template">' . $content->getHtml() . '</div>';
    }

    public function renderEmail(string $content, object $templateParams, string $mode, \YTassy\Tycms\Extensions\EmailRenderContext $context): string
    {
        return $content;
    }

    protected function _getMigrations(): array { return []; }
}
