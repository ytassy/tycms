<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Notification;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Notification\NotificationChannelField;

final class NotificationChannelFieldTest extends TestCase
{
    #[Test]
    public function textAndSecretFieldsAreNormalised(): void
    {
        $text = new NotificationChannelField('endpoint', 'Adresse', 'text', true, 100);
        $secret = new NotificationChannelField('token', 'Jeton', 'secret', true, 100);

        self::assertSame('valeur', $text->normalise('  valeur  '));
        self::assertTrue($secret->isSecret());
        self::assertSame('secret-value', $secret->normalise('secret-value'));
    }

    #[Test]
    public function requiredEmptyValueIsRefused(): void
    {
        $field = new NotificationChannelField('endpoint', 'Adresse', 'text', true);

        $this->expectException(InvalidArgumentException::class);
        $field->normalise('   ');
    }

    #[Test]
    public function urlFieldOnlyAcceptsHttpsWithoutCredentials(): void
    {
        $field = new NotificationChannelField('endpoint', 'Adresse', 'url', true, 300);

        self::assertSame('https://example.test/hook', $field->normalise('https://example.test/hook'));

        foreach ([
            'http://example.test/hook',
            'https://user:pass@example.test/hook',
            'javascript:alert(1)',
            'https://example.test/hook with space',
        ] as $value) {
            try {
                $field->normalise($value);
                self::fail('Une URL invalide doit être refusée : ' . $value);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    #[Test]
    public function selectFieldRefusesUnknownOption(): void
    {
        $field = new NotificationChannelField(
            'format',
            'Format',
            'select',
            false,
            20,
            ['text' => 'Texte', 'json' => 'JSON'],
        );

        self::assertSame('json', $field->normalise('json'));

        $this->expectException(InvalidArgumentException::class);
        $field->normalise('xml');
    }

    #[Test]
    public function numberAndPatternAreValidated(): void
    {
        $number = new NotificationChannelField('port', 'Port', 'number', true, 5);
        $pattern = new NotificationChannelField('code', 'Code', 'text', true, 10, pattern: '/\A[A-Z]{3}\z/');

        self::assertSame('-12', $number->normalise('-12'));
        self::assertSame('ABC', $pattern->normalise('ABC'));

        $this->expectException(InvalidArgumentException::class);
        $pattern->normalise('abc');
    }

    #[Test]
    public function malformedDeclarationsAreRefused(): void
    {
        $cases = [
            static fn () => new NotificationChannelField('Bad Name', 'Libellé'),
            static fn () => new NotificationChannelField('name', 'Libellé', 'unknown'),
            static fn () => new NotificationChannelField('name', 'Libellé', 'select'),
            static fn () => new NotificationChannelField('name', 'Libellé', 'text', options: ['a' => 'A']),
            static fn () => new NotificationChannelField('name', 'Libellé', pattern: '/invalide'),
        ];

        foreach ($cases as $case) {
            try {
                $case();
                self::fail('Une déclaration invalide doit être refusée.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    #[Test]
    public function publicDescriptionNeverContainsAValueOrPattern(): void
    {
        $field = new NotificationChannelField('token', 'Jeton', 'secret', true, 100, placeholder: 'abc');

        $description = $field->toArray();

        self::assertSame('token', $description['name']);
        self::assertTrue($description['secret']);
        self::assertArrayNotHasKey('value', $description);
        self::assertArrayNotHasKey('pattern', $description);
    }
}
