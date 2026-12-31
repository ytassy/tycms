<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Form\Definition\LocalizedText;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

final class LocalizedTextTest extends TestCase
{
    #[Test]
    public function onlyStringsAndLocaleMapsAreAccepted(): void
    {
        self::assertTrue(LocalizedText::isLocalized('Texte'));
        self::assertTrue(LocalizedText::isLocalized(['fr' => 'Texte', 'en' => 'Text']));
        self::assertTrue(LocalizedText::isLocalized(['pt-BR' => 'Texto']));

        foreach ([[], ['fr' => 1], ['fr' => ['nested']], ['fr'], ['' => 'x'], ['fr' => 'x', 2 => 'y']] as $value) {
            self::assertFalse(LocalizedText::isLocalized($value), json_encode($value));
        }
    }

    #[Test]
    public function resolutionNeverFallsBackToAnotherLocale(): void
    {
        $value = ['fr' => 'Bonjour', 'en' => 'Hello'];

        self::assertSame('Hello', LocalizedText::resolve($value, 'en'));
        self::assertSame('', LocalizedText::resolve($value, 'de'));
        self::assertSame('Bonjour', LocalizedText::resolve('Bonjour', 'de'));

        // Une clé LG_ reste brute jusqu'à la résolution par le helper de langue.
        self::assertSame('LG_HELLO', LocalizedText::resolve('LG_HELLO', 'fr'));
    }

    #[Test]
    public function blanknessFollowsTheCmsDefinition(): void
    {
        self::assertTrue(LocalizedText::isBlank('', 'fr'));
        self::assertTrue(LocalizedText::isBlank('   ', 'fr'));
        self::assertTrue(LocalizedText::isBlank(['en' => 'x'], 'fr'));

        // `0` est une valeur présente, pas un texte vide.
        self::assertFalse(LocalizedText::isBlank('0', 'fr'));
        self::assertFalse(LocalizedText::isBlank(['fr' => '0'], 'fr'));
    }

    #[Test]
    public function invalidShapesAndTooLongVariantsAreRejected(): void
    {
        foreach ([[], ['fr' => 12]] as $value) {
            try {
                LocalizedText::assertLocalized($value, 'label');
                self::fail('Texte accepté : ' . json_encode($value));
            } catch (FormQuestionTypeException $exception) {
                self::assertSame('localized_invalid', $exception->errorCode);
                self::assertSame('label', $exception->path);
            }
        }

        try {
            LocalizedText::assertLocalized(str_repeat('a', 11), 'label', 10);
            self::fail('Texte trop long accepté.');
        } catch (FormQuestionTypeException $exception) {
            self::assertSame('localized_too_long', $exception->errorCode);
        }
    }
}
