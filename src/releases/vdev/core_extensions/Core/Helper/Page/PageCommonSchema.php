<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Helper\Page;

/**
 * Schéma des options communes d'un composant ou d'un corps de zone.
 *
 * Il décrit le contenu de `props.common`, commun aux nœuds et aux corps.
 * Les noms et types restent ceux du stockage JSON/PHP du document de page.
 */
final class PageCommonSchema
{
    /** @return array<string, mixed> */
    public static function props(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'visible' => [
                    'type' => 'boolean',
                    'default' => true,
                    'description' => 'Visibilité du nœud.',
                ],
                'languages' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'maxItems' => 20,
                    'description' => 'Langues où le nœud est visible ; liste vide pour toutes.',
                ],
                'role_ids' => [
                    'type' => 'array',
                    'items' => ['type' => 'integer', 'minimum' => 1],
                    'maxItems' => 32,
                    'description' => 'Rôles autorisés ; liste vide pour aucun filtre.',
                ],
                'hidden_at' => [
                    'type' => 'array',
                    'items' => ['type' => 'string', 'enum' => ['sm', 'md', 'lg', 'xl', 'xxl']],
                    'description' => 'Tailles où le nœud est masqué.',
                ],
                'class' => [
                    'type' => 'string',
                    'maxLength' => 200,
                    'description' => 'Classe CSS personnalisée.',
                ],
                'style' => PageCommonStyles::schema(),
            ],
        ];
    }
}
