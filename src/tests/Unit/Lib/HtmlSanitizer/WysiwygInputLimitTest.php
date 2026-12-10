<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Lib\HtmlSanitizer;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Lib\HtmlSanitizer\HtmlSanitizer;

/**
 * Plafonds du HTML éditorial.
 *
 * Le composant Symfony coupait autrefois à 20 000 octets, en silence. Le profil
 * du projet relève ce filet : une saisie admise doit être conservée entière,
 * et seul le dépassement du filet anti-DoS reste coupé.
 */
final class WysiwygInputLimitTest extends TestCase
{
    #[Test]
    public function itKeepsConditionsGeneralesLargerThanTheOldSymfonyDefault(): void
    {
        // 65 Ko : la taille d'un jeu de conditions générales complet.
        $html = $this->cleanHtml(65_000);

        self::assertSame($html, HtmlSanitizer::sanitize($html));
    }

    #[Test]
    public function itKeepsTheWholeSafetyCeilingWithoutCuttingContent(): void
    {
        $html = $this->cleanHtml(HtmlSanitizer::MAX_INPUT_BYTES);

        self::assertSame($html, HtmlSanitizer::sanitize($html));
    }

    #[Test]
    public function itStillBoundsInputsAboveTheSafetyCeiling(): void
    {
        $html = '<p>Début</p>' . $this->cleanHtml(HtmlSanitizer::MAX_INPUT_BYTES) . '<p>Fin</p>';

        $sanitized = HtmlSanitizer::sanitize($html);

        // Le début reste, la fin au-delà du filet est coupée par Symfony.
        self::assertStringContainsString('Début', $sanitized);
        self::assertStringNotContainsString('Fin', $sanitized);
        self::assertLessThanOrEqual(HtmlSanitizer::MAX_INPUT_BYTES + 64, strlen($sanitized));
    }

    /** HTML déjà propre, de la taille demandée en octets. */
    private function cleanHtml(int $bytes): string
    {
        // Un paragraphe de 64 octets exactement : '<p>' + 56 caractères + '</p>'.
        $block = '<p>' . str_repeat('x', 56) . '</p>';
        $html = str_repeat($block, intdiv($bytes, strlen($block)));

        $remaining = $bytes - strlen($html);

        // Le complément tient dans un dernier paragraphe de la taille restante.
        if ($remaining > 0) {
            $html .= '<p>' . str_repeat('y', $remaining - 7) . '</p>';
        }

        return $html;
    }
}
