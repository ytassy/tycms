<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Models;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseOrmObject;
use YTassy\Tycms\DB\ORM\Annotation\Field;
use YTassy\Tycms\DB\ORM\Annotation\FieldType;
use YTassy\Tycms\DB\ORM\Annotation\Table;

/**
 * Contexte d'hôte d'une réponse.
 *
 * Une réponse a au plus un hôte principal, d'où l'unicité sur `response_id`.
 * En revanche un même document peut porter plusieurs réponses : il n'existe
 * donc aucune unicité sur le triplet propriétaire. Cette table ne donne aucun
 * droit : le WF de l'hôte reste seul juge de l'accès au document.
 */
#[Table('form_response_bindings', 'id')]
final class FormResponseBinding extends BaseOrmObject
{
    #[Field('id', FieldType::INT, autoIncrement: true)]
    public int $id;

    #[Field('response_id', FieldType::INT)]
    public int $response_id;

    #[Field('owner_extension')]
    public string $owner_extension;

    #[Field('owner_type')]
    public string $owner_type;

    #[Field('owner_id')]
    public string $owner_id;

    #[Field('created', FieldType::DATETIME)]
    public \DateTimeImmutable $created;
}
