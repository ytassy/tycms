<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\PageComponents;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\Page\PageComponent;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Page\PageEditContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Page\PageNormalizationContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Page\PageRenderContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Traits\TraitExtensionServices;
use YTassy\Tycms\Lib\Forms\Form;
use YTassy\Tycms\Plugins\Lms\Helpers\TraitLmsHelpers;
use YTassy\Tycms\Tools\HtmlTools;

/**
 * Composant de page « Lien vers un cours ou une leçon ».
 *
 * L'éditeur ne choisit qu'un cours et, facultativement, une leçon de ce cours.
 * L'URL, le slug et le libellé de repli sont résolus au rendu : une page ne
 * garde ni URL figée ni slug obsolète. Un cours ou une leçon non publiés dans
 * le Space courant ne rendent rien.
 */
class LmsLink extends PageComponent
{
    use TraitExtensionServices;
    use TraitLmsHelpers;

    public static function getId(): string { return 'lms.link'; }

    public static function getLabel(): string { return 'Lien vers un cours ou une leçon'; }

    public static function getCategory(): string { return 'LMS'; }

    public static function getDefaultData(): array
    {
        return ['courseId' => null, 'lessonId' => null, 'label' => ''];
    }

    public static function getPropsSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'courseId' => ['type' => ['integer', 'null']],
                'lessonId' => ['type' => ['integer', 'null']],
                'label' => ['type' => ['string', 'object']],
            ],
            'additionalProperties' => false,
        ];
    }

    public function getGeneralForm(PageEditContext $context): ?Form
    {
        $locale = $this->extensionServices->languages()->locale() ?? 'fr';

        $courses = [];
        $courseTitles = [];
        foreach ($this->lmsCatalogueHelper->coursesForSpace($context->spaceId) as $course) {
            $title = $this->lmsPublicHelper->localized($course->title, $locale);
            $courseTitles[(int) $course->id] = $title;
            $courses[] = ['value' => (int) $course->id, 'label' => $title];
        }

        // La leçon ne porte pas le titre du cours : il est repris de la liste précédente.
        $lessons = [];
        foreach ($this->lmsCatalogueHelper->lessonsForSpace($context->spaceId) as $lesson) {
            $lessons[] = [
                'value' => (int) $lesson->id,
                'label' => ($courseTitles[(int) $lesson->course_id] ?? '') . ' — '
                    . $this->lmsPublicHelper->localized($lesson->title, $locale),
            ];
        }

        return (new Form($this))->setId('lms.page.link')->setHideSingleSectionTab()
            ->addSection('general', 'Lien LMS')
            ->addField('general', 'courseId', 'core.select', [
                'label' => 'Cours',
                'default' => null,
                'options' => $courses,
                'description' => 'Le lien suit l’URL publique du cours dans la langue de la page.',
            ])
            ->addField('general', 'lessonId', 'core.select', [
                'label' => 'Leçon (facultatif)',
                'default' => null,
                'options' => $lessons,
                'description' => 'Sans leçon, le lien ouvre la fiche du cours.',
            ])
            ->addField('general', 'label', 'core.localized_text', [
                'label' => 'Libellé',
                'default' => '',
                'maxLength' => 200,
                'description' => 'Vide, le libellé reprend le titre du cours ou de la leçon.',
            ]);
    }

    public function normalizeData(object $data, PageNormalizationContext $context): object
    {
        $data = clone $data;
        $data->courseId = (int) ($data->courseId ?? 0) ?: null;
        $data->lessonId = (int) ($data->lessonId ?? 0) ?: null;

        return $data;
    }

    public function render(object $node, PageRenderContext $context): string
    {
        $courseId = (int) ($node->props->courseId ?? 0);
        if ($courseId <= 0) {
            return '';
        }

        $label = trim($context->text($node->props->label ?? ''));
        $lessonId = (int) ($node->props->lessonId ?? 0);

        if ($lessonId > 0) {
            $lesson = $this->lmsPublicHelper->publishedLesson($lessonId, $context->spaceId);

            // Une leçon d'un autre cours ou non publiée ici ne produit pas de lien.
            if ($lesson === null || (int) $lesson->course_id !== $courseId) {
                return '';
            }

            $url = $this->lmsPublicHelper->lessonUrl($context->locale, $lessonId, (string) $lesson->slug);
            if ($label === '') {
                $label = $this->lmsPublicHelper->localized($lesson->title, $context->locale);
            }
        } else {
            $course = $this->lmsPublicHelper->publishedCourse($courseId, $context->spaceId);
            if ($course === null) {
                return '';
            }

            $url = $this->lmsPublicHelper->courseUrl($context->locale, $courseId, (string) $course->slug);
            if ($label === '') {
                $label = $this->lmsPublicHelper->localized($course->title, $context->locale);
            }
        }

        if (trim($label) === '') {
            return '';
        }

        return '<a class="lms-link" href="' . HtmlTools::escape($url) . '">' . HtmlTools::escape($label) . '</a>';
    }
}
