<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\DataViz;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetParameter;

final class DatasetParameterTest extends TestCase
{
    #[Test]
    public function aStringIsTrimmedAndEmptyValueIsMissing(): void
    {
        $parameter = new DatasetParameter('name', 'Nom');

        self::assertSame('abc', $parameter->normalize('  abc  '));
        self::assertNull($parameter->normalize('   '));
        self::assertNull($parameter->normalize(null));
    }

    #[Test]
    public function numbersKeepZeroAsAPresentValue(): void
    {
        $parameter = new DatasetParameter('limit', 'Limite', DatasetParameter::TYPE_NUMBER);

        self::assertSame(12, $parameter->normalize('12'));
        self::assertSame(12.5, $parameter->normalize('12.5'));
        self::assertSame(0, $parameter->normalize('0'));

        $this->expectException(InvalidArgumentException::class);
        $parameter->normalize('douze');
    }

    #[Test]
    public function booleansAcceptCommonRepresentations(): void
    {
        $parameter = new DatasetParameter('is_bot', 'Robot', DatasetParameter::TYPE_BOOLEAN);

        self::assertFalse($parameter->normalize(false));
        self::assertFalse($parameter->normalize('0'));
        self::assertFalse($parameter->normalize('false'));
        self::assertTrue($parameter->normalize(1));
        self::assertTrue($parameter->normalize('true'));
    }

    #[Test]
    public function datesAreValidatedAndNormalized(): void
    {
        $date = new DatasetParameter('day', 'Jour', DatasetParameter::TYPE_DATE);

        self::assertSame('2026-10-01', $date->normalize('2026-10-01'));
        self::assertSame(null, $date->normalize(''));

        $this->expectException(InvalidArgumentException::class);
        $date->normalize('2026-02-30');
    }

    #[Test]
    public function datetimesAreValidated(): void
    {
        $datetime = new DatasetParameter('at', 'Date et heure', DatasetParameter::TYPE_DATETIME);

        self::assertSame('2026-10-01 12:30:00', $datetime->normalize('2026-10-01 12:30:00'));

        $this->expectException(InvalidArgumentException::class);
        $datetime->normalize('2026-10-01');
    }

    #[Test]
    public function aSelectOnlyAcceptsItsDeclaredChoices(): void
    {
        $parameter = $this->select();

        self::assertSame('all', $parameter->normalize('all'));
        self::assertSame('bots', $parameter->normalize('bots'));

        $this->expectException(InvalidArgumentException::class);
        $parameter->normalize('other');
    }

    #[Test]
    public function aListIsDeduplicatedAndEmptyItemsAreIgnored(): void
    {
        $parameter = new DatasetParameter('paths', 'Chemins', DatasetParameter::TYPE_LIST);

        self::assertSame(['a', 'b'], $parameter->normalize(['a', 'b', 'a', '']));
        self::assertNull($parameter->normalize(['']));
    }

    #[Test]
    public function theSpaceParameterIsReserved(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DatasetParameter('space_id', 'Space');
    }

    #[Test]
    public function aDefaultIsValidatedAtConstruction(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DatasetParameter('is_bot', 'Robot', DatasetParameter::TYPE_BOOLEAN, default: 'peut-être');
    }

    #[Test]
    public function anEmptyDefaultIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DatasetParameter('name', 'Nom', default: '   ');
    }

    #[Test]
    public function choicesAreOnlyAllowedOnSelectParameters(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DatasetParameter('name', 'Nom', choices: [['value' => 'a', 'label' => 'A']]);
    }

    #[Test]
    public function duplicateChoicesAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DatasetParameter('name', 'Nom', DatasetParameter::TYPE_SELECT, choices: [
            ['value' => 'a', 'label' => 'A'],
            ['value' => 'a', 'label' => 'A bis'],
        ]);
    }

    #[Test]
    public function literalsAreQuotedAndListsAreExpanded(): void
    {
        $quote = static function (string|int|float|bool $value): string {
            if (is_string($value)) {
                return "'" . str_replace("'", "\\'", $value) . "'";
            }

            return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        };

        $text = new DatasetParameter('text', 'Texte');
        self::assertSame("'abc'", $text->sqlLiteral('abc', $quote));
        self::assertSame("'a\\' OR 1=1 --'", $text->sqlLiteral("a' OR 1=1 --", $quote));

        $number = new DatasetParameter('n', 'Nombre', DatasetParameter::TYPE_NUMBER);
        self::assertSame('12', $number->sqlLiteral(12, $quote));
        self::assertSame('0.5', $number->sqlLiteral(0.5, $quote));

        $boolean = new DatasetParameter('b', 'Booléen', DatasetParameter::TYPE_BOOLEAN);
        self::assertSame('0', $boolean->sqlLiteral(false, $quote));

        $list = new DatasetParameter('l', 'Liste', DatasetParameter::TYPE_LIST);
        self::assertSame("'a', 'b'", $list->sqlLiteral(['a', 'b'], $quote));

        $select = $this->select();
        self::assertSame("'all'", $select->sqlLiteral('all', $quote));
    }

    private function select(): DatasetParameter
    {
        return new DatasetParameter(
            'audience',
            'Audience',
            DatasetParameter::TYPE_SELECT,
            choices: [
                ['value' => 'all', 'label' => 'Tout'],
                ['value' => 'bots', 'label' => 'Robots'],
            ],
        );
    }
}
