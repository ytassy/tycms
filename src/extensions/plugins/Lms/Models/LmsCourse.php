<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Models;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseOrmObject;
use YTassy\Tycms\DB\ORM\Annotation\Field;
use YTassy\Tycms\DB\ORM\Annotation\FieldType;
use YTassy\Tycms\DB\ORM\Annotation\Table;

#[Table('lms_courses', 'id')]
class LmsCourse extends BaseOrmObject
{
    #[Field('id', FieldType::INT, autoIncrement: true)]
    public int $id;

    #[Field('space_id', FieldType::INT)]
    public int $space_id;

    #[Field('title', FieldType::JSON)]
    public mixed $title;

    #[Field('slug', FieldType::STRING)]
    public string $slug;

    #[Field('short_description', FieldType::JSON, nullable: true)]
    public mixed $short_description;

    #[Field('description', FieldType::JSON, nullable: true)]
    public mixed $description;

    #[Field('image', FieldType::STRING, nullable: true)]
    public ?string $image;

    #[Field('video_url', FieldType::STRING, nullable: true)]
    public ?string $video_url;

    #[Field('price', FieldType::FLOAT)]
    public float $price;

    #[Field('sale_price', FieldType::FLOAT, nullable: true)]
    public ?float $sale_price;

    #[Field('currency', FieldType::STRING)]
    public string $currency;

    #[Field('featured', FieldType::BOOL)]
    public bool $featured;

    #[Field('published', FieldType::BOOL)]
    public bool $published;

    #[Field('deleted_at', FieldType::DATETIME, nullable: true)]
    public ?\DateTimeImmutable $deleted_at = null;

    #[Field('ordering', FieldType::INT)]
    public int $ordering;

    #[Field('required_lesson_ids', FieldType::JSON, nullable: true)]
    public mixed $required_lesson_ids = null;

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
