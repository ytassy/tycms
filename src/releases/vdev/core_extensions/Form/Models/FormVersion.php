<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Models;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseOrmObject;
use YTassy\Tycms\DB\ORM\Annotation\Field;
use YTassy\Tycms\DB\ORM\Annotation\FieldType;
use YTassy\Tycms\DB\ORM\Annotation\Table;

/**
 * Version d'un formulaire.
 *
 * Le contenu JSON porte les pages, sections, éléments, règles et évaluations.
 * Une version publiée est immuable : seule une version `draft` voit son
 * contenu, son hash et sa version de schéma évoluer.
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

    /**
     * Contenu JSON brut.
     *
     * `FieldType::STRING` est volontaire : `TEXT` et `JSON_TEXT` sont des
     * annotations d'éligibilité à la traduction automatique, or une clé `LG_`
     * du contenu doit rester brute jusqu'à la projection explicite du service.
     */
    #[Field('content', FieldType::STRING)]
    public string $content;

    #[Field('content_hash')]
    public string $content_hash = '';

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
