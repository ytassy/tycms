<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Models;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseOrmObject;
use YTassy\Tycms\DB\ORM\Annotation\Field;
use YTassy\Tycms\DB\ORM\Annotation\FieldType;
use YTassy\Tycms\DB\ORM\Annotation\Table;

#[Table('lms_categories', 'id')]
class LmsCategory extends BaseOrmObject
{
    #[Field('id', FieldType::INT, autoIncrement: true)]
    public int $id;

    #[Field('space_id', FieldType::INT)]
    public int $space_id;

    #[Field('parent_id', FieldType::INT, nullable: true)]
    public ?int $parent_id;

    #[Field('title', FieldType::JSON)]
    public mixed $title;

    #[Field('description', FieldType::JSON, nullable: true)]
    public mixed $description;

    #[Field('acceptance_message', FieldType::JSON, nullable: true)]
    public mixed $acceptance_message = null;

    #[Field('acceptance_lesson_template', FieldType::JSON, nullable: true)]
    public mixed $acceptance_lesson_template = null;

    #[Field('slug', FieldType::STRING, nullable: true)]
    public ?string $slug;

    #[Field('published', FieldType::BOOL)]
    public bool $published;

    #[Field('deleted_at', FieldType::DATETIME, nullable: true)]
    public ?\DateTimeImmutable $deleted_at = null;

    #[Field('ordering', FieldType::INT)]
    public int $ordering;

    #[Field('breadcrumb_menu_item_id', FieldType::INT, nullable: true)]
    public ?int $breadcrumb_menu_item_id;

    #[Field('breadcrumb_show_course', FieldType::BOOL)]
    public bool $breadcrumb_show_course;

    #[Field('breadcrumb_show_topic', FieldType::BOOL)]
    public bool $breadcrumb_show_topic;

    #[Field('breadcrumb_show_lesson', FieldType::BOOL)]
    public bool $breadcrumb_show_lesson;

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
