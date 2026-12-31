<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Titre statique d'une section.
 *
 * Le niveau est limité à `h2`, `h3` et `h4` : la page hôte conserve son `h1`.
 */
final class StaticHeadingType extends AbstractQuestionType
{
    public function getDefaultConfig(): array
    {
        return ['level' => 'h2'];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['level'], 'config');

        $level = $config['level'] ?? 'h2';

        if (!in_array($level, ['h2', 'h3', 'h4'], true)) {
            throw new FormQuestionTypeException('invalid_heading_level', 'config.level');
        }

        return ['level' => $level];
    }
}
