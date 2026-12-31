<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms\Models;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseOrmObject;
use YTassy\Tycms\DB\ORM\Annotation\Field;
use YTassy\Tycms\DB\ORM\Annotation\FieldType;
use YTassy\Tycms\DB\ORM\Annotation\Table;

#[Table('lms_orders', 'id')]
class LmsOrder extends BaseOrmObject
{
    #[Field('id', FieldType::INT, autoIncrement: true)]
    public int $id;

    #[Field('space_id', FieldType::INT)]
    public int $space_id;

    #[Field('user_id', FieldType::INT, nullable: true)]
    public ?int $user_id;

    #[Field('buyer_email', FieldType::STRING, nullable: true)]
    public ?string $buyer_email;

    #[Field('course_id', FieldType::INT)]
    public int $course_id;

    #[Field('status', FieldType::STRING)]
    public string $status;

    #[Field('amount', FieldType::FLOAT)]
    public float $amount;

    #[Field('currency', FieldType::STRING)]
    public string $currency;

    #[Field('discount_code', FieldType::STRING, nullable: true)]
    public ?string $discount_code;

    #[Field('discount_amount', FieldType::FLOAT, nullable: true)]
    public ?float $discount_amount;

    #[Field('provider', FieldType::STRING, nullable: true)]
    public ?string $provider;

    #[Field('provider_ref', FieldType::STRING, nullable: true)]
    public ?string $provider_ref;

    #[Field('invoice_ref', FieldType::STRING, nullable: true)]
    public ?string $invoice_ref;

    #[Field('paid_at', FieldType::DATETIME, nullable: true)]
    public ?\DateTimeImmutable $paid_at;

    #[Field('access_until', FieldType::DATETIME, nullable: true)]
    public ?\DateTimeImmutable $access_until;

    #[Field('note', FieldType::TEXT, nullable: true)]
    public ?string $note;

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
