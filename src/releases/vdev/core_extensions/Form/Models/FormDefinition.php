<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Models;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseOrmObject;
use YTassy\Tycms\DB\ORM\Annotation\Field;
use YTassy\Tycms\DB\ORM\Annotation\FieldType;
use YTassy\Tycms\DB\ORM\Annotation\Table;

/**
 * Identité administrative d'un formulaire.
 *
 * Le contenu du formulaire n'est pas ici : `published_version_id` et
 * `draft_version_id` désignent les versions concernées. Ces pointeurs restent
 * nuls tant que la version correspondante n'existe pas.
 */
#[Table('form_definitions', 'id')]
final class FormDefinition extends BaseOrmObject
{
    #[Field('id', FieldType::INT, autoIncrement: true)]
    public int $id;

    #[Field('space_id', FieldType::INT)]
    public int $space_id;

    #[Field('admin_title')]
    public string $admin_title;

    #[Field('status')]
    public string $status = 'active';

    #[Field('published_version_id', FieldType::INT, nullable: true)]
    public ?int $published_version_id = null;

    #[Field('draft_version_id', FieldType::INT, nullable: true)]
    public ?int $draft_version_id = null;

    #[Field('created_by', FieldType::INT, nullable: true)]
    public ?int $created_by = null;

    #[Field('updated_by', FieldType::INT, nullable: true)]
    public ?int $updated_by = null;

    #[Field('created', FieldType::DATETIME)]
    public \DateTimeImmutable $created;

    #[Field('updated', FieldType::DATETIME, nullable: true)]
    public ?\DateTimeImmutable $updated = null;

    #[Field('archived_at', FieldType::DATETIME, nullable: true)]
    public ?\DateTimeImmutable $archived_at = null;
}
