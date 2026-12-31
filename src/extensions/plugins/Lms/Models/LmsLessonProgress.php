<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Models;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseOrmObject;
use YTassy\Tycms\DB\ORM\Annotation\Field;
use YTassy\Tycms\DB\ORM\Annotation\FieldType;
use YTassy\Tycms\DB\ORM\Annotation\Table;

#[Table('lms_lesson_progress', 'id')]
class LmsLessonProgress extends BaseOrmObject
{
    #[Field('id', FieldType::INT, autoIncrement: true)]
    public int $id;

    #[Field('user_id', FieldType::INT)]
    public int $user_id;

    #[Field('lesson_id', FieldType::INT)]
    public int $lesson_id;

    #[Field('status', FieldType::INT)]
    public int $status;

    #[Field('completed_at', FieldType::DATETIME, nullable: true)]
    public ?\DateTimeImmutable $completed_at;

    #[Field('created', FieldType::DATETIME)]
    public \DateTimeImmutable $created;

    #[Field('updated', FieldType::DATETIME)]
    public \DateTimeImmutable $updated;
}
