<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Controllers;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseController;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Template\TemplateResponse;
use YTassy\Tycms\Plugins\Lms\Views\CoursePage;
use YTassy\Tycms\Plugins\Lms\Views\LessonPage;
use YTassy\Tycms\Plugins\Lms\WF\TraitLmsWF;
use YTassy\Tycms\Response\RedirectResponse;
use YTassy\Tycms\Routing\Annotation\Doc\Controller;
use YTassy\Tycms\Routing\Annotation\Doc\ControllerMethod;

/**
 * Routes publiques du LMS (chantier § 5.1).
 *
 * La convention de langue des extensions place `{locale}` en premier segment.
 * Le WF refuse toute langue qui n'est pas celle servie par le Space courant :
 * la contrainte de format ne suffit donc pas à elle seule.
 */
#[Controller(name: 'lms_public_', isApi: false, path: '{locale}/lms')]
class LmsPublicController extends BaseController
{
    use TraitLmsWF;

    private const LOCALE = '[a-z]{2,3}(?:-[a-z0-9]{2,8})?';

    #[ControllerMethod(
        name: 'course',
        path: 'course/{courseId}/{slug}',
        where: ['locale' => self::LOCALE, 'courseId' => '\d+', 'slug' => '[A-Za-z0-9-]+'],
    )]
    public function course(string $locale, int $courseId, string $slug): TemplateResponse|RedirectResponse
    {
        return $this->renderCourse($locale, $courseId, $slug);
    }

    /** Ancien lien sans slug : la réponse porte le slug courant en 301. */
    #[ControllerMethod(
        name: 'course_canonical',
        path: 'course/{courseId}',
        where: ['locale' => self::LOCALE, 'courseId' => '\d+'],
    )]
    public function courseWithoutSlug(string $locale, int $courseId): TemplateResponse|RedirectResponse
    {
        return $this->renderCourse($locale, $courseId, null);
    }

    #[ControllerMethod(
        name: 'lesson',
        path: 'lesson/{lessonId}/{slug}',
        where: ['locale' => self::LOCALE, 'lessonId' => '\d+', 'slug' => '[A-Za-z0-9-]+'],
    )]
    public function lesson(string $locale, int $lessonId, string $slug): TemplateResponse|RedirectResponse
    {
        return $this->renderLesson($locale, $lessonId, $slug);
    }

    /** Ancien lien sans slug : la réponse porte le slug courant en 301. */
    #[ControllerMethod(
        name: 'lesson_canonical',
        path: 'lesson/{lessonId}',
        where: ['locale' => self::LOCALE, 'lessonId' => '\d+'],
    )]
    public function lessonWithoutSlug(string $locale, int $lessonId): TemplateResponse|RedirectResponse
    {
        return $this->renderLesson($locale, $lessonId, null);
    }

    private function renderLesson(string $locale, int $lessonId, ?string $slug): TemplateResponse|RedirectResponse
    {
        $page = $this->wfLmsPublic->lessonPage($locale, $lessonId, $slug);

        if ($page['redirect'] !== null) {
            return RedirectResponse::movedPermanently($page['redirect']);
        }

        return $this->getViewResponse(
            new LessonPage($this, $page),
            true,
            $page['title'],
            $page['breadcrumb'],
            false,
        );
    }

    private function renderCourse(string $locale, int $courseId, ?string $slug): TemplateResponse|RedirectResponse
    {
        $page = $this->wfLmsPublic->coursePage($locale, $courseId, $slug);

        // Le slug obsolète ou absent ne rejoue pas le rendu : une seule 301.
        if ($page['redirect'] !== null) {
            return RedirectResponse::movedPermanently($page['redirect']);
        }

        return $this->getViewResponse(
            new CoursePage($this, $page),
            true,
            $page['title'],
            $page['breadcrumb'],
            false,
        );
    }
}
