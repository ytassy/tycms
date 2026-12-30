<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Helpers;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\Traits\TraitCoreSharedHelpers;
use YTassy\Tycms\CoreExts\Core\Helper\TraitCoreAdditionalHelpers;
use YTassy\Tycms\WF\BaseHelper;

/**
 * Lectures publiques du LMS : cours publiés d'un Space, programme et accès.
 *
 * Ces lectures renvoient des lignes brutes : la projection localisée et le
 * rendu appartiennent aux appelants. Elles ne filtrent jamais le Space
 * demandé, qui vient toujours du Space réel de la requête.
 */
class LmsPublicHelper extends BaseHelper
{
    use TraitCoreSharedHelpers;
    use TraitCoreAdditionalHelpers;

    /** Nombre maximal de cours lus pour une liste : garde le tri en PHP borné. */
    public const MAX_COURSES = 500;

    private const DEFAULT_ACCEPTANCE_MESSAGE = '<p>Bonjour %user_name%,</p>'
        . '<p>Pour pouvoir accéder à cette leçon vous devez d’abord vous rendre sur ce(s) document(s):</p>'
        . '%acceptance_lessons%'
        . '<p>Veuillez cliquez sur le(s) lien(s) ci-dessus. Une fois que vous aurez accepté '
        . 'ce(s) document(s) vous pourrez revenir ici !</p>'
        . '<p>C’est très rapide, merci pour votre compréhension !</p>';

    private const DEFAULT_ACCEPTANCE_LESSON_TEMPLATE = '%title% : <a href="%url%">cliquez ici pour accéder</a>';

    /**
     * Cours publié et publié dans ce Space, avec sa catégorie de publication.
     * Une catégorie dépubliée retire le cours de la vue publique.
     */
    public function publishedCourse(int $courseId, int $spaceId): ?object
    {
        return $this->db->selectOneOrNull(
            'SELECT c.id, c.space_id, c.title, c.slug, c.short_description, c.description,
                    c.image, c.video_url, c.price, c.sale_price, c.currency,
                    c.featured, c.ordering,
                    p.category_id, p.access_role_id
               FROM lms_courses c
               JOIN lms_course_publications p ON p.course_id = c.id AND p.space_id = %
               JOIN lms_categories cat ON cat.id = p.category_id AND cat.published = 1
              WHERE c.id = % AND c.published = 1
              LIMIT 1',
            [$spaceId, $courseId],
        );
    }

    /**
     * Leçon publique : leçon, topic, cours et publication du Space courant.
     *
     * La leçon et son topic doivent être publiés, ainsi que le cours et sa
     * catégorie de publication. Les rôles restent vérifiés par le WF.
     */
    public function publishedLesson(int $lessonId, int $spaceId): ?object
    {
        $lesson = $this->db->selectOneOrNull(
            'SELECT l.id, l.course_id, l.topic_id, l.title, l.slug, l.content_type, l.content,
                    l.video_url, l.lesson_type, l.access_role_id AS lesson_role_id,
                    l.required_lesson_ids, l.ordering, l.modified, l.legacy_id, l.in_all_lessons,
                    t.title AS topic_title, t.access_role_id AS topic_role_id,
                    c.title AS course_title, c.slug AS course_slug, c.price, c.space_id AS owner_space_id,
                    c.required_lesson_ids AS course_required_lesson_ids,
                    p.access_role_id AS publication_role_id, p.category_id
               FROM lms_lessons l
               JOIN lms_topics t ON t.id = l.topic_id AND t.published = 1
               JOIN lms_courses c ON c.id = l.course_id AND c.published = 1
               JOIN lms_course_publications p ON p.course_id = c.id AND p.space_id = %
               JOIN lms_categories cat ON cat.id = p.category_id AND cat.published = 1
              WHERE l.id = % AND l.published = 1
              LIMIT 1',
            [$spaceId, $lessonId],
        );

        if ($lesson === null) {
            return null;
        }

        // Les prérequis du cours s'ajoutent à ceux de la leçon, comme dans
        // l'ancien composant. La leçon courante ne se requiert jamais elle-même.
        $required = [];
        foreach ([$lesson->course_required_lesson_ids ?? null, $lesson->required_lesson_ids ?? null] as $value) {
            foreach ($this->decodeIdList($value) as $requiredId) {
                if ($requiredId !== (int) $lesson->id) {
                    $required[$requiredId] = true;
                }
            }
        }
        $lesson->required_lesson_ids = $required === [] ? null : json_encode(array_keys($required), JSON_THROW_ON_ERROR);
        unset($lesson->course_required_lesson_ids);

        return $lesson;
    }

    /**
     * Acceptations déjà posées par ce compte pour ces leçons.
     *
     * @param list<int> $lessonIds
     * @return array<int,object> ligne d'acceptation indexée par leçon
     */
    public function acceptancesForLessons(int $userId, array $lessonIds): array
    {
        $lessonIds = array_values(array_unique(array_filter(array_map('intval', $lessonIds))));
        if ($userId === 0 || $lessonIds === []) {
            return [];
        }

        $rows = $this->db->select(
            'SELECT lesson_id, accepted_at, content_hash
               FROM lms_lesson_acceptances
              WHERE user_id = % AND lesson_id IN (' . implode(',', $lessonIds) . ')',
            [$userId],
        );

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->lesson_id] = $row;
        }

        return $result;
    }

    /**
     * États de progression d'une liste de leçons.
     *
     * @param list<int> $lessonIds
     * @return array<int,array{status:int,completedAt:?string}> indexé par leçon
     */
    public function progressStatuses(array $lessonIds): array
    {
        $userId = (int) ($this->session->getUserId() ?? 0);
        $lessonIds = array_values(array_unique(array_filter(array_map('intval', $lessonIds))));
        if ($userId === 0 || $lessonIds === []) {
            return [];
        }

        $rows = $this->db->select(
            'SELECT lesson_id, status, completed_at
               FROM lms_lesson_progress
              WHERE user_id = % AND lesson_id IN (' . implode(',', $lessonIds) . ')',
            [$userId],
        );

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->lesson_id] = [
                'status' => (int) $row->status,
                'completedAt' => $row->completed_at === null ? null : (string) $row->completed_at,
            ];
        }

        return $result;
    }

    /** Progression de ce compte pour une leçon. */
    public function progressForLesson(int $userId, int $lessonId): ?object
    {
        if ($userId === 0) {
            return null;
        }

        return $this->db->selectOneOrNull(
            'SELECT status, completed_at, updated FROM lms_lesson_progress WHERE user_id = % AND lesson_id = %',
            [$userId, $lessonId],
        );
    }

    /**
     * Contenu brut des leçons demandées, pour l'empreinte d'acceptation.
     *
     * @param list<int> $lessonIds
     * @return array<int,string> contenu JSON indexé par leçon
     */
    public function lessonContents(array $lessonIds): array
    {
        $lessonIds = array_values(array_unique(array_filter(array_map('intval', $lessonIds))));
        if ($lessonIds === []) {
            return [];
        }

        $rows = $this->db->select(
            'SELECT id, content FROM lms_lessons WHERE id IN (' . implode(',', $lessonIds) . ')',
            [],
        );

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->id] = (string) ($row->content ?? '');
        }

        return $result;
    }

    /**
     * Titres des leçons demandées, pour le portail d'acceptation.
     *
     * @param list<int> $lessonIds
     * @return array<int,mixed> titre localisé brut indexé par leçon
     */
    public function lessonTitles(array $lessonIds): array
    {
        $lessonIds = array_values(array_unique(array_filter(array_map('intval', $lessonIds))));
        if ($lessonIds === []) {
            return [];
        }

        $rows = $this->db->select(
            'SELECT id, title FROM lms_lessons WHERE id IN (' . implode(',', $lessonIds) . ')',
            [],
        );

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->id] = $row->title;
        }

        return $result;
    }

    /**
     * Titres localisés, URL et cours des prérequis manquants.
     *
     * Un prérequis doit être publié dans le Space courant pour disposer d'une
     * URL publique ; les autres restent listés par le titre fourni par
     * `lessonTitles()`.
     *
     * @param list<int> $lessonIds
     * @return array<int,array{id:int,title:string,url:string,courseTitle:string}>
     */
    public function acceptanceLessons(array $lessonIds, int $spaceId, string $locale): array
    {
        $lessonIds = array_values(array_unique(array_filter(array_map('intval', $lessonIds))));
        if ($lessonIds === []) {
            return [];
        }

        $rows = $this->db->select(
            'SELECT l.id, l.title, l.slug, c.title AS course_title
               FROM lms_lessons l
               JOIN lms_topics t ON t.id = l.topic_id AND t.published = 1
               JOIN lms_courses c ON c.id = l.course_id AND c.published = 1
               JOIN lms_course_publications p ON p.course_id = c.id AND p.space_id = %
               JOIN lms_categories cat ON cat.id = p.category_id AND cat.published = 1
              WHERE l.id IN (' . implode(',', $lessonIds) . ') AND l.published = 1',
            [$spaceId],
        );

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->id] = [
                'id' => (int) $row->id,
                'title' => $this->localized($row->title, $locale),
                'url' => $this->lessonUrl($locale, (int) $row->id, (string) $row->slug),
                'courseTitle' => $this->localized($row->course_title, $locale),
            ];
        }

        return $result;
    }

    /**
     * Modèles du portail d'acceptation pour une catégorie de publication.
     *
     * Résolution : catégorie, catégorie parente, réglage LMS du Space, défaut
     * intégré. Les champs de catégorie sont localisés ; le réglage du Space
     * reste une valeur commune.
     *
     * @return array{message:string,lessonTemplate:string}
     */
    public function acceptanceTemplates(?int $categoryId, int $spaceId, string $locale): array
    {
        $message = '';
        $lessonTemplate = '';
        $visited = [];

        while ($categoryId !== null && !isset($visited[$categoryId])) {
            $visited[$categoryId] = true;
            $category = $this->db->selectOneOrNull(
                'SELECT id, parent_id, acceptance_message, acceptance_lesson_template
                   FROM lms_categories
                  WHERE id = % AND space_id = %',
                [$categoryId, $spaceId],
            );
            if ($category === null) {
                break;
            }

            if ($message === '') {
                $message = trim($this->localized($category->acceptance_message, $locale));
            }
            if ($lessonTemplate === '') {
                $lessonTemplate = trim($this->localized($category->acceptance_lesson_template, $locale));
            }
            $categoryId = $category->parent_id === null ? null : (int) $category->parent_id;
        }

        if ($message === '' || $lessonTemplate === '') {
            $config = $this->coreExtensionsHelper->getExtensionsConfForSpaces([$spaceId])['plg_lms'][$spaceId] ?? null;
            $params = is_object($config) ? (array) ($config->params ?? []) : [];
            if ($message === '') {
                $message = trim((string) ($params['acceptance_message'] ?? ''));
            }
            if ($lessonTemplate === '') {
                $lessonTemplate = trim((string) ($params['acceptance_lesson_template'] ?? ''));
            }
        }

        return [
            'message' => $message !== '' ? $message : self::DEFAULT_ACCEPTANCE_MESSAGE,
            'lessonTemplate' => $lessonTemplate !== '' ? $lessonTemplate : self::DEFAULT_ACCEPTANCE_LESSON_TEMPLATE,
        ];
    }

    /**
     * Première leçon lisible de chaque cours.
     *
     * Sert au réglage « rediriger vers la première leçon » : la carte du cours
     * ouvre directement la première leçon que le visiteur peut lire. Une seule
     * requête pour toute la page ; les rôles et le contenu sont vérifiés ici.
     *
     * @param list<int> $courseIds
     * @return array<int,array{id:int,slug:string,title:string}> indexé par cours
     */
    public function firstLessons(array $courseIds, string $locale): array
    {
        $courseIds = array_values(array_unique(array_filter(array_map('intval', $courseIds))));
        if ($courseIds === []) {
            return [];
        }

        $rows = $this->db->select(
            'SELECT l.id, l.course_id, l.slug, l.title, l.access_role_id, l.content,
                    t.access_role_id AS topic_role_id, c.space_id AS owner_space_id
               FROM lms_lessons l
               JOIN lms_topics t ON t.id = l.topic_id AND t.published = 1
               JOIN lms_courses c ON c.id = l.course_id
              WHERE l.published = 1 AND l.course_id IN (' . implode(',', $courseIds) . ')
              ORDER BY l.course_id, t.ordering, t.id, l.ordering, l.id',
            [],
        );

        $result = [];
        foreach ($rows as $row) {
            $courseId = (int) $row->course_id;
            if (isset($result[$courseId])) {
                continue;
            }

            if (!$this->holdsRoles([$row->topic_role_id, $row->access_role_id], (int) $row->owner_space_id)) {
                continue;
            }

            // Une leçon sans contenu répond 404 : elle n'est pas une destination.
            // `localized()` accepte aussi une chaîne JSON simple, utilisée pour
            // les contenus communs à toutes les langues.
            if (trim($this->localized($row->content, $locale)) === '') {
                continue;
            }

            $result[$courseId] = [
                'id' => (int) $row->id,
                'slug' => (string) $row->slug,
                'title' => $this->localized($row->title, $locale),
            ];
        }

        return $result;
    }

    /** URL canonique d'une page leçon, alignée sur la route `lms_public_lesson`. */
    public function lessonUrl(string $locale, int $lessonId, string $slug): string
    {
        $base = '/' . rawurlencode($locale) . '/lms/lesson/' . $lessonId;

        // Sans slug connu, la route canonique redirige une seule fois en 301.
        return $slug === '' ? $base : $base . '/' . rawurlencode($slug);
    }

    /**
     * Programme public d'un cours : topics publiés puis leçons publiées,
     * dans l'ordre de l'administration.
     *
     * @return list<array{topic:object,lessons:list<object>}>
     */
    public function programme(int $courseId): array
    {
        $rows = $this->db->select(
            'SELECT t.id AS topic_id, t.title AS topic_title, t.access_role_id AS topic_role_id,
                    l.id AS lesson_id, l.title AS lesson_title, l.slug AS lesson_slug,
                    l.access_role_id AS lesson_role_id,
                    l.lesson_type, l.required_lesson_ids, l.content_type, l.video_url, l.modified,
                    l.legacy_id, l.in_all_lessons,
                    (l.content IS NOT NULL AND JSON_LENGTH(l.content) > 0) AS has_content,
                    (LOCATE(\'[ALL_LESSONS\', l.content) > 0) AS has_all_lessons
               FROM lms_topics t
               LEFT JOIN lms_lessons l ON l.topic_id = t.id AND l.published = 1
              WHERE t.course_id = % AND t.published = 1
              ORDER BY t.ordering, t.id, l.ordering, l.id',
            [$courseId],
        );

        return $this->groupProgramme($rows);
    }

    /**
     * Cours publiés visibles dans ce Space.
     *
     * Les options reprennent celles de l'ancien addon Joomla : catégories,
     * sous-catégories, vedette, accès, trois critères d'ordre successifs.
     * Le tri est fait en PHP sur le titre localisé ; la lecture reste bornée
     * par MAX_COURSES pour un catalogue de CMS.
     *
     * @param array{categoryIds?:list<int>,includeSubCategories?:bool,featured?:bool,
     *              orderings?:list<string>,accessibleOnly?:bool,perPage?:int,page?:int,
     *              locale?:string} $options
     * @return array{items:list<array{course:object,access:array{accessible:bool,reason:?string},progress:?array}>,total:int,page:int,pages:int}
     */
    public function coursesForSpace(int $spaceId, array $options = []): array
    {
        $locale = (string) ($options['locale'] ?? 'fr');
        $categoryIds = $this->categoryScope(
            (int) $spaceId,
            $options['categoryIds'] ?? [],
            (bool) ($options['includeSubCategories'] ?? true),
        );

        $where = "p.space_id = % AND c.published = 1 AND cat.published = 1";
        $params = [$spaceId];

        if ($categoryIds !== null) {
            // Identifiants déjà convertis en entiers : aucune valeur textuelle n'entre dans le SQL.
            $where .= ' AND p.category_id IN (' . implode(',', $categoryIds) . ')';
        }

        if (($options['featured'] ?? false) === true) {
            $where .= ' AND c.featured = 1';
        }

        $rows = $this->db->select(
            "SELECT c.id, c.title, c.slug, c.short_description, c.image, c.price, c.sale_price,
                    c.currency, c.featured, c.ordering, p.category_id, p.access_role_id
               FROM lms_courses c
               JOIN lms_course_publications p ON p.course_id = c.id
               JOIN lms_categories cat ON cat.id = p.category_id
              WHERE {$where}
              ORDER BY c.ordering, c.id
              LIMIT " . self::MAX_COURSES,
            $params,
        );

        // L'accès dépend du compte courant : il est évalué avant le filtre et le tri.
        $items = [];
        foreach ($rows as $row) {
            $publication = (object) ['access_role_id' => $row->access_role_id];
            $access = $this->accessFor($row, $publication, (int) $spaceId);

            // Un cours réservé à un rôle non détenu répond 404 : il ne doit pas
            // apparaître dans la liste. Le cours payant non acheté reste listé.
            if ($access['reason'] === 'role') {
                continue;
            }

            if (($options['accessibleOnly'] ?? false) === true && !$access['accessible']) {
                continue;
            }

            $items[] = ['course' => $row, 'access' => $access];
        }

        $items = $this->sortCourses($items, $options['orderings'] ?? [], $locale);

        $perPage = max(1, min(100, (int) ($options['perPage'] ?? 12)));
        $total = count($items);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($pages, (int) ($options['page'] ?? 1)));
        $items = array_slice($items, ($page - 1) * $perPage, $perPage);

        $progress = $this->progressForCourses(array_map(
            static fn (array $item): int => (int) $item['course']->id,
            $items,
        ));

        foreach ($items as $index => $item) {
            $items[$index]['progress'] = $progress[(int) $item['course']->id] ?? null;
        }

        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * Configuration du fil d'Ariane portée par la catégorie racine.
     *
     * Une catégorie de niveau 2 hérite de sa racine. Sans référence de menu,
     * l'appelant n'affiche aucun fil.
     *
     * @return array{menuItemId:?int,showCourse:bool,showTopic:bool,showLesson:bool}|null
     */
    public function breadcrumbConfig(int $categoryId): ?array
    {
        $category = $this->db->selectOneOrNull(
            'SELECT id, parent_id FROM lms_categories WHERE id = %',
            [$categoryId],
        );

        if ($category === null) {
            return null;
        }

        // Deux niveaux au plus : une sous-catégorie remonte à sa racine.
        if ($category->parent_id !== null) {
            $category = $this->db->selectOneOrNull(
                'SELECT id, parent_id FROM lms_categories WHERE id = % AND parent_id IS NULL',
                [$category->parent_id],
            );

            if ($category === null) {
                return null;
            }
        }

        $root = $this->db->selectOneOrNull(
            'SELECT breadcrumb_menu_item_id, breadcrumb_show_course,
                    breadcrumb_show_topic, breadcrumb_show_lesson
               FROM lms_categories
              WHERE id = %',
            [$category->id],
        );

        if ($root === null || $root->breadcrumb_menu_item_id === null) {
            return null;
        }

        return [
            'menuItemId' => (int) $root->breadcrumb_menu_item_id,
            'showCourse' => (bool) $root->breadcrumb_show_course,
            'showTopic' => (bool) $root->breadcrumb_show_topic,
            'showLesson' => (bool) $root->breadcrumb_show_lesson,
        ];
    }

    /**
     * URL canonique d'une fiche cours.
     *
     * Les segments restent alignés sur la route `lms_public_course` du
     * contrôleur public ; un slug obsolète redirige vers cette forme.
     */
    public function courseUrl(string $locale, int $courseId, string $slug): string
    {
        return '/' . rawurlencode($locale) . '/lms/course/' . $courseId . '/' . rawurlencode($slug);
    }

    /**
     * Accès à un cours pour le visiteur courant.
     *
     * `publication` vaut `publication` pour une absence de publication :
     * l'appelant choisit alors de répondre 404. `role` et `payment` désignent
     * les deux verrous possibles ; seul `payment` laisse la fiche consultable.
     *
     * @return array{accessible:bool,reason:?string}
     */
    public function accessFor(object $course, ?object $publication, int $spaceId): array
    {
        if ($publication === null) {
            return ['accessible' => false, 'reason' => 'publication'];
        }

        // Un cours payant reste lisible ; ses leçons marquées payantes sont verrouillées.
        if ((float) $course->price > 0) {
            $userId = (int) ($this->session->getUserId() ?? 0);

            return $userId > 0 && $this->hasPaidOrder($userId, (int) $course->id)
                ? ['accessible' => true, 'reason' => null]
                : ['accessible' => false, 'reason' => 'payment'];
        }

        $roleId = $publication->access_role_id ?? null;
        if ($roleId === null) {
            return ['accessible' => true, 'reason' => null];
        }

        return $this->coreAclHelper->hasGlobalRole((int) $roleId, $spaceId)
            ? ['accessible' => true, 'reason' => null]
            : ['accessible' => false, 'reason' => 'role'];
    }

    /** Commande payée encore valable pour ce compte et ce cours. */
    public function hasPaidOrder(int $userId, int $courseId): bool
    {
        return $this->db->selectOneOrNull(
            "SELECT 1 AS granted
               FROM lms_orders
              WHERE user_id = % AND course_id = % AND status = 'paid'
                AND (access_until IS NULL OR access_until > UTC_TIMESTAMP())
              LIMIT 1",
            [$userId, $courseId],
        ) !== null;
    }

    /**
     * Progression des cours : leçons validées sur leçons publiées.
     *
     * Une leçon réservée à un rôle non détenu, ou rangée dans un tel topic,
     * ne compte ni au total ni dans les validations : le visiteur ne la voit
     * pas dans le programme. `status` 1 et 2 désignent une leçon validée, la
     * seconde étant à revoir.
     *
     * @param list<int> $courseIds
     * @return array<int,array{total:int,completed:int}>
     */
    public function progressForCourses(array $courseIds): array
    {
        $userId = (int) ($this->session->getUserId() ?? 0);
        $courseIds = array_values(array_unique(array_filter(array_map('intval', $courseIds))));
        if ($userId === 0 || $courseIds === []) {
            return [];
        }

        $rows = $this->db->select(
            'SELECT l.course_id, c.space_id AS owner_space_id, l.access_role_id AS lesson_role_id,
                    t.access_role_id AS topic_role_id, p.status
               FROM lms_lessons l
               JOIN lms_topics t ON t.id = l.topic_id AND t.published = 1
               JOIN lms_courses c ON c.id = l.course_id
               LEFT JOIN lms_lesson_progress p ON p.lesson_id = l.id AND p.user_id = %
              WHERE l.published = 1 AND l.course_id IN (' . implode(',', $courseIds) . ')',
            [$userId],
        );

        $result = [];
        foreach ($rows as $row) {
            $courseId = (int) $row->course_id;
            $ownerSpaceId = (int) $row->owner_space_id;

            if (!$this->holdsRoles([$row->topic_role_id, $row->lesson_role_id], $ownerSpaceId)) {
                continue;
            }

            $result[$courseId] ??= ['total' => 0, 'completed' => 0];
            $result[$courseId]['total']++;

            if (in_array((int) $row->status, [1, 2], true)) {
                $result[$courseId]['completed']++;
            }
        }

        return $result;
    }

    /** Le visiteur détient-il tous les rôles demandés dans ce Space ? */
    private function holdsRoles(array $roleIds, int $spaceId): bool
    {
        foreach ($roleIds as $roleId) {
            if ($roleId === null) {
                continue;
            }

            if (!$this->coreAclHelper->hasGlobalRole((int) $roleId, $spaceId)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Libellé localisé du contenu éditorial.
     *
     * Une traduction absente laisse le libellé vide dans les champs partagés ;
     * pour un titre de catalogue, on garde ici la première traduction
     * disponible afin de ne jamais publier un cours sans titre.
     */
    public function localized(mixed $value, string $locale): string
    {
        // En base, un champ localisé est stocké en JSON. Une chaîne qui n'en est
        // pas une reste une valeur commune à toutes les langues. Un JSON
        // scalaire `"texte"` est la forme normale d'un texte commun ; il doit
        // être décodé, pas renvoyé avec ses guillemets et ses échappements.
        if (is_string($value)) {
            $decoded = json_decode($value, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return $value;
            }

            if (is_string($decoded)) {
                return $decoded;
            }

            if (!is_array($decoded)) {
                return $value;
            }

            $value = $decoded;
        }

        $texts = match (true) {
            is_array($value) => $value,
            $value instanceof \stdClass => get_object_vars($value),
            default => [],
        };

        $selected = $texts[$locale] ?? null;
        if (is_string($selected) && trim($selected) !== '') {
            return $selected;
        }

        foreach ($texts as $text) {
            if (is_string($text) && trim($text) !== '') {
                return $text;
            }
        }

        return '';
    }

    /**
     * La comparaison de titres suit la langue affichée, sans dépendre de la
     * collation SQL de la colonne JSON.
     *
     * @return list<array>
     */
    private function sortCourses(array $items, array $orderings, string $locale): array
    {
        $criteria = array_values(array_filter(
            array_map('strval', $orderings),
            static fn (string $ordering): bool => in_array(
                $ordering,
                ['alphabetical', 'payable_then_free', 'free_then_payable', 'paid_then_unpaid'],
                true,
            ),
        ));

        if ($criteria === []) {
            return $items;
        }

        $userId = (int) ($this->session->getUserId() ?? 0);
        $paid = [];

        usort($items, function (array $a, array $b) use ($criteria, $locale, $userId, &$paid): int {
            foreach ($criteria as $criterion) {
                $left = $this->sortValue($a['course'], $criterion, $locale, $userId, $paid);
                $right = $this->sortValue($b['course'], $criterion, $locale, $userId, $paid);

                $comparison = $left <=> $right;
                if ($comparison !== 0) {
                    return $comparison;
                }
            }

            // Départage stable sur l'ordre d'administration puis sur l'identifiant.
            return [((int) $a['course']->ordering), (int) $a['course']->id]
                <=> [((int) $b['course']->ordering), (int) $b['course']->id];
        });

        return $items;
    }

    private function sortValue(object $course, string $criterion, string $locale, int $userId, array &$paid): string|int
    {
        $price = (float) $course->price;

        return match ($criterion) {
            'alphabetical' => mb_strtolower($this->localized($course->title ?? '', $locale)),
            'payable_then_free' => $price > 0 ? 0 : 1,
            'free_then_payable' => $price > 0 ? 1 : 0,
            'paid_then_unpaid' => $this->isPaid($course, $userId, $paid) ? 0 : 1,
            default => 0,
        };
    }

    private function isPaid(object $course, int $userId, array &$cache): bool
    {
        $courseId = (int) $course->id;

        return $cache[$courseId] ??= $userId > 0 && $this->hasPaidOrder($userId, $courseId);
    }

    /**
     * Catégories retenues pour la liste, limitées au Space demandé.
     * Une catégorie racine inclut ses enfants quand l'option l'autorise ;
     * une catégorie enfant ne remonte jamais à sa racine.
     *
     * @param list<mixed> $selected
     * @return list<int>|null null quand aucune restriction n'est demandée
     */
    private function categoryScope(int $spaceId, array $selected, bool $includeChildren): ?array
    {
        $selected = array_values(array_unique(array_map('intval', $selected)));
        if ($selected === []) {
            return null;
        }

        $ids = [];
        foreach ($selected as $categoryId) {
            if ($categoryId <= 0) {
                continue;
            }

            $category = $this->db->selectOneOrNull(
                'SELECT id, parent_id FROM lms_categories WHERE id = % AND space_id = %',
                [$categoryId, $spaceId],
            );

            if ($category === null) {
                continue;
            }

            $ids[] = (int) $category->id;

            if ($includeChildren && $category->parent_id === null) {
                $children = $this->db->select(
                    'SELECT id FROM lms_categories WHERE parent_id = % AND space_id = %',
                    [$category->id, $spaceId],
                );
                foreach ($children as $child) {
                    $ids[] = (int) $child->id;
                }
            }
        }

        // Une sélection entièrement invalide ne doit pas élargir la liste à tout le catalogue.
        return array_values(array_unique($ids)) ?: [-1];
    }

    /** @return list<array{topic:object,lessons:list<object>}> */
    private function groupProgramme(array $rows): array
    {
        $topics = [];
        foreach ($rows as $row) {
            $topicId = (int) $row->topic_id;
            $topics[$topicId] ??= [
                'topic' => (object) [
                    'id' => $topicId,
                    'title' => $row->topic_title,
                    'access_role_id' => $row->topic_role_id === null ? null : (int) $row->topic_role_id,
                ],
                'lessons' => [],
            ];

            if ($row->lesson_id !== null) {
                $topics[$topicId]['lessons'][] = (object) [
                    'id' => (int) $row->lesson_id,
                    'title' => $row->lesson_title,
                    'slug' => $row->lesson_slug,
                    'lesson_type' => $row->lesson_type,
                    'access_role_id' => $row->lesson_role_id === null ? null : (int) $row->lesson_role_id,
                    'modified' => (string) $row->modified,
                    'has_content' => (bool) $row->has_content,
                    'has_all_lessons' => (bool) $row->has_all_lessons,
                    'in_all_lessons' => (bool) $row->in_all_lessons,
                    'legacy_id' => $row->legacy_id === null ? null : (int) $row->legacy_id,
                    'content_type' => $row->content_type,
                    'video_url' => $row->video_url,
                    'required_lesson_ids' => $this->decodeIdList($row->required_lesson_ids),
                ];
            }
        }

        return array_values($topics);
    }

    /**
     * Liste d'identifiants stockée en JSON.
     *
     * @return list<int>
     */
    public function decodeIdList(mixed $value): array
    {
        if (!is_string($value)) {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? array_values(array_map('intval', $decoded)) : [];
    }
}
