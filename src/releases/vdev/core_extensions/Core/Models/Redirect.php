<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Models;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseOrmObject;
use YTassy\Tycms\DB\ORM\Annotation\Field;
use YTassy\Tycms\DB\ORM\Annotation\FieldType;
use YTassy\Tycms\DB\ORM\Annotation\Table;

#[Table('redirects', 'id')]
class Redirect extends BaseOrmObject
{
    #[Field('id', FieldType::INT, autoIncrement: true)]
    public int $id;

    #[Field('space_id', FieldType::INT)]
    public int $space_id;

    #[Field('source_path')]
    public string $source_path;

    #[Field('source_hash')]
    public string $source_hash;

    #[Field('target_path')]
    public string $target_path;

    #[Field('status_code', FieldType::INT)]
    public int $status_code;

    #[Field('active', FieldType::BOOL)]
    public bool $active;

    #[Field('hits', FieldType::INT)]
    public int $hits;

    #[Field('last_hit_at', FieldType::DATETIME, nullable: true)]
    public ?\DateTimeImmutable $last_hit_at;

    #[Field('created_by', FieldType::INT)]
    public int $created_by;

    #[Field('created', FieldType::DATETIME)]
    public \DateTimeImmutable $created;

    #[Field('modified_by', FieldType::INT)]
    public int $modified_by;

    #[Field('modified', FieldType::DATETIME)]
    public \DateTimeImmutable $modified;
}
