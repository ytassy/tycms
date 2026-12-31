<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Models;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseOrmObject;
use YTassy\Tycms\DB\ORM\Annotation\Field;
use YTassy\Tycms\DB\ORM\Annotation\FieldType;
use YTassy\Tycms\DB\ORM\Annotation\Table;

#[Table('lms_lesson_acceptances', 'id')]
class LmsLessonAcceptance extends BaseOrmObject
{
    #[Field('id', FieldType::INT, autoIncrement: true)]
    public int $id;

    #[Field('user_id', FieldType::INT)]
    public int $user_id;

    #[Field('lesson_id', FieldType::INT)]
    public int $lesson_id;

    #[Field('accepted_at', FieldType::DATETIME)]
    public \DateTimeImmutable $accepted_at;

    #[Field('content_hash', FieldType::STRING, nullable: true)]
    public ?string $content_hash;

    #[Field('ip_hash', FieldType::STRING, nullable: true)]
    public ?string $ip_hash;

    #[Field('user_agent', FieldType::STRING, nullable: true)]
    public ?string $user_agent;

    #[Field('data', FieldType::JSON, nullable: true)]
    public mixed $data;
}
