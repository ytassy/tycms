<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\Definition\FormTextLimits;
use YTassy\Tycms\CoreExts\Form\Definition\LocalizedText;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Bouton de soumission, unique par version.
 *
 * Ce type est technique : il ne porte aucune réponse. Son libellé localisé est
 * l'unique source du texte du bouton, et sa variante reste limitée au catalogue
 * du renderer.
 */
final class SubmitTechnicalType extends AbstractQuestionType
{
    public const VARIANTS = ['primary', 'secondary'];

    public function getDefaultConfig(): array
    {
        return ['label' => '', 'variant' => 'primary'];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['label', 'variant'], 'config');

        // Un brouillon peut rester sans libellé : la publication exige qu'il
        // soit non vide dans la langue par défaut du Space.
        $label = $config['label'] ?? null;

        LocalizedText::assertLocalized($label, 'config.label', FormTextLimits::LABEL);

        $variant = $config['variant'] ?? 'primary';

        if (!in_array($variant, self::VARIANTS, true)) {
            throw new FormQuestionTypeException('invalid_variant', 'config.variant');
        }

        return ['label' => $label, 'variant' => $variant];
    }
}
