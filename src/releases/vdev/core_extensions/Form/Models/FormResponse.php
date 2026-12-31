<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Models;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseOrmObject;
use YTassy\Tycms\DB\ORM\Annotation\Field;
use YTassy\Tycms\DB\ORM\Annotation\FieldType;
use YTassy\Tycms\DB\ORM\Annotation\Hidden;
use YTassy\Tycms\DB\ORM\Annotation\Table;

/**
 * Réponse à un formulaire, dans sa version exacte.
 *
 * `answers` porte un objet JSON indexé par l'ID stable des questions. Les
 * valeurs et l'instantané d'évaluation restent masqués à la sérialisation :
 * aucune réponse ne doit sortir par un `jsonSerialize()` de modèle.
 */
#[Table('form_responses', 'id')]
final class FormResponse extends BaseOrmObject
{
    #[Field('id', FieldType::INT, autoIncrement: true)]
    public int $id;

    #[Field('space_id', FieldType::INT)]
    public int $space_id;

    #[Field('form_id', FieldType::INT)]
    public int $form_id;

    #[Field('version_id', FieldType::INT)]
    public int $version_id;

    #[Field('respondent_user_id', FieldType::INT, nullable: true)]
    public ?int $respondent_user_id = null;

    #[Field('status')]
    public string $status = 'draft';

    // Réponses brutes, masquées à la sérialisation. `STRING` et non `TEXT` :
    // ces JSON ne sont jamais des champs traduisibles automatiquement.
    #[Hidden]
    #[Field('answers', FieldType::STRING)]
    public string $answers = '{}';

    #[Hidden]
    #[Field('evaluation', FieldType::STRING, nullable: true)]
    public ?string $evaluation = null;

    #[Field('evaluation_algorithm_version', FieldType::INT, nullable: true)]
    public ?int $evaluation_algorithm_version = null;

    #[Hidden]
    #[Field('submission_token_hash', FieldType::STRING, nullable: true)]
    public ?string $submission_token_hash = null;

    #[Field('submitted_at', FieldType::DATETIME, nullable: true)]
    public ?\DateTimeImmutable $submitted_at = null;

    #[Field('created', FieldType::DATETIME)]
    public \DateTimeImmutable $created;

    #[Field('updated', FieldType::DATETIME, nullable: true)]
    public ?\DateTimeImmutable $updated = null;

    #[Field('created_by', FieldType::INT, nullable: true)]
    public ?int $created_by = null;

    #[Field('updated_by', FieldType::INT, nullable: true)]
    public ?int $updated_by = null;
}
