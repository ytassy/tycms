<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Models;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseOrmObject;
use YTassy\Tycms\DB\ORM\Annotation\Field;
use YTassy\Tycms\DB\ORM\Annotation\FieldType;
use YTassy\Tycms\DB\ORM\Annotation\Table;

#[Table('lms_topics', 'id')]
class LmsTopic extends BaseOrmObject
{
    #[Field('id', FieldType::INT, autoIncrement: true)]
    public int $id;

    #[Field('course_id', FieldType::INT)]
    public int $course_id;

    #[Field('title', FieldType::JSON)]
    public mixed $title;

    #[Field('description', FieldType::JSON, nullable: true)]
    public mixed $description;

    #[Field('access_role_id', FieldType::INT, nullable: true)]
    public ?int $access_role_id;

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
