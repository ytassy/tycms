<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Models;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseOrmObject;
use YTassy\Tycms\DB\ORM\Annotation\Field;
use YTassy\Tycms\DB\ORM\Annotation\FieldType;
use YTassy\Tycms\DB\ORM\Annotation\Table;

/**
 * Version d'un formulaire.
 *
 * Le document JSON contient les pages, sections, éléments, règles et
 * évaluations. Une version publiée est immuable : seule une version `draft`
 * voit son document, son hash et sa version de schéma évoluer.
 */
#[Table('form_versions', 'id')]
final class FormVersion extends BaseOrmObject
{
    #[Field('id', FieldType::INT, autoIncrement: true)]
    public int $id;

    #[Field('form_id', FieldType::INT)]
    public int $form_id;

    #[Field('version_number', FieldType::INT)]
    public int $version_number;

    #[Field('status')]
    public string $status = 'draft';

    #[Field('document', FieldType::TEXT)]
    public string $document;

    #[Field('document_hash')]
    public string $document_hash = '';

    #[Field('schema_version', FieldType::INT)]
    public int $schema_version = 1;

    #[Field('created_by', FieldType::INT, nullable: true)]
    public ?int $created_by = null;

    #[Field('created', FieldType::DATETIME)]
    public \DateTimeImmutable $created;

    #[Field('updated', FieldType::DATETIME, nullable: true)]
    public ?\DateTimeImmutable $updated = null;

    #[Field('published_by', FieldType::INT, nullable: true)]
    public ?int $published_by = null;

    #[Field('published_at', FieldType::DATETIME, nullable: true)]
    public ?\DateTimeImmutable $published_at = null;
}
