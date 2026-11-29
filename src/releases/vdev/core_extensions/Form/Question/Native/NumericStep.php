<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

/**
 * Vérification d'alignement sur un pas numérique.
 *
 * Les flottants ne sont pas représentables exactement : la comparaison tolère
 * une erreur relative infime plutôt que d'exiger une égalité binaire.
 */
final class NumericStep
{
    private const EPSILON = 1.0e-9;

    public static function matches(float $value, float $step): bool
    {
        if ($step <= 0.0 || !is_finite($step)) {
            return false;
        }

        $quotient = $value / $step;

        return abs($quotient - round($quotient)) <= self::EPSILON;
    }
}
