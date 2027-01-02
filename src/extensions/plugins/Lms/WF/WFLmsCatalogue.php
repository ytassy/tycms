<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\WF;

use stdClass;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions as CorePermissions;
use YTassy\Tycms\Lib\HtmlSanitizer\HtmlSanitizer;
use YTassy\Tycms\Lib\Markdown\MarkdownLimitException;
use YTassy\Tycms\Lib\Markdown\MarkdownRenderer;
use YTassy\Tycms\Plugins\Lms\Helpers\TraitLmsHelpers;
use YTassy\Tycms\Plugins\Lms\Models\LmsCategory;
use YTassy\Tycms\Plugins\Lms\Models\LmsCourse;
use YTassy\Tycms\Plugins\Lms\Models\LmsLesson;
use YTassy\Tycms\Plugins\Lms\Models\LmsTopic;
use YTassy\Tycms\Plugins\Lms\Permissions;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseWF;

/**
 * Administration du catalogue : catégories, cours et publications.
 *
 * Le Space propriétaire est toujours le Space courant. Une publication dans un
 * autre Space exige le droit d'édition dans ce Space cible.
 */
class WFLmsCatalogue extends BaseWF
{
    use TraitLmsHelpers;

    public function directory(): array
    {
        $space = $this->currentSpace();
        $this->assertCanView($space->id);

        $categories = array_map(
            fn (LmsCategory $category): array => $this->serializeCategory($category),
            $this->lmsCatalogueHelper->categoriesForSpace($space->id),
        );

        $courses = [];
        $coursesById = [];
        foreach ($this->lmsCatalogueHelper->coursesForSpace($space->id) as $course) {
            $courses[] = $this->serializeCourse($course);
            $coursesById[$course->id] = $course;
        }

        $topics = [];
        $topicsById = [];
        foreach ($this->lmsCatalogueHelper->topicsForSpace($space->id) as $topic) {
            $course = $coursesById[$topic->course_id] ?? null;
            $topics[] = $this->serializeTopic($topic, $course);
            $topicsById[$topic->id] = $topic;
        }

        $lessons = [];
        foreach ($this->lmsCatalogueHelper->lessonsForSpace($space->id) as $lesson) {
            $course = $coursesById[$lesson->course_id] ?? null;
            $topic = $topicsById[$lesson->topic_id] ?? null;
            $lessons[] = $this->serializeLesson($lesson, $course, $topic);
        }

        return [
            'spaceId' => $space->id,
            'spaceTitle' => $space->title,
            'canEdit' => $this->coreServices->acl()->hasGlobalPermission(Permissions::EDIT, $space->id),
            'canManageOrders' => $this->coreServices->acl()->hasGlobalPermission(Permissions::ORDERS, $space->id),
            'locales' => array_map(
                static fn ($language): string => $language->locale,
                $this->coreServices->languages()->listActiveForSpace($space->id),
            ),
            'categories' => $categories,
            'courses' => $courses,
            'topics' => $topics,
            'lessons' => $lessons,
            'roles' => array_map(
                static fn ($role): array => ['id' => (int) $role->id, 'name' => (string) $role->name],
                array_values($this->coreServices->spaces()->getRolesForSpace($space->id)),
            ),
            'publicationSpaces' => $this->lmsCatalogueHelper->publicationSpaces(),
            'menuItems' => $this->lmsCatalogueHelper->menuItemsForSpace($space->id),
        ];
    }

    public function saveCategory(object $data): array
    {
        $space = $this->currentSpace();
        $this->assertCanEdit($space->id);

        $categoryId = $this->nullableId($data->id ?? null);
        $category = $categoryId === null
            ? null
            : $this->lmsCatalogueHelper->findCategory($categoryId, $space->id);

        if ($categoryId !== null && $category === null) {
            ExceptionResponse::throwWarning('Cette catégorie est introuvable dans cet espace.');
        }

        $parentId = $this->nullableId($data->parentId ?? null);

        if ($parentId !== null) {
            if ($parentId === $category?->id) {
                ExceptionResponse::throwWarning('Une catégorie ne peut pas être son propre parent.');
            }

            $parent = $this->lmsCatalogueHelper->findCategory($parentId, $space->id);
            if ($parent === null) {
                ExceptionResponse::throwWarning('La catégorie parente est introuvable dans cet espace.');
            }

            if ($parent->parent_id !== null) {
                ExceptionResponse::throwWarning('Les catégories sont limitées à deux niveaux.');
            }

            if ($category !== null && $this->lmsCatalogueHelper->countCategoryChildren($category->id) > 0) {
                ExceptionResponse::throwWarning('Une catégorie qui contient des sous-catégories ne peut pas devenir une sous-catégorie.');
            }
        }

        $isRoot = $parentId === null;
        $menuItemId = $isRoot ? $this->nullableId($data->breadcrumbMenuId ?? null) : null;

        if ($menuItemId !== null) {
            $this->assertBreadcrumbMenuItem($menuItemId, $space->id);
        }

        $title = $this->normalizeLocalized($data->title ?? null, 200, false, 'Le titre');
        $description = $this->normalizeLocalized($data->description ?? null, 50000, true, 'La description', false);
        $acceptanceMessage = $this->normalizeLocalized(
            $data->acceptanceMessage ?? null,
            50000,
            true,
            'Le message d’acceptation',
            false,
        );
        $acceptanceLessonTemplate = $this->normalizeLocalized(
            $data->acceptanceLessonTemplate ?? null,
            20000,
            true,
            'Le texte de chaque leçon à accepter',
            false,
        );
        $published = $this->boolValue($data->published ?? true);
        $ordering = $this->intValue($data->ordering ?? 0, 0, 1000000);

        $values = [
            'parent_id' => $parentId,
            'title' => $title,
            'description' => $description,
            'acceptance_message' => $acceptanceMessage,
            'acceptance_lesson_template' => $acceptanceLessonTemplate,
            'slug' => $this->slugify($this->firstLocalizedValue($title)),
            'published' => $published,
            'ordering' => $ordering,
            'breadcrumb_menu_item_id' => $menuItemId,
            'breadcrumb_show_course' => $isRoot ? $this->boolValue($data->showCourse ?? true) : true,
            'breadcrumb_show_topic' => $isRoot ? $this->boolValue($data->showTopic ?? false) : false,
            'breadcrumb_show_lesson' => $isRoot ? $this->boolValue($data->showLesson ?? true) : true,
        ];

        $userId = (int) ($this->session->getUserId() ?? 0);
        $saved = $category === null
            ? $this->lmsCatalogueHelper->createCategory($values, $space->id, $userId)
            : $this->lmsCatalogueHelper->updateCategory($category, $values, $userId);

        return ['id' => $saved->id, 'item' => $this->serializeCategory($saved)];
    }

    public function deleteCategory(int $id): void
    {
        $space = $this->currentSpace();
        $this->assertCanEdit($space->id);

        $category = $this->lmsCatalogueHelper->findCategory($id, $space->id);
        if ($category === null) {
            ExceptionResponse::throwWarning('Cette catégorie est introuvable dans cet espace.');
        }

        if ($this->lmsCatalogueHelper->countCategoryChildren($category->id) > 0) {
            ExceptionResponse::throwWarning('Supprimez ou déplacez d’abord les sous-catégories.');
        }

        if ($this->lmsCatalogueHelper->countCategoryPublications($category->id) > 0) {
            ExceptionResponse::throwWarning('Cette catégorie contient des cours publiés. Déplacez-les d’abord.');
        }

        $this->lmsCatalogueHelper->deleteCategory($category);
    }

    public function purgeCategory(int $id): void
    {
        $space = $this->currentSpace();
        $this->assertCanEdit($space->id);
        $category = $this->lmsCatalogueHelper->findCategory($id, $space->id);
        if ($category === null || $category->deleted_at === null) {
            ExceptionResponse::throwWarning('Cette catégorie n’est pas dans la corbeille.');
        }
        if ($this->lmsCatalogueHelper->countCategoryChildren($category->id) > 0) {
            ExceptionResponse::throwWarning('Supprimez ou déplacez d’abord les sous-catégories.');
        }
        if ($this->lmsCatalogueHelper->countCategoryPublications($category->id) > 0) {
            ExceptionResponse::throwWarning('Cette catégorie contient encore des publications.');
        }
        $this->lmsCatalogueHelper->purgeCategory($category);
    }

    public function saveCourse(object $data): array
    {
        $space = $this->currentSpace();
        $this->assertCanEdit($space->id);

        $courseId = $this->nullableId($data->id ?? null);
        $course = $courseId === null
            ? null
            : $this->lmsCatalogueHelper->findCourse($courseId, $space->id);

        if ($courseId !== null && $course === null) {
            ExceptionResponse::throwWarning('Ce cours est introuvable dans cet espace.');
        }

        $title = $this->normalizeLocalized($data->title ?? null, 200, false, 'Le titre');
        $shortDescription = $this->normalizeLocalized($data->shortDescription ?? null, 500, false, 'La description courte', false);
        $description = $this->normalizeLocalized($data->description ?? null, 200000, true, 'La description', false);

        $price = $this->moneyValue($data->price ?? 0, 'Le prix');
        $salePrice = $this->nullableMoneyValue($data->salePrice ?? null, 'Le prix promotionnel');
        $currency = strtoupper(trim((string) ($data->currency ?? 'EUR')));
        if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            ExceptionResponse::throwWarning('La devise doit comporter trois lettres.');
        }

        $slug = $this->uniqueCourseSlug(
            $space->id,
            (string) ($data->slug ?? ''),
            $this->firstLocalizedValue($title),
            $course?->id,
        );

        $values = [
            'title' => $title,
            'slug' => $slug,
            'short_description' => $shortDescription,
            'description' => $description,
            'image' => $this->nullableString($data->image ?? null, 500),
            'video_url' => $this->nullableString($data->videoUrl ?? null, 500),
            'price' => $price,
            'sale_price' => $salePrice,
            'currency' => $currency,
            'featured' => $this->boolValue($data->featured ?? false),
            'published' => $this->boolValue($data->published ?? true),
            'ordering' => $this->intValue($data->ordering ?? 0, 0, 1000000),
            'required_lesson_ids' => $this->normalizeRequiredLessons($data->requiredLessonIds ?? []),
        ];

        $publicationsInput = $data->publications ?? [];
        if (!is_array($publicationsInput)) {
            ExceptionResponse::throwWarning('La liste des publications est invalide.');
        }

        $publications = $this->normalizePublications($publicationsInput, $space->id, $price);

        $userId = (int) ($this->session->getUserId() ?? 0);
        $saved = $course === null
            ? $this->lmsCatalogueHelper->createCourse($values, $space->id, $userId)
            : $this->lmsCatalogueHelper->updateCourse($course, $values, $userId);

        $this->lmsCatalogueHelper->replacePublications($saved->id, $publications);

        return ['id' => $saved->id, 'item' => $this->serializeCourse($saved)];
    }

    public function deleteCourse(int $id): void
    {
        $space = $this->currentSpace();
        $this->assertCanEdit($space->id);

        $course = $this->lmsCatalogueHelper->findCourse($id, $space->id);
        if ($course === null) {
            ExceptionResponse::throwWarning('Ce cours est introuvable dans cet espace.');
        }

        if ($this->lmsCatalogueHelper->countCourseOrders($course->id) > 0) {
            ExceptionResponse::throwWarning('Ce cours possède des commandes et ne peut pas être supprimé. Dépubliez-le à la place.');
        }

        $this->lmsCatalogueHelper->deleteCourse($course);
    }

    public function purgeCourse(int $id): void
    {
        $space = $this->currentSpace();
        $this->assertCanEdit($space->id);
        $course = $this->lmsCatalogueHelper->findCourse($id, $space->id);
        if ($course === null || $course->deleted_at === null) {
            ExceptionResponse::throwWarning('Ce cours n’est pas dans la corbeille.');
        }
        if ($this->lmsCatalogueHelper->countCourseOrders($course->id) > 0) {
            ExceptionResponse::throwWarning('Ce cours possède des commandes et ne peut pas être supprimé.');
        }
        $this->lmsCatalogueHelper->purgeCourse($course);
    }

    public function saveTopic(object $data): array
    {
        $space = $this->currentSpace();
        $this->assertCanEdit($space->id);

        $topicId = $this->nullableId($data->id ?? null);
        $topic = $topicId === null ? null : $this->lmsCatalogueHelper->findTopic($topicId, $space->id);
        if ($topicId !== null && $topic === null) {
            ExceptionResponse::throwWarning('Ce topic est introuvable dans cet espace.');
        }

        $courseId = $this->nullableId($data->courseId ?? null);
        $course = $courseId === null ? null : $this->lmsCatalogueHelper->findCourse($courseId, $space->id);
        if ($course === null) {
            ExceptionResponse::throwWarning('Le cours du topic est introuvable dans cet espace.');
        }

        if ($topic !== null && $topic->course_id !== $course->id
            && $this->lmsCatalogueHelper->countTopicLessons($topic->id) > 0) {
            ExceptionResponse::throwWarning('Un topic qui contient des leçons ne peut pas changer de cours.');
        }

        $title = $this->normalizeLocalized($data->title ?? null, 200, false, 'Le titre');
        $description = $this->normalizeLocalized($data->description ?? null, 50000, true, 'La description', false);
        $values = [
            'course_id' => $course->id,
            'title' => $title,
            'description' => $description,
            'access_role_id' => $this->normalizeAccessRole($data->accessRoleId ?? null, $space->id),
            'published' => $this->boolValue($data->published ?? true),
            'ordering' => $this->intValue($data->ordering ?? 0, 0, 1000000),
        ];

        $userId = (int) ($this->session->getUserId() ?? 0);
        $saved = $topic === null
            ? $this->lmsCatalogueHelper->createTopic($values, $userId)
            : $this->lmsCatalogueHelper->updateTopic($topic, $values, $userId);

        return ['id' => $saved->id, 'item' => $this->serializeTopic($saved, $course)];
    }

    public function deleteTopic(int $id): void
    {
        $space = $this->currentSpace();
        $this->assertCanEdit($space->id);

        $topic = $this->lmsCatalogueHelper->findTopic($id, $space->id);
        if ($topic === null) {
            ExceptionResponse::throwWarning('Ce topic est introuvable dans cet espace.');
        }

        if ($this->lmsCatalogueHelper->countTopicLessons($topic->id) > 0) {
            ExceptionResponse::throwWarning('Supprimez ou déplacez d’abord les leçons de ce topic.');
        }

        $this->lmsCatalogueHelper->deleteTopic($topic);
    }

    public function purgeTopic(int $id): void
    {
        $space = $this->currentSpace();
        $this->assertCanEdit($space->id);
        $topic = $this->lmsCatalogueHelper->findTopic($id, $space->id);
        if ($topic === null || $topic->deleted_at === null) {
            ExceptionResponse::throwWarning('Ce topic n’est pas dans la corbeille.');
        }
        if ($this->lmsCatalogueHelper->countTopicLessons($topic->id) > 0) {
            ExceptionResponse::throwWarning('Ce topic contient encore des leçons.');
        }
        $this->lmsCatalogueHelper->purgeTopic($topic);
    }

    public function readLesson(int $id): array
    {
        $space = $this->currentSpace();
        $this->assertCanView($space->id);

        $lesson = $this->lmsCatalogueHelper->findLesson($id, $space->id);
        if ($lesson === null) {
            ExceptionResponse::throwWarning('Cette leçon est introuvable dans cet espace.');
        }

        $course = $this->lmsCatalogueHelper->findCourse($lesson->course_id, $space->id);
        $topic = $this->lmsCatalogueHelper->findTopic($lesson->topic_id, $space->id);

        return $this->serializeLesson($lesson, $course, $topic, true);
    }

    public function saveLesson(object $data): array
    {
        $space = $this->currentSpace();
        $this->assertCanEdit($space->id);

        $lessonId = $this->nullableId($data->id ?? null);
        $lesson = $lessonId === null ? null : $this->lmsCatalogueHelper->findLesson($lessonId, $space->id);
        if ($lessonId !== null && $lesson === null) {
            ExceptionResponse::throwWarning('Cette leçon est introuvable dans cet espace.');
        }

        $courseId = $this->nullableId($data->courseId ?? null);
        $course = $courseId === null ? null : $this->lmsCatalogueHelper->findCourse($courseId, $space->id);
        if ($course === null) {
            ExceptionResponse::throwWarning('Le cours de la leçon est introuvable dans cet espace.');
        }

        $topicId = $this->nullableId($data->topicId ?? null);
        $topic = $topicId === null ? null : $this->lmsCatalogueHelper->findTopic($topicId, $space->id);
        if ($topic === null || $topic->course_id !== $course->id) {
            ExceptionResponse::throwWarning('Le topic doit appartenir au cours choisi.');
        }

        $contentType = (string) ($data->contentType ?? 'rich_text');
        if (!in_array($contentType, ['rich_text', 'markdown'], true)) {
            ExceptionResponse::throwWarning('Le type de contenu de la leçon est invalide.');
        }

        $title = $this->normalizeLocalized($data->title ?? null, 200, false, 'Le titre');
        $maxMarkdownBytes = (int) $this->app->getConf()->markdown_max_input_bytes;
        $contentMarkdown = $this->normalizeLocalized(
            $data->contentMarkdown ?? null,
            $maxMarkdownBytes,
            false,
            'Le contenu Markdown',
            false,
        );
        $content = $contentType === 'markdown'
            ? $this->renderMarkdownLocalized($contentMarkdown, $maxMarkdownBytes)
            : $this->normalizeLocalized($data->content ?? null, 200000, true, 'Le contenu', false);
        $keepNote = $this->nullableString($data->keepNote ?? null, 200000);
        if ($keepNote !== null) {
            $keepNote = HtmlSanitizer::sanitize($keepNote);
            if ($keepNote === '') {
                $keepNote = null;
            }
        }
        $slug = $this->uniqueLessonSlug(
            $course->id,
            (string) ($data->slug ?? ''),
            $this->firstLocalizedValue($title),
            $lesson?->id,
        );

        $lessonType = (string) ($data->lessonType ?? 'free');
        if (!in_array($lessonType, ['free', 'paid'], true)) {
            ExceptionResponse::throwWarning('Le type de leçon doit être gratuit ou payant.');
        }

        $requiredIds = $this->normalizeRequiredLessons($data->requiredLessonIds ?? [], $lesson?->id);

        $values = [
            'course_id' => $course->id,
            'topic_id' => $topic->id,
            'title' => $title,
            'slug' => $slug,
            'content_type' => $contentType,
            'content' => $content,
            'content_markdown' => $contentMarkdown,
            'keep_note' => $keepNote,
            'page_id' => null,
            'video_url' => $this->nullableString($data->videoUrl ?? null, 500),
            'lesson_type' => $lessonType,
            'access_role_id' => $this->normalizeAccessRole($data->accessRoleId ?? null, $space->id),
            'required_lesson_ids' => $requiredIds === [] ? null : $requiredIds,
            'in_all_lessons' => $this->boolValue($data->inAllLessons ?? true),
            'published' => $this->boolValue($data->published ?? true),
            'ordering' => $this->intValue($data->ordering ?? 0, 0, 1000000),
        ];

        $userId = (int) ($this->session->getUserId() ?? 0);
        $saved = $lesson === null
            ? $this->lmsCatalogueHelper->createLesson($values, $userId)
            : $this->lmsCatalogueHelper->updateLesson($lesson, $values, $userId);

        return ['id' => $saved->id, 'item' => $this->serializeLesson($saved, $course, $topic, true)];
    }

    public function deleteLesson(int $id): void
    {
        $space = $this->currentSpace();
        $this->assertCanEdit($space->id);

        $lesson = $this->lmsCatalogueHelper->findLesson($id, $space->id);
        if ($lesson === null) {
            ExceptionResponse::throwWarning('Cette leçon est introuvable dans cet espace.');
        }

        $this->lmsCatalogueHelper->deleteLesson($lesson);
    }

    public function purgeLesson(int $id): void
    {
        $space = $this->currentSpace();
        $this->assertCanEdit($space->id);
        $lesson = $this->lmsCatalogueHelper->findLesson($id, $space->id);
        if ($lesson === null || $lesson->deleted_at === null) {
            ExceptionResponse::throwWarning('Cette leçon n’est pas dans la corbeille.');
        }
        $this->lmsCatalogueHelper->purgeLesson($lesson);
    }

    public function acceptances(): array
    {
        $space = $this->currentSpace();
        $this->assertCanListAcceptances($space->id);

        return array_map(function (object $row): array {
            return [
                'id' => (int) $row->id,
                'acceptedAt' => $row->accepted_at,
                'lessonTitle' => $this->decodeJson($row->lesson_title),
                'courseTitle' => $this->decodeJson($row->course_title),
                'user' => trim(($row->first_name ?? '') . ' ' . ($row->last_name ?? '')),
                'email' => $row->email,
                'contentHash' => $row->content_hash,
            ];
        }, $this->lmsCatalogueHelper->acceptancesForSpace($space->id));
    }

    private function uniqueLessonSlug(int $courseId, string $requested, string $title, ?int $excludeId): string
    {
        $base = $this->slugify($requested !== '' ? $requested : $title);
        $slug = $base;
        for ($suffix = 2; $suffix < 100; $suffix++) {
            if (!$this->lmsCatalogueHelper->lessonSlugExists($courseId, $slug, $excludeId)) return $slug;
            $slug = $base . '-' . $suffix;
        }
        ExceptionResponse::throwWarning('Impossible de construire un identifiant de leçon unique.');
    }

    /** @return list<int> */
    private function normalizeRequiredLessons(mixed $value, ?int $selfId = null): array
    {
        if ($value === null || $value === '') return [];
        if (!is_array($value)) ExceptionResponse::throwWarning('La liste des leçons requises est invalide.');

        $ids = [];
        foreach ($value as $raw) {
            $id = $this->nullableId($raw);
            if ($id === null || $id === $selfId || isset($ids[$id])) continue;
            $lesson = $this->lmsCatalogueHelper->findLesson($id, $this->currentSpace()->id);
            if ($lesson === null) {
                ExceptionResponse::throwWarning('Une leçon requise est introuvable dans cet espace.');
            }
            $ids[$id] = $id;
            if (count($ids) > 50) ExceptionResponse::throwWarning('Trop de leçons requises.');
        }

        return array_values($ids);
    }

    /** @return array<string,mixed> */
    private function serializeTopic(LmsTopic $topic, ?LmsCourse $course = null): array
    {
        return [
            'id' => $topic->id,
            'courseId' => $topic->course_id,
            'courseTitle' => $course?->title,
            'title' => $topic->title,
            'description' => $topic->description,
            'accessRoleId' => $topic->access_role_id,
            'published' => $topic->published,
            'trashed' => $topic->deleted_at !== null,
            'ordering' => $topic->ordering,
        ];
    }

    /** @return array<string,mixed> */
    private function serializeLesson(LmsLesson $lesson, ?LmsCourse $course, ?LmsTopic $topic, bool $withContent = false): array
    {
        $required = $lesson->required_lesson_ids;
        if (is_string($required)) {
            $decoded = json_decode($required, true);
            $required = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($required)) {
            $required = $required instanceof \stdClass ? array_values(get_object_vars($required)) : [];
        }

        $data = [
            'id' => $lesson->id,
            'courseId' => $lesson->course_id,
            'courseTitle' => $course?->title,
            'topicId' => $lesson->topic_id,
            'topicTitle' => $topic?->title,
            'title' => $lesson->title,
            'slug' => $lesson->slug,
            'contentType' => $lesson->content_type,
            'hasContent' => $lesson->content !== null,
            'videoUrl' => $lesson->video_url,
            'lessonType' => $lesson->lesson_type,
            'accessRoleId' => $lesson->access_role_id,
            'requiredLessonIds' => array_values(array_map('intval', $required)),
            'inAllLessons' => $lesson->in_all_lessons,
            'published' => $lesson->published,
            'trashed' => $lesson->deleted_at !== null,
            'ordering' => $lesson->ordering,
        ];

        if ($withContent) {
            $data['content'] = $lesson->content;
            $data['contentMarkdown'] = $lesson->content_markdown;
            $data['keepNote'] = $lesson->keep_note;
        }
        return $data;
    }

    private function renderMarkdownLocalized(string|stdClass|null $source, int $maxBytes): string|stdClass|null
    {
        if ($source === null) {
            return null;
        }

        $renderer = new MarkdownRenderer($maxBytes);
        try {
            if (is_string($source)) {
                return $renderer->render($source);
            }

            $rendered = new stdClass();
            foreach (get_object_vars($source) as $locale => $text) {
                if (!is_string($text)) {
                    ExceptionResponse::throwWarning('Le contenu Markdown est invalide.');
                }
                $html = $renderer->render($text);
                if ($html === '') {
                    $rendered->{$locale} = '';
                    continue;
                }
                $rendered->{$locale} = $html;
            }

            return $rendered;
        } catch (MarkdownLimitException) {
            ExceptionResponse::throwWarning(sprintf(
                'Le contenu Markdown dépasse la limite de %s octets.',
                number_format($maxBytes, 0, ',', ' '),
            ));
        }
    }

    /** @return array<string,mixed> */
    private function serializeCategory(LmsCategory $category): array
    {
        return [
            'id' => $category->id,
            'parentId' => $category->parent_id,
            'title' => $category->title,
            'description' => $category->description,
            'slug' => $category->slug,
            'published' => $category->published,
            'trashed' => $category->deleted_at !== null,
            'ordering' => $category->ordering,
            'breadcrumbMenuId' => $category->breadcrumb_menu_item_id,
            'showCourse' => $category->breadcrumb_show_course,
            'showTopic' => $category->breadcrumb_show_topic,
            'showLesson' => $category->breadcrumb_show_lesson,
            'acceptanceMessage' => $category->acceptance_message,
            'acceptanceLessonTemplate' => $category->acceptance_lesson_template,
        ];
    }

    /** @return array<string,mixed> */
    private function serializeCourse(LmsCourse $course): array
    {
        return [
            'id' => $course->id,
            'title' => $course->title,
            'slug' => $course->slug,
            'shortDescription' => $course->short_description,
            'description' => $course->description,
            'image' => $course->image,
            'videoUrl' => $course->video_url,
            'price' => $course->price,
            'salePrice' => $course->sale_price,
            'currency' => $course->currency,
            'featured' => $course->featured,
            'published' => $course->published,
            'trashed' => $course->deleted_at !== null,
            'ordering' => $course->ordering,
            'requiredLessonIds' => $this->decodeJson($course->required_lesson_ids),
            'publications' => array_map(function (object $publication): array {
                return [
                    'spaceId' => (int) $publication->space_id,
                    'spaceTitle' => $this->decodeJson($publication->space_title),
                    'categoryId' => (int) $publication->category_id,
                    'categoryTitle' => $this->decodeJson($publication->category_title),
                    'accessRoleId' => $publication->access_role_id === null ? null : (int) $publication->access_role_id,
                    'accessRoleName' => $publication->access_role_name,
                    'ordering' => (int) $publication->ordering,
                ];
            }, $this->lmsCatalogueHelper->publicationsForCourse($course->id)),
        ];
    }

    /** @param array<int,mixed> $rows */
    private function normalizePublications(array $rows, int $ownerSpaceId, float $price): array
    {
        $editableSpaceIds = $this->coreServices->acl()->getSpacesHavingGlobalPermission(Permissions::EDIT);
        $seen = [];
        $publications = [];

        foreach ($rows as $row) {
            $row = is_object($row) ? (object) $row : (object) (array) $row;
            $spaceId = $this->nullableId($row->spaceId ?? null);
            $categoryId = $this->nullableId($row->categoryId ?? null);

            if ($spaceId === null || $categoryId === null) {
                ExceptionResponse::throwWarning('Chaque publication doit avoir un Space et une catégorie.');
            }

            if (!in_array($spaceId, $editableSpaceIds, true)) {
                ExceptionResponse::throwWarning('Vous ne pouvez pas publier un cours dans cet espace.');
            }

            if (isset($seen[$spaceId])) {
                ExceptionResponse::throwWarning('Un cours ne peut avoir qu’une publication par espace.');
            }
            $seen[$spaceId] = true;

            if ($this->lmsCatalogueHelper->findCategory($categoryId, $spaceId) === null) {
                ExceptionResponse::throwWarning('La catégorie de publication est introuvable dans son espace.');
            }

            $roleId = $this->nullableId($row->accessRoleId ?? null);
            if ($price > 0) {
                $roleId = null;
            } elseif ($roleId !== null && !isset($this->coreServices->spaces()->getRolesForSpace($spaceId)[$roleId])) {
                ExceptionResponse::throwWarning('Le rôle gratuit est introuvable dans cet espace.');
            }

            $publications[] = [
                'space_id' => $spaceId,
                'category_id' => $categoryId,
                'access_role_id' => $roleId,
                'ordering' => $this->intValue($row->ordering ?? 0, 0, 1000000),
            ];
        }

        if (!isset($seen[$ownerSpaceId])) {
            ExceptionResponse::throwWarning('Le cours doit avoir une publication dans son espace propriétaire.');
        }

        return $publications;
    }

    private function uniqueCourseSlug(int $spaceId, string $requested, string $title, ?int $excludeId): string
    {
        $base = $this->slugify($requested !== '' ? $requested : $title);
        $slug = $base;

        for ($suffix = 2; $suffix < 100; $suffix++) {
            if (!$this->lmsCatalogueHelper->slugExists($spaceId, $slug, $excludeId)) {
                return $slug;
            }
            $slug = $base . '-' . $suffix;
        }

        ExceptionResponse::throwWarning('Impossible de construire un identifiant d’URL unique.');
    }

    private function normalizeLocalized(
        mixed $value,
        int $maxLength,
        bool $html,
        string $label,
        bool $required = true,
    ): string|stdClass|null {
        // Le formulaire envoie `{}` quand un champ localisé optionnel reste vide :
        // c'est un champ vide, pas une valeur multilingue invalide.
        if ($value instanceof stdClass && get_object_vars($value) === []) {
            $value = '';
        }

        $normalized = $this->coreServices->pages()->normalizeText($value ?? '', $maxLength, $html);

        if (!$this->hasLocalizedValue($normalized)) {
            if ($required) {
                ExceptionResponse::throwWarning($label . ' est obligatoire.');
            }
            return null;
        }

        return $normalized;
    }

    private function hasLocalizedValue(string|stdClass $value): bool
    {
        if (is_string($value)) {
            return trim($value) !== '';
        }

        foreach (get_object_vars($value) as $text) {
            if (is_string($text) && trim($text) !== '') {
                return true;
            }
        }

        return false;
    }

    private function firstLocalizedValue(string|stdClass|null $value): string
    {
        if ($value === null) return '';
        if (is_string($value)) return $value;

        foreach (get_object_vars($value) as $text) {
            if (is_string($text) && trim($text) !== '') return $text;
        }

        return '';
    }

    private function slugify(string $value): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        $value = strtolower($ascii === false ? $value : $ascii);
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
        $value = trim($value, '-');

        return $value === '' ? 'cours' : substr($value, 0, 180);
    }

    private function decodeJson(mixed $value): mixed
    {
        if (!is_string($value)) return $value;
        $decoded = json_decode($value, true);
        return $decoded === null && json_last_error() !== JSON_ERROR_NONE ? $value : $decoded;
    }

    /**
     * Rôle facultatif d'un topic ou d'une leçon.
     *
     * Le rôle est vérifié dans le Space propriétaire du cours, y compris quand
     * le cours est publié dans un autre Space : un rôle n'existe que dans un
     * Space, et le rattacher au Space de consultation le rendrait inopérant.
     */
    private function normalizeAccessRole(mixed $value, int $spaceId): ?int
    {
        $roleId = $this->nullableId($value);
        if ($roleId === null) {
            return null;
        }

        if (!isset($this->coreServices->spaces()->getRolesForSpace($spaceId)[$roleId])) {
            ExceptionResponse::throwWarning('Le rôle d’accès doit appartenir à cet espace.');
        }

        return $roleId;
    }

    private function assertBreadcrumbMenuItem(int $menuItemId, int $spaceId): void
    {
        [$menu, $item] = $this->coreServices->menus()->getMenuItemAndMenu($menuItemId);

        if ($menu === null || $item === null || $menu->space_id !== $spaceId || $item->status !== 1
            || ($item->extension === 'plg_core' && in_array($item->type, ['text', 'separator'], true))) {
            ExceptionResponse::throwWarning('L’entrée de menu du fil d’Ariane doit être un lien publié de cet espace.');
        }
    }

    private function currentSpace(): object
    {
        return $this->coreServices->spaces()->getCurrentSpace();
    }

    private function assertCanView(int $spaceId): void
    {
        if (!$this->coreServices->acl()->hasGlobalPermission(Permissions::VIEW, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne pouvez pas consulter le LMS de cet espace.');
        }
    }

    private function assertCanEdit(int $spaceId): void
    {
        if (!$this->coreServices->acl()->hasGlobalPermission(Permissions::EDIT, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne pouvez pas modifier le LMS de cet espace.');
        }
    }

    /** Les acceptations identifient les comptes : droit distinct de la simple consultation. */
    private function assertCanListAcceptances(int $spaceId): void
    {
        if (!$this->coreServices->acl()->hasGlobalPermission(Permissions::ACCEPTANCES, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne pouvez pas consulter les acceptations du LMS de cet espace.');
        }
    }

    private function nullableId(mixed $value): ?int
    {
        if ($value === null || $value === '') return null;
        $id = filter_var($value, FILTER_VALIDATE_INT);
        return $id !== false && $id > 0 ? (int) $id : null;
    }

    private function boolValue(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true'], true);
    }

    private function intValue(mixed $value, int $min, int $max): int
    {
        return max($min, min($max, (int) $value));
    }

    private function moneyValue(mixed $value, string $label): float
    {
        if (!is_numeric($value)) {
            ExceptionResponse::throwWarning($label . ' doit être un nombre.');
        }

        $amount = round((float) $value, 2);
        if ($amount < 0) {
            ExceptionResponse::throwWarning($label . ' ne peut pas être négatif.');
        }

        return $amount;
    }

    private function nullableMoneyValue(mixed $value, string $label): ?float
    {
        if ($value === null || $value === '') return null;
        return $this->moneyValue($value, $label);
    }

    private function nullableString(mixed $value, int $maxLength): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') return null;
        if (mb_strlen($value) > $maxLength) {
            ExceptionResponse::throwWarning('Une valeur textuelle est trop longue.');
        }

        return $value;
    }
}
