<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime;

use DateTimeImmutable;

/** Métadonnées publiques d’une réponse, sans ses valeurs. */
final readonly class FormResponseView
{
    public function __construct(
        public int $id,
        public int $space_id,
        public int $form_id,
        public int $version_id,
        public ?int $respondent_user_id,
        public string $status,
        public ?DateTimeImmutable $submitted_at,
        public DateTimeImmutable $created,
        public ?DateTimeImmutable $updated,
        public ?int $created_by,
        public ?int $updated_by,
    ) {
    }
}
