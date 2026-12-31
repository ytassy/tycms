<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Helpers;

use DateTimeImmutable;
use DateTimeZone;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Acl\Roles;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;

/**
 * Rend les anciens marqueurs de leçon au moment de l'affichage.
 *
 * Les marqueurs sont conservés en base par l'import. Ce formateur ne rend que
 * les marqueurs reconnus ; les briques réutilisables (notes, liens, vidéos,
 * onglets, impression) sont déléguées aux shortcodes Core, tandis que les
 * inclusions, l'acceptation et les accès LMS restent évalués ici.
 */
class LmsLessonFormatter extends BaseHelper
{
    use TraitLmsHelpers;

    /**
     * @param list<int> $seen leçons déjà rendues, pour couper les cycles
     * @param list<array<int>>|null $sectionBuilderFilter filtre [LESSON,...,sb]
     */
    public function format(
        object $mainLesson,
        int $spaceId,
        string $locale,
        bool $insideAllLessons = false,
        ?array $sectionBuilderFilter = null,
        array $seen = [],
    ): string {
        $mainId = (int) ($mainLesson->id ?? 0);
        if ($mainId === 0 || in_array($mainId, $seen, true)) {
            return '';
        }
        $seen[] = $mainId;
        $course = $this->courseFromLesson($mainLesson);
        $ownerSpaceId = (int) ($course->space_id ?? $spaceId);
        $locked = $this->coursePaymentLocked($course, $spaceId);
        $programme = null;
        $getProgramme = function () use (&$programme, $course, $ownerSpaceId, $locale, $locked): array {
            return $programme ??= $this->visibleProgramme((int) $course->id, $ownerSpaceId, $locale, $locked);
        };
        $html = $this->lmsPublicHelper->localized($mainLesson->content, $locale);
        $notes = [];
        $hasAllLessonMarker = false;

        $html = $this->applyUserShortCodes($html);
        $html = $this->applyLessonIncludes(
            $html,
            $course,
            $ownerSpaceId,
            $spaceId,
            $locale,
            $insideAllLessons,
            $seen,
        );
        $html = $this->applyAccessFilters($html, $ownerSpaceId);
        $html = $this->convertPrintVisibility($html);
        $html = $this->convertLessonButtons($html, $spaceId, $locale);
        $html = $this->convertPrintButtons($html);
        $html = $this->convertAllLessons($html, $mainId, $course, $ownerSpaceId, $spaceId, $locale, $insideAllLessons, $seen, $getProgramme, $hasAllLessonMarker);
        $html = $this->convertExternalLinks($html, $ownerSpaceId);
        $html = $this->convertMedia($html, $ownerSpaceId);
        $html = $this->removeUnsupported($html);
        $html = $this->collectNotes($html, $notes, $ownerSpaceId);
        $html = $this->acceptanceButton($html, $mainLesson, $spaceId);
        $html = $this->acceptanceConditions($html, $mainLesson);
        $html = $this->acceptedDates($html, $mainLesson, $spaceId);
        $html = $this->convertContents(
            $html,
            $mainLesson,
            $course,
            $ownerSpaceId,
            $spaceId,
            $locale,
            $getProgramme,
        );
        $html = $this->convertSectionBuilders(
            $html,
            $insideAllLessons,
            $sectionBuilderFilter,
        );
        $html = $this->stripSectionBuilderMarkers($html);

        if ($notes !== []) {
            $html .= '<div class="tycms-notes"><hr><ol>'
                . implode('', array_map(static fn(string $note): string => '<li>' . $note . '</li>', $notes))
                . '</ol></div>';
        }

        return $html;
    }

    private function applyUserShortCodes(string $html): string
    {
        if (preg_match('/\{(?:USER|VAR)_[a-z0-9_]+\}/i', $html) !== 1) {
            return $html;
        }

        $user = $this->extensionServices->users()->getUser();
        $firstName = trim((string) ($user->first_name ?? ''));
        $lastName = trim((string) ($user->last_name ?? ''));
        $values = [
            'name' => trim($firstName . ' ' . $lastName),
            'email' => (string) ($user->email ?? ''),
            'id' => (string) ($user->id ?? ''),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'jc_prenom' => $firstName,
            'jc_nom' => $lastName,
        ];

        return preg_replace_callback(
            '/\{(USER|VAR)_([a-z0-9_]+)\}/i',
            static function (array $match) use ($values): string {
                if (strtoupper($match[1]) !== 'USER') {
                    return $match[0];
                }

                $key = strtolower($match[2]);
                if (!array_key_exists($key, $values)) {
                    return $match[0];
                }

                return htmlspecialchars($values[$key], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            },
            $html,
        ) ?? $html;
    }

    private function courseFromLesson(object $lesson): object
    {
        return (object) [
            'id' => (int) $lesson->course_id,
            'space_id' => (int) $lesson->owner_space_id,
            'price' => (float) ($lesson->price ?? 0),
            'publication_role_id' => $lesson->publication_role_id ?? null,
            'slug' => (string) ($lesson->course_slug ?? ''),
            'title' => $lesson->course_title ?? '',
            'category_id' => (int) ($lesson->category_id ?? 0),
        ];
    }

    private function coursePaymentLocked(object $course, int $spaceId): bool
    {
        $access = $this->lmsPublicHelper->accessFor(
            (object) ['id' => (int) $course->id, 'price' => (float) $course->price],
            (object) ['access_role_id' => $course->publication_role_id ?? null],
            $spaceId,
        );

        return ($access['reason'] ?? null) === 'payment';
    }

    /**
     * Programme du cours filtré par rôles et présence de contenu.
     *
     * Les leçons verrouillées par le paiement restent listées ; l'appelant
     * décide de les inclure ou de les signaler.
     */
    private function visibleProgramme(int $courseId, int $ownerSpaceId, string $locale, bool $locked): array
    {
        $topics = [];
        foreach ($this->lmsPublicHelper->programme($courseId) as $group) {
            $topic = $group['topic'];
            if (!$this->holdsRole($topic->access_role_id ?? null, $ownerSpaceId)) {
                continue;
            }

            $lessons = [];
            foreach ($group['lessons'] as $lesson) {
                if (!$this->holdsRole($lesson->access_role_id ?? null, $ownerSpaceId)) {
                    continue;
                }
                if (!($lesson->has_content ?? true)) {
                    continue;
                }
                $lesson->locked = $locked && ($lesson->lesson_type ?? null) === 'paid';
                $lessons[] = $lesson;
            }

            if ($lessons !== []) {
                $topics[] = ['topic' => $topic, 'lessons' => $lessons];
            }
        }

        return $topics;
    }

    private function holdsRole(mixed $roleId, int $spaceId): bool
    {
        if ($roleId === null || $roleId === '' || (int) $roleId === 0) {
            return true;
        }

        return $this->extensionServices->acl()->hasGlobalRole((int) $roleId, $spaceId);
    }

    protected function roleForViewlevel(int $viewlevelId, int $spaceId): ?int
    {
        if ($viewlevelId <= 1) {
            return null;
        }
        if ($viewlevelId === 2) {
            return Roles::ROLE_USER;
        }

        $spaceIds = $this->extensionServices->spaces()->getSpaceIdsWithParents($spaceId);
        if ($spaceIds === []) {
            return null;
        }

        $placeholders = implode(',', array_fill(0, count($spaceIds), '%'));
        $row = $this->db->selectOneOrNull(
            'SELECT id FROM acl_roles WHERE description LIKE % AND space_id IN (' . $placeholders
            . ') ORDER BY space_id DESC LIMIT 1',
            ['%[lms-viewlevel:' . $viewlevelId . ']%', ...$spaceIds],
        );

        return $row === null ? null : (int) $row->id;
    }

    private function hasViewlevelAccess(?int $viewlevelId, int $spaceId): bool
    {
        $viewlevelId = (int) ($viewlevelId ?? 1);
        if ($viewlevelId <= 1) {
            return true;
        }
        if ($viewlevelId === 2) {
            return $this->holdsRole(Roles::ROLE_USER, $spaceId);
        }

        $roleId = $this->roleForViewlevel($viewlevelId, $spaceId);

        return $roleId !== null && $this->extensionServices->acl()->hasGlobalRole($roleId, $spaceId);
    }

    private function applyAccessFilters(string $html, int $ownerSpaceId): string
    {
        $html = preg_replace_callback(
            '~\[TEXT_AL([0-9]+)?\](.*?)(?:\[/TEXT_AL\]|\*\*/)~is',
            function (array $match) use ($ownerSpaceId): string {
                $level = $match[1] !== '' ? (int) $match[1] : null;
                return $this->hasViewlevelAccess($level, $ownerSpaceId) ? $match[2] : '';
            },
            $html,
        ) ?? $html;

        return preg_replace_callback(
            '~/\*\*([0-9]+)?(.*?)\*\*/~s',
            function (array $match) use ($ownerSpaceId): string {
                $level = $match[1] !== '' ? (int) $match[1] : null;
                return $this->hasViewlevelAccess($level, $ownerSpaceId) ? $match[2] : '';
            },
            $html,
        ) ?? $html;
    }

    private function convertPrintVisibility(string $html): string
    {
        $html = preg_replace(
            '~\[PRINT_ONLY\](.*?)\[/PRINT_ONLY\]~is',
            '[[PRINT_ONLY]]$1[[/PRINT_ONLY]]',
            $html,
        ) ?? $html;

        return preg_replace(
            '~\[NO_PRINT_ONLY\](.*?)\[/NO_PRINT_ONLY\]~is',
            '[[NO_PRINT_ONLY]]$1[[/NO_PRINT_ONLY]]',
            $html,
        ) ?? $html;
    }

    private function convertPrintButtons(string $html): string
    {
        return preg_replace_callback(
            '~\[PRINT_BTN(,([^,\]]+))?(,([^\]]+))?\]~i',
            static function (array $match): string {
                $class = trim($match[2] ?? '');
                $label = trim($match[4] ?? '');
                return '[[PRINT_BTN' . ($class !== '' ? ',' . $class : '') . ($label !== '' ? ',' . $label : '') . ']]';
            },
            $html,
        ) ?? $html;
    }

    private function convertLessonButtons(string $html, int $spaceId, string $locale): string
    {
        $html = preg_replace_callback(
            '~<(div|p)>\[LESSON_BTN\s*,\s*([0-9]+)\s*,\s*([^,\]]*)\s*,\s*([^\]]+)\]</\1>~is',
            function (array $match) use ($spaceId, $locale): string {
                $lesson = $this->findPublishedLessonByLegacy((int) $match[2], $spaceId);
                if ($lesson === null || !$this->publishedLessonAccessible($lesson, $spaceId)) {
                    return '';
                }

                $label = trim($match[4]) !== ''
                    ? html_entity_decode($match[4], ENT_QUOTES | ENT_HTML5, 'UTF-8')
                    : $this->lmsPublicHelper->localized($lesson->title, $locale);
                $class = trim($match[3]);
                return '<a href="' . htmlspecialchars(
                    $this->lmsPublicHelper->lessonUrl($locale, (int) $lesson->id, (string) $lesson->slug),
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8',
                ) . '"' . ($class !== '' ? ' class="' . htmlspecialchars($class, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"' : '')
                    . '>' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</a>';
            },
            $html,
        ) ?? $html;

        return preg_replace_callback(
            '~<(div|p)>\[COURSE_BTN\s*,\s*([0-9]+)\s*,\s*([^,\]]*)\s*,\s*([^\]]+)\]</\1>~is',
            function (array $match) use ($spaceId, $locale): string {
                $course = $this->findPublishedCourseByLegacy((int) $match[2], $spaceId);
                if ($course === null || !$this->publishedCourseAccessible($course, $spaceId)) {
                    return '';
                }

                $label = trim($match[4]) !== ''
                    ? html_entity_decode($match[4], ENT_QUOTES | ENT_HTML5, 'UTF-8')
                    : $this->lmsPublicHelper->localized($course->title, $locale);
                $class = trim($match[3]);
                return '<a href="' . htmlspecialchars(
                    $this->lmsPublicHelper->courseUrl($locale, (int) $course->id, (string) $course->slug),
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8',
                ) . '"' . ($class !== '' ? ' class="' . htmlspecialchars($class, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"' : '')
                    . '>' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</a>';
            },
            $html,
        ) ?? $html;
    }

    private function convertExternalLinks(string $html, int $ownerSpaceId): string
    {
        return preg_replace_callback(
            '~<(div|p)>\[(YT|URL|EXT)(?:_AL([0-9]+)?)?\s*,\s*([^,\]]+)(?:,([^\]]*))?\]</\1>~is',
            function (array $match) use ($ownerSpaceId): string {
                if (!$this->hasViewlevelAccess($match[3] !== '' ? (int) $match[3] : null, $ownerSpaceId)) {
                    return '';
                }

                $url = trim($match[4]);
                $title = trim($match[5] ?? '');
                if ($title !== '' && str_starts_with($title, 'fa')) {
                    $title = '';
                }

                return '[[LINK,' . $url . ($title !== '' ? ',' . $title : '') . ']]';
            },
            $html,
        ) ?? $html;
    }

    private function convertMedia(string $html, int $ownerSpaceId): string
    {
        return preg_replace_callback(
            '~<(div|p)>\[(VIDEO|AUDIO)(?:_AL([0-9]+)?)?\s*,\s*([^,\]]+)(?:,[^\]]*)?\]</\1>~is',
            function (array $match) use ($ownerSpaceId): string {
                if (!$this->hasViewlevelAccess($match[3] !== '' ? (int) $match[3] : null, $ownerSpaceId)) {
                    return '';
                }

                $source = trim($match[4]);
                if (str_starts_with($source, 'sec_')) {
                    return '';
                }

                return '[[' . strtoupper($match[2]) . ',' . $source . ']]';
            },
            $html,
        ) ?? $html;
    }

    private function removeUnsupported(string $html): string
    {
        $html = preg_replace(
            '~<(div|p)>\s*\[(PAGE|MODULE|SURVEY)\s*(?:,[^\]]*)?\]\s*</\1>~is',
            '',
            $html,
        ) ?? $html;

        // Un marqueur d'inclusion imprimable ne doit jamais être réinjecté dans
        // une inclusion globale : on coupe la récursion plutôt que de recopier
        // le cours à l'intérieur de lui-même.
        $html = preg_replace('~\[ALL_LESSONS(?:\s*,[^\]]*)?\]~i', '', $html) ?? $html;

        return $html;
    }

    private function collectNotes(string $html, array &$notes, int $ownerSpaceId): string
    {
        if (!str_contains($html, '[NOTE')) {
            return $html;
        }

        return preg_replace_callback(
            '~\[NOTE(?:_AL([0-9]+)?)?\s*,\s*(.*?)\]~is',
            function (array $match) use (&$notes, $ownerSpaceId): string {
                if (!$this->hasViewlevelAccess($match[1] !== '' ? (int) $match[1] : null, $ownerSpaceId)) {
                    return '';
                }
                $notes[] = $match[2];
                return '<sup class="tycms-note-ref">' . count($notes) . '</sup>';
            },
            $html,
        ) ?? $html;
    }

    private function acceptanceButton(string $html, object $mainLesson, int $spaceId): string
    {
        if (!str_contains($html, '[ACCEPT_BTN')) {
            return $html;
        }

        $canAccept = $this->session->getUserId() !== null && (int) $this->session->getUserId() > 0;
        $accepted = $this->lessonIsAccepted($mainLesson);

        return preg_replace_callback(
            '~\[ACCEPT_BTN(?:,([^,\]]*))?(?:,([^,\]]*))?(?:,([^\]]*))?\]~i',
            function (array $match) use ($mainLesson, $canAccept, $accepted): string {
                if (!$canAccept || $accepted) {
                    return '';
                }
                $props = [
                    'lessonId' => (int) $mainLesson->id,
                    'buttonClass' => trim(html_entity_decode($match[1] ?? 'btn btn-primary', ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: 'btn btn-primary',
                    'buttonText' => trim(html_entity_decode($match[2] ?? "J'accepte", ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: "J'accepte",
                    'checkboxLabel' => trim(html_entity_decode($match[3] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                ];
                $json = json_encode($props, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                return '<div data-page-vue="lms/lesson-accept-self" data-page-props="'
                    . htmlspecialchars($json, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></div>';
            },
            $html,
        ) ?? $html;
    }

    private function acceptanceConditions(string $html, object $mainLesson): string
    {
        if (!str_contains($html, '[IF_ACCEPTED]') && !str_contains($html, '[IF_NOT_ACCEPTED]')) {
            return $html;
        }

        $accepted = $this->lessonIsAccepted($mainLesson);
        $html = preg_replace_callback(
            '~\[IF_ACCEPTED\](.*?)(?:\[/END\]|\[/IF_ACCEPTED\]|\*\*/)~is',
            static fn(array $match): string => $accepted ? $match[1] : '',
            $html,
        ) ?? $html;

        return preg_replace_callback(
            '~\[IF_NOT_ACCEPTED\](.*?)(?:\[/END\]|\[/IF_NOT_ACCEPTED\]|\*\*/)~is',
            static fn(array $match): string => $accepted ? '' : $match[1],
            $html,
        ) ?? $html;
    }

    private function acceptedDates(string $html, object $mainLesson, int $spaceId): string
    {
        if (!str_contains($html, '[ACCEPTED_DATE')) {
            return $html;
        }

        $acceptance = $this->acceptance($mainLesson);
        if ($acceptance === null) {
            return preg_replace('~\[ACCEPTED_DATE,[^\]]*\]~i', '', $html) ?? $html;
        }

        $date = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $acceptance->accepted_at, new DateTimeZone('UTC'));
        if ($date === false) {
            return preg_replace('~\[ACCEPTED_DATE,[^\]]*\]~i', '', $html) ?? $html;
        }

        $timezone = $this->spaceTimezone($spaceId);
        $date = $date->setTimezone($timezone);

        return preg_replace_callback(
            '~\[ACCEPTED_DATE,\s*([^\]]+)\]~i',
            static fn(array $match): string => $date->format($match[1]),
            $html,
        ) ?? $html;
    }

    private function spaceTimezone(int $spaceId): DateTimeZone
    {
        $user = $this->extensionServices->users()->getUser();
        if (is_object($user) && isset($user->timezone) && (string) $user->timezone !== '') {
            try {
                return new DateTimeZone((string) $user->timezone);
            } catch (\Exception) {
                // Repli sur le Space puis UTC.
            }
        }

        $space = $this->extensionServices->spaces()->getSpace($spaceId);
        $timezone = is_object($space) && isset($space->timezone) && (string) $space->timezone !== ''
            ? (string) $space->timezone : 'UTC';

        try {
            return new DateTimeZone($timezone);
        } catch (\Exception) {
            return new DateTimeZone('UTC');
        }
    }

    private function acceptance(object $lesson): ?object
    {
        $userId = (int) ($this->session->getUserId() ?? 0);
        if ($userId === 0) {
            return null;
        }

        $rows = $this->lmsPublicHelper->acceptancesForLessons($userId, [(int) $lesson->id]);

        return $rows[(int) $lesson->id] ?? null;
    }

    private function lessonIsAccepted(object $lesson): bool
    {
        return $this->acceptance($lesson) !== null;
    }

    protected function findPublishedLessonByLegacy(int $legacyId, int $spaceId): ?object
    {
        $row = $this->db->selectOneOrNull('SELECT id FROM lms_lessons WHERE legacy_id = %', [$legacyId]);
        if ($row === null) {
            return null;
        }

        return $this->lmsPublicHelper->publishedLesson((int) $row->id, $spaceId);
    }

    protected function findPublishedCourseByLegacy(int $legacyId, int $spaceId): ?object
    {
        $row = $this->db->selectOneOrNull('SELECT id FROM lms_courses WHERE legacy_id = %', [$legacyId]);
        if ($row === null) {
            return null;
        }

        return $this->lmsPublicHelper->publishedCourse((int) $row->id, $spaceId);
    }

    private function publishedLessonAccessible(object $lesson, int $spaceId): bool
    {
        if (!$this->holdsRole($lesson->topic_role_id ?? null, (int) $lesson->owner_space_id)) {
            return false;
        }
        if (!$this->holdsRole($lesson->lesson_role_id ?? null, (int) $lesson->owner_space_id)) {
            return false;
        }

        $access = $this->lmsPublicHelper->accessFor(
            (object) ['id' => (int) $lesson->course_id, 'price' => (float) ($lesson->price ?? 0)],
            (object) ['access_role_id' => $lesson->publication_role_id ?? null],
            $spaceId,
        );

        if (($access['reason'] ?? null) === 'role') {
            return false;
        }

        return !(($access['reason'] ?? null) === 'payment' && ($lesson->lesson_type ?? null) === 'paid');
    }

    private function publishedCourseAccessible(object $course, int $spaceId): bool
    {
        $access = $this->lmsPublicHelper->accessFor(
            (object) ['id' => (int) $course->id, 'price' => (float) ($course->price ?? 0)],
            (object) ['access_role_id' => $course->access_role_id ?? null],
            $spaceId,
        );

        return ($access['reason'] ?? null) !== 'role';
    }

    private function videoShortCode(string $video): string
    {
        $video = trim($video);
        if ($video === '' || str_starts_with($video, 'sec_')) {
            return '';
        }

        return '[[VIDEO,' . $video . ']]';
    }

    private function applyLessonIncludes(
        string $html,
        object $course,
        int $ownerSpaceId,
        int $spaceId,
        string $locale,
        bool $insideAllLessons,
        array $seen,
    ): string {
        return preg_replace_callback(
            '~<(div|p)>\s*\[LESSON\s*,\s*([0-9]+)\s*(?:,\s*([0-9\-\/]+))?\s*\]\s*</\1>~is',
            function (array $match) use ($spaceId, $locale, $insideAllLessons, $seen): string {
                $lesson = $this->findPublishedLessonByLegacy((int) $match[2], $spaceId);
                if ($lesson === null || !$this->publishedLessonAccessible($lesson, $spaceId)) {
                    return '';
                }

                $filter = null;
                if (($match[3] ?? '') !== '') {
                    $filter = array_map(
                        static fn(string $group): array => array_map('intval', explode('-', $group)),
                        explode('/', $match[3]),
                    );
                }

                $video = $this->videoShortCode((string) ($lesson->video_url ?? ''));
                return $video . $this->format(
                    $lesson,
                    $spaceId,
                    $locale,
                    $insideAllLessons,
                    $filter,
                    $seen,
                );
            },
            $html,
        ) ?? $html;
    }

    private function convertAllLessons(
        string $html,
        int $mainId,
        object $course,
        int $ownerSpaceId,
        int $spaceId,
        string $locale,
        bool $insideAllLessons,
        array $seen,
        callable $getProgramme,
        bool &$hasAllLessonMarker,
    ): string {
        if (!str_contains($html, '[ALL_LESSONS')) {
            return $html;
        }

        return preg_replace_callback(
            '~<(div|p)>\s*\[ALL_LESSONS\s*(?:,\s*([0-9]+))?\s*(?:,\s*([0-9]+))?\s*\]\s*</\1>~is',
            function (array $match) use ($mainId, $ownerSpaceId, $spaceId, $locale, $insideAllLessons, $seen, $getProgramme, &$hasAllLessonMarker): string {
                if ($insideAllLessons) {
                    return '';
                }
                $hasAllLessonMarker = true;
                $html = ((int) ($match[2] ?? 0)) === 1 ? '[[PRINT_BTN]]' : '';
                $superRole = $this->roleForViewlevel(6, $ownerSpaceId);

                foreach ($getProgramme() as $group) {
                    $lessons = [];
                    foreach ($group['lessons'] as $lesson) {
                        if ((int) $lesson->id === $mainId) {
                            continue;
                        }
                        if (!($lesson->in_all_lessons ?? false)) {
                            continue;
                        }
                        if ($lesson->has_all_lessons ?? false) {
                            continue;
                        }
                        if ($superRole !== null && (int) ($lesson->access_role_id ?? 0) === $superRole) {
                            continue;
                        }
                        if (!empty($lesson->locked)) {
                            continue;
                        }
                        $lessons[] = $lesson;
                    }

                    if ($lessons === []) {
                        continue;
                    }

                    $html .= '<h2 class="all-lessons-topic-title">'
                        . htmlspecialchars($this->lmsPublicHelper->localized($group['topic']->title, $locale), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                        . '</h2>';

                    foreach ($lessons as $lesson) {
                        $row = $this->lmsPublicHelper->publishedLesson((int) $lesson->id, $spaceId);
                        if ($row === null) {
                            continue;
                        }
                        $html .= '<h3 id="lesson-' . (int) $lesson->id . '" class="all-lessons-lesson-title">'
                            . htmlspecialchars($this->lmsPublicHelper->localized($lesson->title, $locale), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                            . '</h3>';
                        $html .= $this->format($row, $spaceId, $locale, true, null, $seen);
                    }
                }

                return $html;
            },
            $html,
        ) ?? $html;
    }

    private function convertContents(
        string $html,
        object $mainLesson,
        object $course,
        int $ownerSpaceId,
        int $spaceId,
        string $locale,
        callable $getProgramme,
    ): string {
        if (!str_contains($html, '[CONTENTS')) {
            return $html;
        }

        return preg_replace_callback(
            '~<(div|p)>\s*\[CONTENTS\s*(?:,\s*([0-9]+))?\s*(?:,\s*([0-9]+))?\s*\]\s*</\1>~is',
            function (array $match) use ($course, $ownerSpaceId, $spaceId, $locale, $getProgramme): string {
                $forAll = ($match[2] ?? '') !== '' ? (int) $match[2] : 1;
                $legacyCourseId = ($match[3] ?? '') !== '' ? (int) $match[3] : null;

                if ($legacyCourseId === null) {
                    $programme = $getProgramme();
                    $targetOwner = $ownerSpaceId;
                    $locked = $this->coursePaymentLocked($course, $spaceId);
                } else {
                    $target = $this->findPublishedCourseByLegacy($legacyCourseId, $spaceId);
                    if ($target === null || !$this->publishedCourseAccessible($target, $spaceId)) {
                        return '';
                    }
                    $programme = $this->visibleProgramme(
                        (int) $target->id,
                        (int) $target->space_id,
                        $locale,
                        $this->coursePaymentLocked(
                            (object) [
                                'id' => (int) $target->id,
                                'price' => (float) ($target->price ?? 0),
                                'publication_role_id' => $target->access_role_id ?? null,
                            ],
                            $spaceId,
                        ),
                    );
                    $targetOwner = (int) $target->space_id;
                    $locked = $this->coursePaymentLocked(
                        (object) [
                            'id' => (int) $target->id,
                            'price' => (float) ($target->price ?? 0),
                            'publication_role_id' => $target->access_role_id ?? null,
                        ],
                        $spaceId,
                    );
                }

                return $this->buildContents($programme, $forAll !== 0, $targetOwner, $spaceId, $locale, $locked);
            },
            $html,
        ) ?? $html;
    }

    private function buildContents(array $programme, bool $forAllLessonsMarker, int $ownerSpaceId, int $spaceId, string $locale, bool $locked): string
    {
        $superRole = $this->roleForViewlevel(6, $ownerSpaceId);
        $topicsHtml = '';

        foreach ($programme as $group) {
            $lessonsHtml = '';
            foreach ($group['lessons'] as $lesson) {
                if ($superRole !== null && (int) ($lesson->access_role_id ?? 0) === $superRole) {
                    continue;
                }
                if ($forAllLessonsMarker) {
                    if (!($lesson->in_all_lessons ?? false) || ($lesson->has_all_lessons ?? false)) {
                        continue;
                    }
                }

                $title = htmlspecialchars(
                    $this->lmsPublicHelper->localized($lesson->title, $locale),
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8',
                );
                $lessonLocked = $locked && ($lesson->lesson_type ?? null) === 'paid';

                if ($lessonLocked) {
                    $lessonsHtml .= '<li><span>' . $title
                        . ' <i class="fa-solid fa-lock" aria-hidden="true"></i></span></li>';
                } else {
                    $url = htmlspecialchars(
                        $this->lmsPublicHelper->lessonUrl($locale, (int) $lesson->id, (string) ($lesson->slug ?? '')),
                        ENT_QUOTES | ENT_SUBSTITUTE,
                        'UTF-8',
                    );
                    $lessonsHtml .= '<li><a href="' . $url . '">' . $title . '</a></li>';
                }
            }

            if ($lessonsHtml === '') {
                continue;
            }

            $topicsHtml .= '<li><b>'
                . htmlspecialchars($this->lmsPublicHelper->localized($group['topic']->title, $locale), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</b><ul>' . $lessonsHtml . '</ul></li>';
        }

        return $topicsHtml === '' ? '' : '<ul>' . $topicsHtml . '</ul>';
    }

    private function convertSectionBuilders(string $html, bool $insideAllLessons, ?array $sectionBuilderFilter): string
    {
        if (!str_contains($html, '[SECTION_BUILDER')) {
            return $html;
        }

        $sbMatchIndex = -1;

        return preg_replace_callback(
            '~<(div|p)>\s*\[SECTION_BUILDER\s*,\s*(h3|h4|h5|h6|h7)\s*((?:,[^,\]]+)+)\]\s*</\1>(.+?)<(div|p)>\s*\[/SECTION_BUILDER\]\s*</\5>~is',
            function (array $match) use ($insideAllLessons, $sectionBuilderFilter, &$sbMatchIndex): string {
                $sbMatchIndex++;
                $filter = null;
                if ($sectionBuilderFilter !== null) {
                    $filter = $sectionBuilderFilter[$sbMatchIndex] ?? null;
                    if (is_array($filter) && $filter === []) {
                        $filter = null;
                    }
                }

                $titleTag = $match[2];
                $options = array_values(array_filter(array_map('trim', explode(',', $match[3]))));

                return $this->buildSection($match[4], $titleTag, $options, $insideAllLessons, $filter);
            },
            $html,
        ) ?? $html;
    }

    private function stripSectionBuilderMarkers(string $html): string
    {
        return preg_replace(
            '~\[SB_?(?:NOT_)?[0-9](?:,[0-9]+)*\]|\[/SB[^\]]*\]|\[SECTION_BUILDER[^\]]*\]|\[/SECTION_BUILDER\]|\[CONTENTS(?:,[^\]]*)?\]~i',
            '',
            $html,
        ) ?? $html;
    }

    private function buildSection(
        string $modelHtml,
        string $titleTag,
        array $options,
        bool $insideAllLessons,
        ?array $filterSectionIndexes,
    ): string {
        if ($filterSectionIndexes !== null && $filterSectionIndexes === []) {
            $filterSectionIndexes = null;
        }

        $doOnlyFlatPrint = $insideAllLessons
            || ($filterSectionIndexes !== null && count($filterSectionIndexes) === 1);
        $sections = $this->getSections($modelHtml, $options, $filterSectionIndexes);

        $flat = '';
        foreach ($sections as $section) {
            $flat .= '<' . $titleTag . '>' . $section['titleHtml'] . '</' . $titleTag . '>'
                . $section['html'];
        }

        if ($doOnlyFlatPrint) {
            return '<div class="section-builder">' . $flat . '</div>';
        }

        $prefix = 'lms-section-' . bin2hex(random_bytes(6));
        $nav = '';
        $panes = '';
        foreach ($sections as $index => $section) {
            $id = $prefix . '-' . ($index + 1);
            $active = $index === 0;
            $nav .= '<li class="nav-item" role="presentation"><button class="nav-link' . ($active ? ' active' : '')
                . '" id="' . $id . '-tab" data-bs-toggle="tab" data-bs-target="#' . $id
                . '" type="button" role="tab" aria-controls="' . $id . '" aria-selected="'
                . ($active ? 'true' : 'false') . '">' . $section['shortTitleHtml'] . '</button></li>';
            $panes .= '<div class="tab-pane fade' . ($active ? ' show active' : '') . '" id="' . $id
                . '" role="tabpanel" aria-labelledby="' . $id . '-tab">'
                . '<' . $titleTag . '>' . $section['titleHtml'] . '</' . $titleTag . '>'
                . $section['html'] . '</div>';
        }

        return '<div class="section-builder print-only">' . $flat . '</div>'
            . '<div class="section-builder d-print-none"><ul class="nav nav-tabs" role="tablist">'
            . $nav . '</ul><div class="tab-content">' . $panes . '</div></div>';
    }

    private function getSections(string $modelHtml, array $options, ?array $filterSectionIndexes): array
    {
        $options = array_values($options);
        $colors = [];
        for ($i = 0; $i < count($options); $i++) {
            if (preg_match('/^(#[0-9A-Fa-f]{3}(?:[0-9A-Fa-f]{3})?)(.*)$/s', trim($options[$i]), $matches)) {
                $colors[$i] = $matches[1];
                $options[$i] = trim($matches[2]);
            } else {
                $colors[$i] = '';
                $options[$i] = trim($options[$i]);
            }
        }

        preg_match_all('/\[SB_?(NOT)?_?[0-9](?:,[0-9]+)*\]/i', $modelHtml, $matches);
        $allMarkers = array_values(array_unique($matches[0]));
        $regs = [];
        foreach ($allMarkers as $marker) {
            if (!preg_match('/([0-9,]+)\]/', $marker, $numMatch)) {
                continue;
            }
            $regs[] = [
                'reg' => '/' . preg_quote($marker, '/') . '(.+?)\[\/' . preg_quote(substr($marker, 1), '/') . '/is',
                'nums' => explode(',', $numMatch[1]),
                'not' => str_contains($marker, 'NOT'),
            ];
        }

        $sections = [];
        foreach ($options as $ioption => $option) {
            if ($filterSectionIndexes !== null && !in_array($ioption + 1, $filterSectionIndexes, true)) {
                continue;
            }

            $index = $ioption + 1;
            $color = $colors[$ioption];
            $sectionHtml = $modelHtml;

            foreach ($regs as $reg) {
                $sectionHtml = preg_replace_callback(
                    $reg['reg'],
                    function (array $match) use ($index, $reg, $color): string {
                        $same = in_array((string) $index, $reg['nums'], true);
                        if ($reg['not'] === $same) {
                            return '';
                        }

                        $content = $match[1];
                        if ($reg['not'] === false && $color !== '') {
                            $content = $this->wrapWordsInSpans($content, 'color:' . $color . ';');
                        }

                        return $content;
                    },
                    $sectionHtml,
                    -1,
                ) ?? $sectionHtml;
            }

            $sectionHtml = preg_replace('/<li[^>]*>\s*<\/li>/si', '', $sectionHtml) ?? $sectionHtml;
            $sectionHtml = preg_replace('/<p[^>]*>\s*<\/p>/si', '', $sectionHtml) ?? $sectionHtml;
            $titles = explode('|', $option);
            $sections[] = [
                'titleHtml' => htmlspecialchars(
                    html_entity_decode($titles[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8',
                ),
                'shortTitleHtml' => htmlspecialchars(
                    html_entity_decode($titles[1] ?? $titles[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8',
                ),
                'html' => $sectionHtml,
            ];
        }

        return $sections;
    }

    private function wrapWordsInSpans(string $html, string $style): string
    {
        $parts = preg_split('/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html;
        }

        foreach ($parts as &$part) {
            if ($part === '' || $part[0] === '<') {
                continue;
            }
            $part = '<span style="' . $style . '">' . $part . '</span>';
        }
        unset($part);

        return implode('', $parts);
    }
}
