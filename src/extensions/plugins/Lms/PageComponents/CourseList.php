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
 * Composant de page « Liste des cours ».
 *
 * Les options reprennent celles de l'ancien addon Joomla : catégories et
 * sous-catégories, vedette, accès, trois critères de tri, description, prix et
 * progression. La liste vit dans une page TyCMS ; la fiche cours a sa route.
 */
class CourseList extends PageComponent
{
    use TraitExtensionServices;
    use TraitLmsHelpers;

    private const DEFAULT_EMPTY_TEXT = 'Aucun cours trouvé.';

    private const ORDERINGS = [
        '' => 'Aucun',
        'alphabetical' => 'Alphabétique',
        'payable_then_free' => 'Payant puis gratuit',
        'free_then_payable' => 'Gratuit puis payant',
        'paid_then_unpaid' => 'Payés puis non payés',
    ];

    public static function getId(): string { return 'lms.course-list'; }

    public static function getLabel(): string { return 'Liste des cours'; }

    public static function getCategory(): string { return 'LMS'; }

    public static function getCanvasVueComponentName(): ?string { return 'lms/course-list'; }

    public static function getDefaultData(): array
    {
        return [
            'categoryIds' => [],
            'includeSubCategories' => true,
            'featured' => false,
            'accessibleOnly' => false,
            'ordering1' => '',
            'ordering2' => '',
            'ordering3' => '',
            'perPage' => 12,
            'showDescription' => true,
            'showPrice' => true,
            'showProgress' => true,
            'redirectFirstLesson' => false,
            'cardWidth' => 350,
            'cardMargin' => 20,
            'emptyText' => self::DEFAULT_EMPTY_TEXT,
            'emptyHtml' => '',
        ];
    }

    public static function getPropsSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'categoryIds' => ['type' => 'array', 'items' => ['type' => 'integer']],
                'includeSubCategories' => ['type' => 'boolean'],
                'featured' => ['type' => 'boolean'],
                'accessibleOnly' => ['type' => 'boolean'],
                'ordering1' => ['type' => 'string', 'enum' => array_keys(self::ORDERINGS)],
                'ordering2' => ['type' => 'string', 'enum' => array_keys(self::ORDERINGS)],
                'ordering3' => ['type' => 'string', 'enum' => array_keys(self::ORDERINGS)],
                'perPage' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'showDescription' => ['type' => 'boolean'],
                'showPrice' => ['type' => 'boolean'],
                'showProgress' => ['type' => 'boolean'],
                'redirectFirstLesson' => ['type' => 'boolean'],
                'cardWidth' => ['type' => 'integer', 'minimum' => 120, 'maximum' => 1000],
                'cardMargin' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                'emptyText' => ['type' => ['string', 'object']],
                'emptyHtml' => ['type' => ['string', 'object']],
            ],
            'additionalProperties' => false,
        ];
    }

    public function getGeneralForm(PageEditContext $context): ?Form
    {
        // L'éditeur ne porte pas de langue : les libellés suivent la langue publique du moment.
        $locale = $this->extensionServices->languages()->locale() ?? 'fr';

        $categories = [];
        foreach ($this->lmsCatalogueHelper->categoriesForSpace($context->spaceId) as $category) {
            $categories[] = [
                'value' => (int) $category->id,
                'label' => $this->lmsPublicHelper->localized($category->title, $locale),
            ];
        }

        $orderings = [];
        foreach (self::ORDERINGS as $value => $label) {
            $orderings[] = ['value' => $value, 'label' => $label];
        }

        return (new Form($this))->setId('lms.page.course_list')->setHideSingleSectionTab()
            ->addSection('general', 'Liste des cours')
            ->addField('general', 'categoryIds', 'core.select', [
                'label' => 'Catégories',
                'description' => 'Sans sélection, tous les cours publiés de l’espace sont listés.',
                'multiple' => true,
                'default' => [],
                'options' => $categories,
                'validation' => ['uniqueItems' => true],
                // Sélecteur multiple commun du Core, avec recherche intégrée.
                'ui' => ['picker' => 'dropdown-list', 'addLabel' => 'Ajouter une catégorie'],
            ])
            ->addField('general', 'includeSubCategories', 'core.switch', [
                'label' => 'Inclure les sous-catégories',
                'default' => true,
            ])
            ->addField('general', 'featured', 'core.switch', [
                'label' => 'Seulement les cours en vedette',
                'default' => false,
            ])
            ->addField('general', 'accessibleOnly', 'core.switch', [
                'label' => 'Seulement les cours gratuits ou achetés',
                'description' => 'Masque les cours payants non achetés.',
                'default' => false,
            ])
            ->addField('general', 'redirectFirstLesson', 'core.switch', [
                'label' => 'Ouvrir la première leçon au clic sur un cours',
                'description' => 'Sans leçon lisible, la carte ouvre la fiche du cours.',
                'default' => false,
            ])
            ->addField('general', 'perPage', 'core.number', [
                'label' => 'Cours par page',
                'description' => 'De 1 à 100. Une pagination apparaît au-delà.',
                'default' => 12,
                'min' => 1,
                'max' => 100,
            ])
            ->addField('general', 'ordering1', 'core.select', ['label' => 'Tri 1', 'default' => '', 'options' => $orderings])
            ->addField('general', 'ordering2', 'core.select', ['label' => 'Tri 2', 'default' => '', 'options' => $orderings])
            ->addField('general', 'ordering3', 'core.select', ['label' => 'Tri 3', 'default' => '', 'options' => $orderings])
            ->addField('general', 'cardWidth', 'core.number', [
                'label' => 'Largeur d’une carte (px)',
                'default' => 350,
                'min' => 120,
                'max' => 1000,
            ])
            ->addField('general', 'cardMargin', 'core.number', [
                'label' => 'Marge autour des cartes (px)',
                'default' => 20,
                'min' => 0,
                'max' => 100,
            ])
            ->addField('general', 'showDescription', 'core.switch', ['label' => 'Afficher la description courte', 'default' => true])
            ->addField('general', 'showPrice', 'core.switch', ['label' => 'Afficher le prix', 'default' => true])
            ->addField('general', 'showProgress', 'core.switch', ['label' => 'Afficher la progression', 'default' => true])
            ->addField('general', 'emptyText', 'core.localized_text', [
                'label' => 'Texte si aucun cours',
                'default' => self::DEFAULT_EMPTY_TEXT,
                'maxLength' => 500,
            ])
            ->addField('general', 'emptyHtml', 'core.rich_text', [
                'label' => 'Contenu affiché si aucun cours (prioritaire)',
                'description' => 'Laisser vide pour utiliser le texte simple ci-dessus.',
                'default' => '',
            ]);
    }

    public function normalizeData(object $data, PageNormalizationContext $context): object
    {
        $data = clone $data;
        $data->categoryIds = array_values(array_unique(array_filter(array_map(
            'intval',
            is_array($data->categoryIds ?? null) ? $data->categoryIds : [],
        ))));
        $data->includeSubCategories = (bool) ($data->includeSubCategories ?? true);
        $data->featured = (bool) ($data->featured ?? false);
        $data->accessibleOnly = (bool) ($data->accessibleOnly ?? false);
        $data->perPage = max(1, min(100, (int) ($data->perPage ?? 12)));
        $data->showDescription = (bool) ($data->showDescription ?? true);
        $data->showPrice = (bool) ($data->showPrice ?? true);
        $data->showProgress = (bool) ($data->showProgress ?? true);
        $data->redirectFirstLesson = (bool) ($data->redirectFirstLesson ?? false);
        $data->cardWidth = max(120, min(1000, (int) ($data->cardWidth ?? 350)));
        $data->cardMargin = max(0, min(100, (int) ($data->cardMargin ?? 20)));
        $data->emptyHtml = is_string($data->emptyHtml ?? null) ? $data->emptyHtml : '';

        foreach (['ordering1', 'ordering2', 'ordering3'] as $key) {
            $value = $data->$key ?? '';
            $data->$key = is_string($value) && array_key_exists($value, self::ORDERINGS) ? $value : '';
        }

        return $data;
    }

    public function render(object $node, PageRenderContext $context): string
    {
        $props = $node->props;

        $result = $this->lmsPublicHelper->coursesForSpace($context->spaceId, [
            'categoryIds' => $props->categoryIds ?? [],
            'includeSubCategories' => (bool) ($props->includeSubCategories ?? true),
            'featured' => (bool) ($props->featured ?? false),
            'accessibleOnly' => (bool) ($props->accessibleOnly ?? false),
            'orderings' => [
                (string) ($props->ordering1 ?? ''),
                (string) ($props->ordering2 ?? ''),
                (string) ($props->ordering3 ?? ''),
            ],
            'perPage' => (int) ($props->perPage ?? 12),
            'page' => $this->currentPage(),
            'locale' => $context->locale,
        ]);

        if ($result['items'] === []) {
            // Un texte riche saisi dans l'éditeur est déjà purifié à l'enregistrement.
            $emptyHtml = trim($context->text($props->emptyHtml ?? ''));
            if ($emptyHtml !== '') {
                return '<div class="lms-course-list lms-course-list-empty">' . $emptyHtml . '</div>';
            }

            $empty = trim($context->text($props->emptyText ?? self::DEFAULT_EMPTY_TEXT));

            return '<div class="lms-course-list"><p class="text-body-secondary">'
                . HtmlTools::escape($empty !== '' ? $empty : self::DEFAULT_EMPTY_TEXT) . '</p></div>';
        }

        // Redirection facultative : la carte ouvre la première leçon lisible du cours.
        $firstLessons = ($props->redirectFirstLesson ?? false) === true
            ? $this->lmsPublicHelper->firstLessons(array_map(
                static fn (array $item): int => (int) $item['course']->id,
                $result['items'],
            ), $context->locale)
            : [];

        $width = (int) ($props->cardWidth ?? 350);
        $margin = (int) ($props->cardMargin ?? 20);

        $html = '<div class="lms-course-list d-flex flex-wrap">';
        foreach ($result['items'] as $item) {
            // Le helper écarte déjà ces cours ; le rendu ne montre jamais une fiche en 404.
            if ($item['access']['reason'] === 'role') {
                continue;
            }

            $html .= $this->renderCard($item, $props, $context, $firstLessons, $width, $margin);
        }
        $html .= '</div>';

        return $html . $this->renderPagination($result);
    }

    /** @param array<string,mixed> $item */
    private function renderCard(
        array $item,
        object $props,
        PageRenderContext $context,
        array $firstLessons,
        int $width,
        int $margin,
    ): string {
        $course = $item['course'];
        $title = $this->lmsPublicHelper->localized($course->title, $context->locale);

        $url = $this->lmsPublicHelper->courseUrl($context->locale, (int) $course->id, (string) $course->slug);

        // Redirection demandée et leçon lisible : la carte ouvre directement la leçon.
        $lesson = $firstLessons[(int) $course->id] ?? null;
        if (is_array($lesson)) {
            $url = $this->lmsPublicHelper->lessonUrl($context->locale, $lesson['id'], $lesson['slug']);
        }

        // Largeur et marge des cartes reprises des réglages de l'ancien addon.
        $html = '<div class="lms-course-list-item" style="width:' . $width . 'px;margin:' . $margin . 'px">'
            . '<article class="card h-100"><div class="card-body d-flex flex-column">';

        if (($props->showDescription ?? true) === true) {
            $short = $this->lmsPublicHelper->localized($course->short_description, $context->locale);
            if ($short !== '') {
                $html .= '<p class="lms-course-list-description small text-body-secondary">'
                    . HtmlTools::escape($short) . '</p>';
            }
        }

        $html .= '<h3 class="h5 mt-auto"><a href="' . HtmlTools::escape($url) . '">'
            . HtmlTools::escape($title) . '</a></h3>';

        if (($props->showPrice ?? true) === true) {
            $price = (float) $course->price;
            $html .= '<p class="mb-0 small">' . ($price > 0
                ? HtmlTools::escape($this->formatPrice($course))
                : '<span class="badge text-bg-success">Gratuit</span>')
                . '</p>';
        }

        if (($props->showProgress ?? true) === true && is_array($item['progress'] ?? null)) {
            $total = (int) $item['progress']['total'];
            $completed = (int) $item['progress']['completed'];
            if ($total > 0) {
                $percent = (int) round($completed * 100 / $total);
                $html .= '<div class="progress mt-2" role="progressbar" aria-valuenow="' . $percent
                    . '" aria-valuemin="0" aria-valuemax="100" style="height:.5rem">'
                    . '<div class="progress-bar" style="width:' . $percent . '%"></div></div>'
                    . '<span class="lms-course-list-progress small text-body-secondary mt-1">'
                    . $completed . ' / ' . $total . ' leçons validées</span>';
            }
        }

        if ($item['access']['reason'] === 'payment') {
            $html .= '<p class="small text-body-secondary mt-2 mb-0">Cours payant : leçons gratuites consultables.</p>';
        }

        return $html . '</div></article></div>';
    }

    /** @param array{items:list<array>,total:int,page:int,pages:int} $result */
    private function renderPagination(array $result): string
    {
        if ($result['pages'] <= 1) {
            return '';
        }

        $path = trim((string) ($this->request->path ?? '/'));

        $link = function (int $page, string $label) use ($path): string {
            return '<a class="page-link" href="' . HtmlTools::escape($path . '?lms_page=' . $page) . '">'
                . HtmlTools::escape($label) . '</a>';
        };

        $html = '<nav class="lms-course-list-pagination mt-4" aria-label="Pagination des cours"><ul class="pagination">';

        if ($result['page'] > 1) {
            $html .= '<li class="page-item">' . $link($result['page'] - 1, 'Précédent') . '</li>';
        }

        $html .= '<li class="page-item disabled"><span class="page-link">'
            . 'Page ' . $result['page'] . ' sur ' . $result['pages'] . '</span></li>';

        if ($result['page'] < $result['pages']) {
            $html .= '<li class="page-item">' . $link($result['page'] + 1, 'Suivant') . '</li>';
        }

        return $html . '</ul></nav>';
    }

    /** Page demandée par la pagination, bornée par la lecture. */
    private function currentPage(): int
    {
        $value = $this->request?->query('lms_page', '1');

        return is_string($value) && ctype_digit($value) ? max(1, (int) $value) : 1;
    }

    private function formatPrice(object $course): string
    {
        $price = $course->sale_price !== null && (float) $course->sale_price > 0 && (float) $course->sale_price < (float) $course->price
            ? (float) $course->sale_price
            : (float) $course->price;
        $currency = (string) $course->currency;

        return $currency === 'EUR'
            ? number_format($price, 2, ',', ' ') . ' €'
            : number_format($price, 2, ',', ' ') . ' ' . $currency;
    }
}
