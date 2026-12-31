<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Mapper\V1;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormVersionView;
use YTassy\Tycms\CoreExts\Form\Models\FormDefinition;
use YTassy\Tycms\CoreExts\Form\Models\FormVersion;

/**
 * Passage explicite modèle → DTO V1.
 *
 * Seul ce mapper connaît à la fois le modèle ORM et le DTO public.
 */
final class FormVersionMapper
{
    private function __construct()
    {
    }

    /** @param array<string, mixed> $content */
    public static function toView(FormDefinition $definition, FormVersion $version, array $content): FormVersionView
    {
        return new FormVersionView(
            $definition->id,
            $definition->space_id,
            $version->id,
            $version->version_number,
            $definition->admin_title,
            $definition->status,
            $version->status,
            $content,
            $version->schema_version,
        );
    }
}
