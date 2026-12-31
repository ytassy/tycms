<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Models;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseOrmObject;
use YTassy\Tycms\DB\ORM\Annotation\Field;
use YTassy\Tycms\DB\ORM\Annotation\FieldType;
use YTassy\Tycms\DB\ORM\Annotation\Table;

#[Table('lms_course_publications', 'id')]
class LmsCoursePublication extends BaseOrmObject
{
    #[Field('id', FieldType::INT, autoIncrement: true)]
    public int $id;

    #[Field('course_id', FieldType::INT)]
    public int $course_id;

    #[Field('space_id', FieldType::INT)]
    public int $space_id;

    #[Field('category_id', FieldType::INT)]
    public int $category_id;

    #[Field('access_role_id', FieldType::INT, nullable: true)]
    public ?int $access_role_id;

    #[Field('ordering', FieldType::INT)]
    public int $ordering;

    #[Field('legacy_category_id', FieldType::INT, nullable: true)]
    public ?int $legacy_category_id;

    #[Field('created', FieldType::DATETIME)]
    public \DateTimeImmutable $created;

    #[Field('modified', FieldType::DATETIME)]
    public \DateTimeImmutable $modified;
}
