<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Helpers;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Role;
use YTassy\Tycms\Plugins\Lms\Models\LmsCategory;
use YTassy\Tycms\Plugins\Lms\Models\LmsCourse;
use YTassy\Tycms\Plugins\Lms\Models\LmsLesson;
use YTassy\Tycms\Plugins\Lms\Models\LmsTopic;
use YTassy\Tycms\Plugins\Lms\Permissions;

/**
 * Lectures et écritures du catalogue LMS.
 *
 * Les textes localisés restent des objets JSON ; le helper encode les valeurs
 * au moment de l'écriture et laisse l'ORM les décoder à la lecture.
 */
class LmsCatalogueHelper extends BaseHelper
{
    /** @return list<LmsCategory> */
    public function categoriesForSpace(int $spaceId): array
    {
        return $this->db->selectOrm(
            LmsCategory::class,
            'SELECT * FROM lms_categories WHERE space_id = % ORDER BY parent_id IS NULL DESC, parent_id, ordering, id',
            [$spaceId],
        );
    }

    public function findCategory(int $id, int $spaceId): ?LmsCategory
    {
        return $this->db->selectOrmOneOrNull(
            LmsCategory::class,
            'SELECT * FROM lms_categories WHERE id = % AND space_id = %',
            [$id, $spaceId],
        );
    }

    public function countCategoryChildren(int $categoryId): int
    {
        return (int) ($this->db->selectOneOrNull(
            'SELECT COUNT(*) AS n FROM lms_categories WHERE parent_id = %',
            [$categoryId],
        )->n ?? 0);
    }

    public function countCategoryPublications(int $categoryId): int
    {
        return (int) ($this->db->selectOneOrNull(
            'SELECT COUNT(*) AS n FROM lms_course_publications WHERE category_id = %',
            [$categoryId],
        )->n ?? 0);
    }

    public function createCategory(array $data, int $spaceId, int $userId): LmsCategory
    {
        $this->db->execute(
            'INSERT INTO lms_categories
                (space_id, parent_id, title, description, acceptance_message, acceptance_lesson_template, slug, published, ordering,
                 breadcrumb_menu_item_id, breadcrumb_show_course, breadcrumb_show_topic,
                 breadcrumb_show_lesson, created_by, modified_by)
             VALUES (%, %, %, %, %, %, %, %, %, %, %, %, %, %, %)',
            [
                $spaceId,
                $data['parent_id'],
                $this->json($data['title']),
                $data['description'] === null ? null : $this->json($data['description']),
                $data['acceptance_message'] === null ? null : $this->json($data['acceptance_message']),
                $data['acceptance_lesson_template'] === null ? null : $this->json($data['acceptance_lesson_template']),
                $data['slug'],
                $data['published'] ? 1 : 0,
                $data['ordering'],
                $data['breadcrumb_menu_item_id'],
                $data['breadcrumb_show_course'] ? 1 : 0,
                $data['breadcrumb_show_topic'] ? 1 : 0,
                $data['breadcrumb_show_lesson'] ? 1 : 0,
                $userId,
                $userId,
            ],
        );

        $category = $this->findCategory((int) $this->db->getLastInsertId(), $spaceId);
        if ($category === null) {
            throw new \RuntimeException('Catégorie créée mais introuvable.');
        }

        return $category;
    }

    public function updateCategory(LmsCategory $category, array $data, int $userId): LmsCategory
    {
        $this->db->execute(
            'UPDATE lms_categories
                SET parent_id = %, title = %, description = %, acceptance_message = %,
                    acceptance_lesson_template = %, slug = %, published = %, ordering = %,
                    breadcrumb_menu_item_id = %, breadcrumb_show_course = %, breadcrumb_show_topic = %,
                    breadcrumb_show_lesson = %, modified_by = %
              WHERE id = % AND space_id = %',
            [
                $data['parent_id'],
                $this->json($data['title']),
                $data['description'] === null ? null : $this->json($data['description']),
                $data['acceptance_message'] === null ? null : $this->json($data['acceptance_message']),
                $data['acceptance_lesson_template'] === null ? null : $this->json($data['acceptance_lesson_template']),
                $data['slug'],
                $data['published'] ? 1 : 0,
                $data['ordering'],
                $data['breadcrumb_menu_item_id'],
                $data['breadcrumb_show_course'] ? 1 : 0,
                $data['breadcrumb_show_topic'] ? 1 : 0,
                $data['breadcrumb_show_lesson'] ? 1 : 0,
                $userId,
                $category->id,
                $category->space_id,
            ],
        );

        $updated = $this->findCategory($category->id, $category->space_id);
        if ($updated === null) {
            throw new \RuntimeException('Catégorie modifiée mais introuvable.');
        }

        return $updated;
    }

    public function deleteCategory(LmsCategory $category): void
    {
        $this->db->execute(
            'UPDATE lms_categories SET deleted_at = UTC_TIMESTAMP(), published = 0 WHERE id = % AND space_id = %',
            [$category->id, $category->space_id],
        );
    }

    public function purgeCategory(LmsCategory $category): void
    {
        $this->db->execute(
            'DELETE FROM lms_categories WHERE id = % AND space_id = % AND deleted_at IS NOT NULL',
            [$category->id, $category->space_id],
        );
    }

    /** @return list<LmsCourse> */
    public function coursesForSpace(int $spaceId): array
    {
        return $this->db->selectOrm(
            LmsCourse::class,
            'SELECT * FROM lms_courses WHERE space_id = % ORDER BY ordering, id',
            [$spaceId],
        );
    }

    public function findCourse(int $id, int $spaceId): ?LmsCourse
    {
        return $this->db->selectOrmOneOrNull(
            LmsCourse::class,
            'SELECT * FROM lms_courses WHERE id = % AND space_id = %',
            [$id, $spaceId],
        );
    }

    public function slugExists(int $spaceId, string $slug, ?int $excludeId = null): bool
    {
        $sql = 'SELECT id FROM lms_courses WHERE space_id = % AND slug = %';
        $values = [$spaceId, $slug];

        if ($excludeId !== null) {
            $sql .= ' AND id <> %';
            $values[] = $excludeId;
        }

        return $this->db->selectOneOrNull($sql . ' LIMIT 1', $values) !== null;
    }

    public function countCourseOrders(int $courseId): int
    {
        return (int) ($this->db->selectOneOrNull(
            'SELECT COUNT(*) AS n FROM lms_orders WHERE course_id = %',
            [$courseId],
        )->n ?? 0);
    }

    public function createCourse(array $data, int $spaceId, int $userId): LmsCourse
    {
        $this->db->execute(
            'INSERT INTO lms_courses
                (space_id, title, slug, short_description, description, image, video_url,
                 price, sale_price, currency, featured, published, ordering, required_lesson_ids,
                 created_by, modified_by)
             VALUES (%, %, %, %, %, %, %, %, %, %, %, %, %, %, %, %)',
            [
                $spaceId,
                $this->json($data['title']),
                $data['slug'],
                $data['short_description'] === null ? null : $this->json($data['short_description']),
                $data['description'] === null ? null : $this->json($data['description']),
                $data['image'],
                $data['video_url'],
                $data['price'],
                $data['sale_price'],
                $data['currency'],
                $data['featured'] ? 1 : 0,
                $data['published'] ? 1 : 0,
                $data['ordering'],
                $data['required_lesson_ids'] === null ? null : $this->json($data['required_lesson_ids']),
                $userId,
                $userId,
            ],
        );

        $course = $this->findCourse((int) $this->db->getLastInsertId(), $spaceId);
        if ($course === null) {
            throw new \RuntimeException('Cours créé mais introuvable.');
        }

        return $course;
    }

    public function updateCourse(LmsCourse $course, array $data, int $userId): LmsCourse
    {
        $this->db->execute(
            'UPDATE lms_courses
                SET title = %, slug = %, short_description = %, description = %, image = %, video_url = %,
                    price = %, sale_price = %, currency = %, featured = %, published = %, ordering = %,
                    required_lesson_ids = %,
                    modified_by = %
              WHERE id = % AND space_id = %',
            [
                $this->json($data['title']),
                $data['slug'],
                $data['short_description'] === null ? null : $this->json($data['short_description']),
                $data['description'] === null ? null : $this->json($data['description']),
                $data['image'],
                $data['video_url'],
                $data['price'],
                $data['sale_price'],
                $data['currency'],
                $data['featured'] ? 1 : 0,
                $data['published'] ? 1 : 0,
                $data['ordering'],
                $data['required_lesson_ids'] === null ? null : $this->json($data['required_lesson_ids']),
                $userId,
                $course->id,
                $course->space_id,
            ],
        );

        $updated = $this->findCourse($course->id, $course->space_id);
        if ($updated === null) {
            throw new \RuntimeException('Cours modifié mais introuvable.');
        }

        return $updated;
    }

    public function deleteCourse(LmsCourse $course): void
    {
        $this->db->execute(
            'UPDATE lms_courses SET deleted_at = UTC_TIMESTAMP(), published = 0 WHERE id = % AND space_id = %',
            [$course->id, $course->space_id],
        );
    }

    public function purgeCourse(LmsCourse $course): void
    {
        $this->db->execute(
            'DELETE FROM lms_courses WHERE id = % AND space_id = % AND deleted_at IS NOT NULL',
            [$course->id, $course->space_id],
        );
    }

    /** @return list<object> */
    public function publicationsForCourse(int $courseId): array
    {
        return $this->db->select(
            'SELECT p.*, c.title AS category_title, s.title AS space_title, r.name AS access_role_name
               FROM lms_course_publications p
               JOIN lms_categories c ON c.id = p.category_id
               JOIN spaces s ON s.id = p.space_id
               LEFT JOIN acl_roles r ON r.id = p.access_role_id
              WHERE p.course_id = %
              ORDER BY p.ordering, p.id',
            [$courseId],
        );
    }

    /** @param list<array{space_id:int,category_id:int,access_role_id:?int,ordering:int}> $rows */
    public function replacePublications(int $courseId, array $rows): void
    {
        $this->db->execute('DELETE FROM lms_course_publications WHERE course_id = %', [$courseId]);

        foreach ($rows as $row) {
            $this->db->execute(
                'INSERT INTO lms_course_publications
                    (course_id, space_id, category_id, access_role_id, ordering)
                 VALUES (%, %, %, %, %)',
                [$courseId, $row['space_id'], $row['category_id'], $row['access_role_id'], $row['ordering']],
            );
        }
    }

    /** @return list<LmsTopic> */
    public function topicsForSpace(int $spaceId): array
    {
        return $this->db->selectOrm(
            LmsTopic::class,
            'SELECT t.* FROM lms_topics t
               JOIN lms_courses c ON c.id = t.course_id
              WHERE c.space_id = %
              ORDER BY c.ordering, t.ordering, t.id',
            [$spaceId],
        );
    }

    public function findTopic(int $id, int $spaceId): ?LmsTopic
    {
        return $this->db->selectOrmOneOrNull(
            LmsTopic::class,
            'SELECT t.* FROM lms_topics t
               JOIN lms_courses c ON c.id = t.course_id
              WHERE t.id = % AND c.space_id = %',
            [$id, $spaceId],
        );
    }

    public function countTopicLessons(int $topicId): int
    {
        return (int) ($this->db->selectOneOrNull(
            'SELECT COUNT(*) AS n FROM lms_lessons WHERE topic_id = %',
            [$topicId],
        )->n ?? 0);
    }

    public function createTopic(array $data, int $userId): LmsTopic
    {
        $this->db->execute(
            'INSERT INTO lms_topics (course_id, title, description, access_role_id, published, ordering,
                                     created_by, modified_by)
             VALUES (%, %, %, %, %, %, %, %)',
            [$data['course_id'], $this->json($data['title']),
                $data['description'] === null ? null : $this->json($data['description']),
                $data['access_role_id'], $data['published'] ? 1 : 0, $data['ordering'], $userId, $userId],
        );

        $topic = $this->db->selectOrmOneOrNull(
            LmsTopic::class,
            'SELECT * FROM lms_topics WHERE id = %',
            [(int) $this->db->getLastInsertId()],
        );
        if ($topic === null) throw new \RuntimeException('Topic créé mais introuvable.');
        return $topic;
    }

    public function updateTopic(LmsTopic $topic, array $data, int $userId): LmsTopic
    {
        $this->db->execute(
            'UPDATE lms_topics
                SET course_id = %, title = %, description = %, access_role_id = %, published = %,
                    ordering = %, modified_by = %
              WHERE id = %',
            [$data['course_id'], $this->json($data['title']),
                $data['description'] === null ? null : $this->json($data['description']),
                $data['access_role_id'], $data['published'] ? 1 : 0, $data['ordering'], $userId, $topic->id],
        );

        $updated = $this->db->selectOrmOneOrNull(LmsTopic::class, 'SELECT * FROM lms_topics WHERE id = %', [$topic->id]);
        if ($updated === null) throw new \RuntimeException('Topic modifié mais introuvable.');
        return $updated;
    }

    public function deleteTopic(LmsTopic $topic): void
    {
        $this->db->execute('UPDATE lms_topics SET deleted_at = UTC_TIMESTAMP(), published = 0 WHERE id = %', [$topic->id]);
    }

    public function purgeTopic(LmsTopic $topic): void
    {
        $this->db->execute('DELETE FROM lms_topics WHERE id = % AND deleted_at IS NOT NULL', [$topic->id]);
    }

    /** @return list<LmsLesson> */
    public function lessonsForSpace(int $spaceId): array
    {
        return $this->db->selectOrm(
            LmsLesson::class,
            'SELECT l.* FROM lms_lessons l
               JOIN lms_courses c ON c.id = l.course_id
              WHERE c.space_id = %
              ORDER BY c.ordering, l.ordering, l.id',
            [$spaceId],
        );
    }

    public function findLesson(int $id, int $spaceId): ?LmsLesson
    {
        return $this->db->selectOrmOneOrNull(
            LmsLesson::class,
            'SELECT l.* FROM lms_lessons l
               JOIN lms_courses c ON c.id = l.course_id
              WHERE l.id = % AND c.space_id = %',
            [$id, $spaceId],
        );
    }

    public function topicBelongsToCourse(int $topicId, int $courseId): bool
    {
        return $this->db->selectOneOrNull(
            'SELECT id FROM lms_topics WHERE id = % AND course_id = % LIMIT 1',
            [$topicId, $courseId],
        ) !== null;
    }

    public function lessonSlugExists(int $courseId, string $slug, ?int $excludeId = null): bool
    {
        $sql = 'SELECT id FROM lms_lessons WHERE course_id = % AND slug = %';
        $values = [$courseId, $slug];
        if ($excludeId !== null) { $sql .= ' AND id <> %'; $values[] = $excludeId; }
        return $this->db->selectOneOrNull($sql . ' LIMIT 1', $values) !== null;
    }

    /** @return list<LmsLesson> */
    public function lessonsForCourse(int $courseId): array
    {
        return $this->db->selectOrm(
            LmsLesson::class,
            'SELECT * FROM lms_lessons WHERE course_id = % ORDER BY ordering, id',
            [$courseId],
        );
    }

    public function createLesson(array $data, int $userId): LmsLesson
    {
        $this->db->execute(
            'INSERT INTO lms_lessons
                (course_id, topic_id, title, slug, content_type, content, content_markdown, keep_note, page_id, video_url,
                 lesson_type, access_role_id, required_lesson_ids, in_all_lessons, published, ordering,
                 created_by, modified_by)
             VALUES (%, %, %, %, %, %, %, %, %, %, %, %, %, %, %, %, %, %)',
            [$data['course_id'], $data['topic_id'], $this->json($data['title']), $data['slug'],
                $data['content_type'], $data['content'] === null ? null : $this->json($data['content']),
                $data['content_markdown'] === null ? null : $this->json($data['content_markdown']),
                $data['keep_note'],
                $data['page_id'], $data['video_url'], $data['lesson_type'], $data['access_role_id'],
                $data['required_lesson_ids'] === null ? null : $this->json($data['required_lesson_ids']),
                $data['in_all_lessons'] ? 1 : 0, $data['published'] ? 1 : 0, $data['ordering'],
                $userId, $userId],
        );

        $lesson = $this->db->selectOrmOneOrNull(LmsLesson::class, 'SELECT * FROM lms_lessons WHERE id = %', [(int) $this->db->getLastInsertId()]);
        if ($lesson === null) throw new \RuntimeException('Leçon créée mais introuvable.');
        return $lesson;
    }

    public function updateLesson(LmsLesson $lesson, array $data, int $userId): LmsLesson
    {
        $this->db->execute(
            'UPDATE lms_lessons
                SET course_id = %, topic_id = %, title = %, slug = %, content_type = %, content = %, content_markdown = %, keep_note = %,
                    page_id = %, video_url = %, lesson_type = %, access_role_id = %,
                    required_lesson_ids = %, in_all_lessons = %, published = %, ordering = %,
                    modified_by = %
              WHERE id = %',
            [$data['course_id'], $data['topic_id'], $this->json($data['title']), $data['slug'],
                $data['content_type'], $data['content'] === null ? null : $this->json($data['content']),
                $data['content_markdown'] === null ? null : $this->json($data['content_markdown']),
                $data['keep_note'],
                $data['page_id'], $data['video_url'], $data['lesson_type'], $data['access_role_id'],
                $data['required_lesson_ids'] === null ? null : $this->json($data['required_lesson_ids']),
                $data['in_all_lessons'] ? 1 : 0, $data['published'] ? 1 : 0, $data['ordering'],
                $userId, $lesson->id],
        );

        $updated = $this->db->selectOrmOneOrNull(LmsLesson::class, 'SELECT * FROM lms_lessons WHERE id = %', [$lesson->id]);
        if ($updated === null) throw new \RuntimeException('Leçon modifiée mais introuvable.');
        return $updated;
    }

    public function deleteLesson(LmsLesson $lesson): void
    {
        $this->db->execute('UPDATE lms_lessons SET deleted_at = UTC_TIMESTAMP(), published = 0 WHERE id = %', [$lesson->id]);
    }

    public function purgeLesson(LmsLesson $lesson): void
    {
        $this->db->execute('DELETE FROM lms_lessons WHERE id = % AND deleted_at IS NOT NULL', [$lesson->id]);
    }

    /** @return list<object> */
    public function acceptancesForSpace(int $spaceId): array
    {
        return $this->db->select(
            'SELECT a.id, a.accepted_at, a.content_hash, l.title AS lesson_title,
                    c.title AS course_title, u.first_name, u.last_name, u.email
               FROM lms_lesson_acceptances a
               JOIN lms_lessons l ON l.id = a.lesson_id
               JOIN lms_courses c ON c.id = l.course_id
               JOIN users u ON u.id = a.user_id
              WHERE c.space_id = %
              ORDER BY a.accepted_at DESC, a.id DESC
              LIMIT 1000',
            [$spaceId],
        );
    }

    /** @return list<array{id:int,label:string}> */
    public function menuItemsForSpace(int $spaceId): array
    {
        $result = [];

        foreach ($this->coreServices->menus()->getMenusAnItemsOfSpace($spaceId) as $menu) {
            foreach ($menu->items as $item) {
                if ($item->status !== 1) continue;
                if ($item->extension === 'plg_core' && in_array($item->type, ['text', 'separator'], true)) continue;
                $result[] = ['id' => $item->id, 'label' => $menu->name . ' - ' . $item->title];
            }
        }

        return $result;
    }

    /** @return list<array{id:int,title:string,categories:list<array{id:int,title:mixed}>,roles:list<array{id:int,name:string}>}> */
    public function publicationSpaces(): array
    {
        $spaceIds = $this->coreServices->acl()->getSpacesHavingGlobalPermission(Permissions::EDIT);
        $result = [];

        foreach ($this->coreServices->spaces()->getSpacesByIds($spaceIds) as $space) {
            $categories = [];
            foreach ($this->categoriesForSpace($space->id) as $category) {
                $categories[] = ['id' => $category->id, 'title' => $category->title];
            }

            $roles = [];
            foreach ($this->coreServices->spaces()->getRolesForSpace($space->id) as $role) {
                /** @var Role $role */
                $roles[] = ['id' => $role->id, 'name' => $role->name];
            }

            $result[] = [
                'id' => $space->id,
                'title' => $space->title,
                'categories' => $categories,
                'roles' => $roles,
            ];
        }

        return $result;
    }

    private function json(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
