<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Séparateur horizontal.
 *
 * Seule une marge prédéfinie est acceptée : aucun CSS libre n'entre dans le
 * contenu.
 */
final class StaticSeparatorType extends AbstractQuestionType
{
    public function getDefaultConfig(): array
    {
        return ['spacing' => 'medium'];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['spacing'], 'config');

        $spacing = $config['spacing'] ?? 'medium';

        if (!in_array($spacing, ['small', 'medium', 'large'], true)) {
            throw new FormQuestionTypeException('invalid_spacing', 'config.spacing');
        }

        return ['spacing' => $spacing];
    }
}
