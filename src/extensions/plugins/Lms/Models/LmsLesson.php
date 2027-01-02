<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Models;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseOrmObject;
use YTassy\Tycms\DB\ORM\Annotation\Field;
use YTassy\Tycms\DB\ORM\Annotation\FieldType;
use YTassy\Tycms\DB\ORM\Annotation\Table;

#[Table('lms_lessons', 'id')]
class LmsLesson extends BaseOrmObject
{
    #[Field('id', FieldType::INT, autoIncrement: true)]
    public int $id;

    #[Field('course_id', FieldType::INT)]
    public int $course_id;

    #[Field('topic_id', FieldType::INT)]
    public int $topic_id;

    #[Field('title', FieldType::JSON)]
    public mixed $title;

    #[Field('slug', FieldType::STRING)]
    public string $slug;

    #[Field('content_type', FieldType::STRING)]
    public string $content_type;

    #[Field('content', FieldType::JSON, nullable: true)]
    public mixed $content;

    #[Field('content_markdown', FieldType::JSON, nullable: true)]
    public mixed $content_markdown = null;

    #[Field('keep_note', FieldType::TEXT, nullable: true)]
    public ?string $keep_note = null;

    #[Field('page_id', FieldType::INT, nullable: true)]
    public ?int $page_id;

    #[Field('video_url', FieldType::STRING, nullable: true)]
    public ?string $video_url;

    #[Field('lesson_type', FieldType::STRING)]
    public string $lesson_type;

    #[Field('required_lesson_ids', FieldType::JSON, nullable: true)]
    public mixed $required_lesson_ids;

    #[Field('access_role_id', FieldType::INT, nullable: true)]
    public ?int $access_role_id;

    #[Field('in_all_lessons', FieldType::BOOL)]
    public bool $in_all_lessons;

    #[Field('published', FieldType::BOOL)]
    public bool $published;

    #[Field('deleted_at', FieldType::DATETIME, nullable: true)]
    public ?\DateTimeImmutable $deleted_at = null;

    #[Field('ordering', FieldType::INT)]
    public int $ordering;

    #[Field('legacy_id', FieldType::INT, nullable: true)]
    public ?int $legacy_id;

    #[Field('created_by', FieldType::INT)]
    public int $created_by;

    #[Field('created', FieldType::DATETIME)]
    public \DateTimeImmutable $created;

    #[Field('modified_by', FieldType::INT)]
    public int $modified_by;

    #[Field('modified', FieldType::DATETIME)]
    public \DateTimeImmutable $modified;
}
