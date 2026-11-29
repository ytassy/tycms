<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

/**
 * Paragraphe statique en texte brut.
 *
 * Le rendu échappe le contenu et gère les retours à la ligne ; aucun HTML
 * n'est accepté dans ce type.
 */
final class StaticTextType extends AbstractQuestionType
{
    public function getDefaultConfig(): array
    {
        return [];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, [], 'config');

        return [];
    }
}
