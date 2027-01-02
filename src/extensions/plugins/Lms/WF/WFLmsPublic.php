<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\WF;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\Breadcrumb;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\BreadcrumbItem;
use YTassy\Tycms\Exceptions\NotFoundException;
use YTassy\Tycms\Plugins\Lms\Helpers\TraitLmsHelpers;
use YTassy\Tycms\Plugins\Lms\Permissions;
use YTassy\Tycms\Tools\HtmlTools;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseWF;

/**
 * Pages publiques du LMS.
 *
 * Le Space et la langue viennent de la requête, jamais du navigateur. Une
 * fiche cours introuvable, non publiée ou réservée à un rôle répond 404 ; un
 * cours payant non acheté reste lisible, avec ses leçons payantes verrouillées.
 */
class WFLmsPublic extends BaseWF
{
    use TraitLmsHelpers;

    /**
     * Données de la fiche cours.
     *
     * `redirect` porte l'URL canonique quand le slug est absent ou obsolète ;
     * le contrôleur répond alors 301 sans charger le programme.
     *
     * @throws NotFoundException
     * @return array{redirect:?string,title:string,breadcrumb:?Breadcrumb,course:array,topics:list<array>,progress:?array}
     */
    public function coursePage(string $locale, int $courseId, ?string $slug): array
    {
        $space = $this->coreServices->spaces()->getCurrentSpace();
        $activeLocale = $this->coreServices->languages()->locale();

        // Une route publique d'extension n'accepte que la langue servie par ce Space.
        if ($activeLocale === null || $locale !== $activeLocale) {
            throw new NotFoundException();
        }

        $course = $this->lmsPublicHelper->publishedCourse($courseId, $space->id);
        if ($course === null) {
            throw new NotFoundException();
        }

        $publication = (object) ['access_role_id' => $course->access_role_id];
        $access = $this->lmsPublicHelper->accessFor($course, $publication, $space->id);
        $reason = $access['reason'] ?? null;

        // Un cours réservé à un rôle non détenu ne se révèle pas : 404, comme une absence.
        if ($reason === 'role') {
            throw new NotFoundException();
        }

        $canonicalUrl = $this->lmsPublicHelper->courseUrl($locale, (int) $course->id, (string) $course->slug);
        if ($slug !== $course->slug) {
            return [
                'redirect' => $canonicalUrl,
                'title' => '',
                'breadcrumb' => null,
                'course' => [],
                'topics' => [],
                'progress' => null,
                'modifiedAny' => false,
            ];
        }

        $title = $this->lmsPublicHelper->localized($course->title, $locale);

        // Un cours payant non acheté garde sa fiche : seules les leçons gratuites sont lisibles.
        $locked = $reason === 'payment';

        $sidebar = $this->sidebar(
            (int) $course->id,
            (int) $course->space_id,
            $locale,
            $locked,
            null,
        );
        $topics = $sidebar['topics'];
        $progress = $this->lmsPublicHelper->progressForCourses([(int) $course->id])[(int) $course->id] ?? null;

        // « Commencer » vise la première leçon réellement ouvrable.
        $firstLesson = null;
        foreach ($topics as $topic) {
            foreach ($topic['lessons'] as $item) {
                if (!$item['locked']) {
                    $firstLesson = ['title' => $item['title'], 'url' => $item['url']];
                    break 2;
                }
            }
        }

        return [
            'redirect' => null,
            'title' => $title,
            'breadcrumb' => $this->breadcrumb($course, $space->id, $locale, $title),
            'firstLesson' => $firstLesson,
            'pageUrl' => $canonicalUrl,
            'loggedIn' => (int) ($this->session->getUserId() ?? 0) > 0,
            'course' => [
                'id' => (int) $course->id,
                'title' => $title,
                'shortDescription' => $this->lmsPublicHelper->localized($course->short_description, $locale),
                // Description et contenu sont purifiés à l'enregistrement par le texte riche commun.
                'description' => $this->renderShortCodes(
                    $this->lmsPublicHelper->localized($course->description, $locale),
                    (int) $course->space_id,
                ),
                'image' => $course->image,
                'videoUrl' => $course->video_url,
                'price' => (float) $course->price,
                'salePrice' => $course->sale_price === null ? null : (float) $course->sale_price,
                'currency' => (string) $course->currency,
                'locked' => $locked,
                'canEdit' => $this->coreServices->acl()->hasGlobalPermission(Permissions::EDIT, $space->id),
            ],
            'topics' => $topics,
            'progress' => $progress,
            'modifiedAny' => $sidebar['modifiedAny'],
        ];
    }

    /**
     * Données de la page leçon.
     *
     * Mêmes règles que la fiche cours : langue servie, cours publié dans ce
     * Space, rôles de topic et de leçon, course payant non acheté limité aux
     * leçons `free`. Une leçon dont les prérequis ne sont pas acceptés affiche
     * le portail d'acceptation à la place du contenu.
     *
     * @throws NotFoundException
     * @return array{redirect:?string,title:string,breadcrumb:?Breadcrumb,course:array,lesson:array,
     *               acceptance:?array,topics:list<array>,previous:?array,next:?array,progress:?array,canEdit:bool}
     */
    public function lessonPage(string $locale, int $lessonId, ?string $slug): array
    {
        $lesson = $this->accessibleLesson($lessonId, $locale);

        $canonicalUrl = $this->lmsPublicHelper->lessonUrl($locale, (int) $lesson->id, (string) $lesson->slug);
        if ($slug !== $lesson->slug) {
            return [
                'redirect' => $canonicalUrl,
                'title' => '',
                'breadcrumb' => null,
                'course' => [],
                'lesson' => [],
                'acceptance' => null,
                'topics' => [],
                'previous' => null,
                'next' => null,
                'progress' => null,
                'modifiedAny' => false,
                'canEdit' => false,
            ];
        }

        $space = $this->coreServices->spaces()->getCurrentSpace();
        $title = $this->lmsPublicHelper->localized($lesson->title, $locale);
        $userId = (int) ($this->session->getUserId() ?? 0);

        $sidebar = $this->sidebar(
            (int) $lesson->course_id,
            (int) $lesson->owner_space_id,
            $locale,
            $this->paymentLocked($lesson, (int) $space->id),
            (int) $lesson->id,
        );
        [$previous, $next] = $this->neighbours($sidebar['topics'], (int) $lesson->id);

        return [
            'redirect' => null,
            'title' => $title,
            'breadcrumb' => $this->lessonBreadcrumb($lesson, $space->id, $locale, $title),
            'course' => [
                'id' => (int) $lesson->course_id,
                'title' => $this->lmsPublicHelper->localized($lesson->course_title, $locale),
                'url' => $this->lmsPublicHelper->courseUrl(
                    $locale,
                    (int) $lesson->course_id,
                    (string) $lesson->course_slug,
                ),
            ],
            'pageUrl' => $canonicalUrl,
            'loggedIn' => $userId > 0,
            'lesson' => [
                'id' => (int) $lesson->id,
                'url' => $canonicalUrl,
                'title' => $title,
                'content' => $this->renderShortCodes(
                    $this->renderLessonContent($lesson, (int) $space->id, $locale),
                    (int) $lesson->owner_space_id,
                ),
                'videoUrl' => $this->videoUrl($lesson->video_url),
                'state' => $this->lessonState($lesson, $userId),
            ],
            'acceptance' => $this->acceptancePortal($lesson, $locale, $userId),
            'topics' => $sidebar['topics'],
            'modifiedAny' => $sidebar['modifiedAny'],
            'previous' => $previous,
            'next' => $next,
            'progress' => $this->lmsPublicHelper->progressForCourses([(int) $lesson->course_id])[(int) $lesson->course_id] ?? null,
            'canEdit' => $this->coreServices->acl()->hasGlobalPermission(Permissions::EDIT, $space->id),
        ];
    }

    protected function renderLessonContent(object $lesson, int $spaceId, string $locale): string
    {
        return $this->lmsLessonFormatter->format($lesson, $spaceId, $locale);
    }

    /**
     * Leçon vérifiée pour une écriture (validation, acceptation).
     *
     * Aucune langue n'est exigée : une route technique n'a pas de préfixe.
     * Toute leçon invisible ou inaccessible répond 404.
     *
     * @throws NotFoundException
     */
    public function accessibleLesson(int $lessonId, ?string $locale = null): object
    {
        $space = $this->coreServices->spaces()->getCurrentSpace();

        if ($locale !== null) {
            $activeLocale = $this->coreServices->languages()->locale();
            if ($activeLocale === null || $locale !== $activeLocale) {
                throw new NotFoundException();
            }
        }

        $lesson = $this->lmsPublicHelper->publishedLesson($lessonId, $space->id);
        if ($lesson === null) {
            throw new NotFoundException();
        }

        $ownerSpaceId = (int) $lesson->owner_space_id;

        // Un topic ou une leçon réservé à un rôle non détenu reste invisible.
        if (!$this->holdsRole($lesson->topic_role_id, $ownerSpaceId)
            || !$this->holdsRole($lesson->lesson_role_id, $ownerSpaceId)) {
            throw new NotFoundException();
        }

        $course = (object) [
            'id' => (int) $lesson->course_id,
            'price' => $lesson->price,
            'access_role_id' => $lesson->publication_role_id,
        ];
        $access = $this->lmsPublicHelper->accessFor(
            $course,
            (object) ['access_role_id' => $lesson->publication_role_id],
            $space->id,
        );

        $reason = $access['reason'] ?? null;

        if ($reason === 'role') {
            throw new NotFoundException();
        }

        // Cours payant non acheté : seules les leçons gratuites sont lisibles.
        if ($reason === 'payment' && $lesson->lesson_type !== 'free') {
            throw new NotFoundException();
        }

        // Le contenu Markdown est converti en HTML à l'enregistrement ; les
        // deux formats partagent donc le même rendu public.
        if (!in_array($lesson->content_type, ['rich_text', 'markdown'], true) || !$this->hasContent($lesson->content)) {
            throw new NotFoundException();
        }

        return $lesson;
    }

    /**
     * Portail d'acceptation quand des prérequis ne sont pas acceptés.
     *
     * @return array{missing:list<array{id:int,title:string}>,loggedIn:bool}|null
     */
    private function acceptancePortal(object $lesson, string $locale, int $userId): ?array
    {
        $required = $this->lmsPublicHelper->decodeIdList($lesson->required_lesson_ids);
        if ($required === []) {
            return null;
        }

        $accepted = $this->lmsPublicHelper->acceptancesForLessons($userId, $required);
        $missing = array_values(array_filter(
            $required,
            static fn (int $id): bool => !isset($accepted[$id]),
        ));

        if ($missing === []) {
            return null;
        }

        $space = $this->coreServices->spaces()->getCurrentSpace();
        $templates = $this->lmsPublicHelper->acceptanceTemplates(
            isset($lesson->category_id) ? (int) $lesson->category_id : null,
            (int) $space->id,
            $locale,
        );
        $titles = $this->lmsPublicHelper->lessonTitles($missing);
        $links = $this->lmsPublicHelper->acceptanceLessons($missing, (int) $space->id, $locale);
        $user = $this->coreServices->users()->getUser();
        $userName = trim(trim((string) ($user->first_name ?? '')) . ' ' . trim((string) ($user->last_name ?? '')));
        $userEmail = (string) ($user->email ?? '');
        $userReplacements = [
            '%user_name%' => HtmlTools::escape($userName),
            '%user_email%' => HtmlTools::escape($userEmail),
            '%user_id%' => (string) ($user->id ?? ''),
            '%user_username%' => HtmlTools::escape($userEmail),
        ];

        $labels = [];
        $lessonLinks = [];
        foreach ($missing as $id) {
            $title = $links[$id]['title'] ?? (isset($titles[$id]) ? $this->lmsPublicHelper->localized($titles[$id], $locale) : '');
            $url = $links[$id]['url'] ?? '';
            $courseTitle = $links[$id]['courseTitle'] ?? '';
            $labels[] = [
                'id' => $id,
                'title' => $title,
                'url' => $url,
            ];
            $line = strtr($templates['lessonTemplate'], [
                '%title%' => HtmlTools::escape($title),
                '%url%' => HtmlTools::escape($url),
                '%course_title%' => HtmlTools::escape($courseTitle),
            ]);
            $lessonLinks[] = '<li>' . strtr($line, $userReplacements) . '</li>';
        }

        $message = str_replace(
            '%acceptance_lessons%',
            '<ul>' . implode('', $lessonLinks) . '</ul>',
            $templates['message'],
        );
        $message = strtr($message, $userReplacements);

        return [
            'missing' => $labels,
            'loggedIn' => $userId > 0,
            'messageHtml' => $message,
        ];
    }

    /**
     * Barre latérale commune au cours et à la leçon.
     *
     * Chaque leçon visible porte son URL, son état de progression, le drapeau
     * « courante » et l'état « modifiée depuis la validation ». Le drapeau
     * global alimente le message d'avertissement de la barre latérale.
     *
     * @return array{topics:list<array>,modifiedAny:bool}
     */
    private function sidebar(
        int $courseId,
        int $ownerSpaceId,
        string $locale,
        bool $locked,
        ?int $currentLessonId,
    ): array {
        $groups = $this->programme($courseId, $ownerSpaceId, $locale, $locked);

        $lessonIds = [];
        foreach ($groups as $group) {
            foreach ($group['lessons'] as $item) {
                $lessonIds[] = $item['id'];
            }
        }

        $statuses = $this->lmsPublicHelper->progressStatuses($lessonIds);
        $topics = [];
        $modifiedAny = false;

        foreach ($groups as $group) {
            $items = [];
            foreach ($group['lessons'] as $item) {
                $status = $statuses[$item['id']] ?? null;
                $validated = $status !== null && in_array($status['status'], [1, 2], true);
                $modified = $validated && $status['completedAt'] !== null
                    && $this->isModifiedSince($status['completedAt'], $item['modified']);

                $modifiedAny = $modifiedAny || $modified;

                $items[] = [
                    'id' => $item['id'],
                    'title' => $item['title'],
                    'url' => $item['url'],
                    'locked' => $item['locked'],
                    'current' => $currentLessonId !== null && $item['id'] === $currentLessonId,
                    'validated' => $validated,
                    'modified' => $modified,
                ];
            }

            $topics[] = ['id' => $group['id'], 'title' => $group['title'], 'lessons' => $items];
        }

        return ['topics' => $topics, 'modifiedAny' => $modifiedAny];
    }

    /** La leçon a-t-elle changé depuis la validation ? */
    private function isModifiedSince(?string $completedAt, ?string $lessonModified): bool
    {
        if ($completedAt === null || $lessonModified === null || $lessonModified === '') {
            return false;
        }

        return strtotime($lessonModified) > strtotime($completedAt);
    }

    /**
     * Leçons précédente et suivante parmi celles que le visiteur voit.
     *
     * @param list<array{lessons:list<array>}> $topics
     * @return array{0:?array,1:?array}
     */
    private function neighbours(array $topics, int $lessonId): array
    {
        $flat = [];
        foreach ($topics as $topic) {
            foreach ($topic['lessons'] as $item) {
                $flat[] = $item;
            }
        }

        $index = null;
        foreach ($flat as $position => $item) {
            if ($item['id'] === $lessonId) {
                $index = $position;
                break;
            }
        }

        if ($index === null) {
            return [null, null];
        }

        $pick = static fn (?array $item): ?array => $item === null
            ? null
            : ['id' => $item['id'], 'title' => $item['title'], 'url' => $item['url']];

        return [$pick($flat[$index - 1] ?? null), $pick($flat[$index + 1] ?? null)];
    }

    /** État de la leçon courante pour ce compte. */
    private function lessonState(object $lesson, int $userId): array
    {
        $progress = $this->lmsPublicHelper->progressForLesson($userId, (int) $lesson->id);
        $validated = $progress !== null && in_array((int) $progress->status, [1, 2], true);

        return [
            'validated' => $validated,
            'modified' => $validated
                && $this->isModifiedSince(
                    $progress->completed_at === null ? null : (string) $progress->completed_at,
                    (string) $lesson->modified,
                ),
            'loggedIn' => $userId > 0,
        ];
    }

    /**
     * Le contenu porte-t-il au moins une traduction non vide ?
     *
     * La projection par langue se fait au rendu ; ce contrôle est indépendant
     * de la langue demandée.
     */
    private function hasContent(mixed $value): bool
    {
        if (!is_string($value) && !$value instanceof \stdClass) {
            return false;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return trim($value) !== '';
            }

            if (is_string($decoded)) {
                return trim($decoded) !== '';
            }

            if (!is_array($decoded)) {
                return false;
            }

            $value = $decoded;
        }

        $texts = is_array($value) ? $value : get_object_vars($value);

        foreach ($texts as $text) {
            if (is_string($text) && trim($text) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Les textes riches LMS utilisent les mêmes shortcodes que l'éditeur de
     * page. Le contenu est déjà purifié à l'enregistrement ; le résultat du
     * remplacement n'est jamais stocké.
     */
    private function renderShortCodes(string $html, int $spaceId): string
    {
        return str_contains($html, '[[')
            ? $this->coreServices->shortcodes()->applyShortCodes($html, $spaceId)
            : $html;
    }

    /** Cours payant non acheté par le visiteur courant. */
    private function paymentLocked(object $lesson, int $spaceId): bool
    {
        $course = (object) [
            'id' => (int) $lesson->course_id,
            'price' => $lesson->price,
            'access_role_id' => $lesson->publication_role_id,
        ];

        $access = $this->lmsPublicHelper->accessFor(
            $course,
            (object) ['access_role_id' => $lesson->publication_role_id],
            $spaceId,
        );

        return ($access['reason'] ?? null) === 'payment';
    }

    /** Une vidéo de leçon n'est rendue que par une URL web explicite. */
    private function videoUrl(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^https?:\/\//i', $value) === 1 ? $value : null;
    }

    /**
     * Fil d'Ariane d'une leçon : racine, cours, topic puis leçon.
     */
    private function lessonBreadcrumb(object $lesson, int $spaceId, string $locale, string $lessonTitle): ?Breadcrumb
    {
        $config = $this->lmsPublicHelper->breadcrumbConfig((int) $lesson->category_id);
        if ($config === null) {
            return null;
        }

        $rootUrl = $this->coreServices->menus()->getPublicUrlFromMenuItem($config['menuItemId'], $spaceId, $locale);
        if ($rootUrl === null) {
            return null;
        }

        [$menu, $item] = $this->coreServices->menus()->getMenuItemAndMenu($config['menuItemId']);
        $rootLabel = $menu !== null && $item !== null ? (string) $item->title : '';
        if (trim($rootLabel) === '') {
            return null;
        }

        $items = [new BreadcrumbItem($rootLabel, $rootUrl)];

        if ($config['showCourse']) {
            $courseTitle = $this->lmsPublicHelper->localized($lesson->course_title, $locale);
            if ($courseTitle !== '') {
                $items[] = new BreadcrumbItem(
                    $courseTitle,
                    $this->lmsPublicHelper->courseUrl($locale, (int) $lesson->course_id, (string) $lesson->course_slug),
                );
            }
        }

        if ($config['showTopic']) {
            $topicTitle = $this->lmsPublicHelper->localized($lesson->topic_title, $locale);
            if ($topicTitle !== '') {
                $items[] = new BreadcrumbItem($topicTitle);
            }
        }

        if ($config['showLesson'] && $lessonTitle !== '') {
            $items[] = new BreadcrumbItem($lessonTitle);
        }

        return new Breadcrumb($items);
    }

    /**
     * Topics et leçons du cours visibles pour le visiteur.
     *
     * Un topic ou une leçon réservé à un rôle non détenu est masqué : le
     * programme ne signale pas son existence. Les rôles sont vérifiés dans le
     * Space propriétaire du cours, celui où ils ont été choisis.
     *
     * @return list<array{id:int,title:string,lessons:list<array{id:int,slug:string,url:string,title:string,locked:bool,hasVideo:bool,modified:string}>}>
     */
    private function programme(int $courseId, int $ownerSpaceId, string $locale, bool $locked): array
    {
        $topics = [];

        foreach ($this->lmsPublicHelper->programme($courseId) as $group) {
            if (!$this->holdsRole($group['topic']->access_role_id ?? null, $ownerSpaceId)) {
                continue;
            }

            $lessons = [];

            foreach ($group['lessons'] as $lesson) {
                if (!$this->holdsRole($lesson->access_role_id ?? null, $ownerSpaceId)) {
                    continue;
                }

                // Une leçon sans contenu répond 404 : elle ne doit pas figurer au programme.
                if (!($lesson->has_content ?? true)) {
                    continue;
                }

                // Un cours gratuit ouvre toutes ses leçons : la distinction ne sert qu'au paiement.
                $lessonLocked = $locked && $lesson->lesson_type === 'paid';

                $lessons[] = [
                    'id' => (int) $lesson->id,
                    'slug' => (string) $lesson->slug,
                    'url' => $this->lmsPublicHelper->lessonUrl($locale, (int) $lesson->id, (string) $lesson->slug),
                    'title' => $this->lmsPublicHelper->localized($lesson->title, $locale),
                    'locked' => $lessonLocked,
                    'hasVideo' => $lesson->video_url !== null && $lesson->video_url !== '',
                    'modified' => (string) ($lesson->modified ?? ''),
                ];
            }

            if ($lessons === []) {
                continue;
            }

            $topics[] = [
                'id' => (int) $group['topic']->id,
                'title' => $this->lmsPublicHelper->localized($group['topic']->title, $locale),
                'lessons' => $lessons,
            ];
        }

        return $topics;
    }

    /** Le visiteur détient-il ce rôle facultatif dans le Space propriétaire ? */
    private function holdsRole(mixed $roleId, int $spaceId): bool
    {
        if ($roleId === null) {
            return true;
        }

        return $this->coreServices->acl()->hasGlobalRole((int) $roleId, $spaceId);
    }

    /**
     * Fil d'Ariane LMS (chantier § 5.4).
     *
     * La racine est l'entrée de menu configurée sur la catégorie racine. Sans
     * entrée de menu lisible dans cette langue, aucun fil n'est transmis.
     */
    private function breadcrumb(object $course, int $spaceId, string $locale, string $courseTitle): ?Breadcrumb
    {
        $config = $this->lmsPublicHelper->breadcrumbConfig((int) $course->category_id);
        if ($config === null) {
            return null;
        }

        $rootUrl = $this->coreServices->menus()->getPublicUrlFromMenuItem($config['menuItemId'], $spaceId, $locale);
        if ($rootUrl === null) {
            return null;
        }

        [$menu, $item] = $this->coreServices->menus()->getMenuItemAndMenu($config['menuItemId']);
        $rootLabel = $menu !== null && $item !== null ? (string) $item->title : '';
        if (trim($rootLabel) === '') {
            return null;
        }

        $items = [new BreadcrumbItem($rootLabel, $rootUrl)];

        if ($config['showCourse'] && $courseTitle !== '') {
            $items[] = new BreadcrumbItem($courseTitle);
        }

        return new Breadcrumb($items);
    }
}
