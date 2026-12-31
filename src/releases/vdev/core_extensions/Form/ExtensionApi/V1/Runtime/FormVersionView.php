<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime;

/** Projection publique d’une version publiée de formulaire. */
final readonly class FormVersionView
{
    /** @param array<string, mixed> $content */
    public function __construct(
        public int $form_id,
        public int $space_id,
        public int $version_id,
        public int $version_number,
        public string $admin_title,
        public string $definition_status,
        public string $version_status,
        public array $content,
        public int $schema_version,
    ) {
    }
}
