<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\DataViz;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetParameter;
use YTassy\Tycms\CoreExts\DataViz\Query\DatasetSqlTemplate;
use YTassy\Tycms\CoreExts\DataViz\Query\SqlGuard;

final class DatasetSqlTemplateTest extends TestCase
{
    #[Test]
    public function aDeclaredVariableIsRenderedAsAQuotedLiteral(): void
    {
        $template = $this->template('SELECT * FROM t WHERE x = {{x}}', [
            new DatasetParameter('x', 'X'),
        ]);

        self::assertSame(
            "SELECT * FROM t WHERE x = 'abc'",
            $template->render(['x' => 'abc'], 1, $this->quote(...)),
        );
    }

    #[Test]
    public function spacesAroundAVariableNameAreAccepted(): void
    {
        $template = $this->template('SELECT {{ x }}', [new DatasetParameter('x', 'X')]);

        self::assertSame("SELECT 'abc'", $template->render(['x' => 'abc'], 1, $this->quote(...)));
    }

    #[Test]
    public function anOptionalBlockDisappearsWithoutAValueAndReturnsWithOne(): void
    {
        $template = $this->template(
            'SELECT 1[[ AND x = {{x}}]]',
            [new DatasetParameter('x', 'X')],
        );

        self::assertSame('SELECT 1', $template->render([], 1, $this->quote(...)));
        self::assertSame(
            "SELECT 1 AND x = 'abc'",
            $template->render(['x' => 'abc'], 1, $this->quote(...)),
        );
    }

    #[Test]
    public function aBlockWithSeveralVariablesRequiresAllOfThem(): void
    {
        $template = $this->template(
            'SELECT 1[[ AND a = {{a}} AND b = {{b}}]]',
            [new DatasetParameter('a', 'A'), new DatasetParameter('b', 'B')],
        );

        self::assertSame('SELECT 1', $template->render(['a' => 'x'], 1, $this->quote(...)));
        self::assertSame(
            "SELECT 1 AND a = 'x' AND b = 'y'",
            $template->render(['a' => 'x', 'b' => 'y'], 1, $this->quote(...)),
        );
    }

    #[Test]
    public function nestedBlocksFollowTheSameRule(): void
    {
        $template = $this->template(
            'SELECT 1[[ AND a = {{a}}[[ AND b = {{b}}]]]]',
            [new DatasetParameter('a', 'A'), new DatasetParameter('b', 'B')],
        );

        // Le bloc extérieur contient a et b : b manque, tout le bloc part.
        self::assertSame('SELECT 1', $template->render(['a' => 'x'], 1, $this->quote(...)));
        self::assertSame(
            "SELECT 1 AND a = 'x' AND b = 'y'",
            $template->render(['a' => 'x', 'b' => 'y'], 1, $this->quote(...)),
        );
    }

    #[Test]
    public function aMissingRequiredVariableIsRefused(): void
    {
        $template = $this->template('SELECT * FROM t WHERE x = {{x}}', [
            new DatasetParameter('x', 'X'),
        ]);

        $this->expectException(InvalidArgumentException::class);
        $template->render([], 1, $this->quote(...));
    }

    #[Test]
    public function aDefaultValueIsUsedWhenTheParameterIsAbsent(): void
    {
        $template = $this->template('SELECT {{x}}', [
            new DatasetParameter('x', 'X', default: 'défaut'),
        ]);

        self::assertSame("SELECT 'défaut'", $template->render([], 1, $this->quote(...)));
    }

    #[Test]
    public function theSpaceIdIsAlwaysBoundToTheCurrentSpace(): void
    {
        $template = $this->template('SELECT * FROM t WHERE space_id = {{space_id}}', []);

        self::assertSame(
            'SELECT * FROM t WHERE space_id = 7',
            $template->render([], 7, $this->quote(...)),
        );
    }

    #[Test]
    public function requiredNamesAreDerivedFromTheQuery(): void
    {
        $template = $this->template(
            'SELECT * FROM t WHERE x = {{x}} [[ AND y = {{y}} ]] AND z = {{z}}',
            [
                new DatasetParameter('x', 'X'),
                new DatasetParameter('y', 'Y'),
                new DatasetParameter('z', 'Z', default: 'z'),
            ],
        );

        self::assertSame(['x'], $template->requiredParameterNames());
    }

    #[Test]
    public function anUndeclaredVariableIsRefusedAtConstruction(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->template('SELECT * FROM t WHERE x = {{x}}', []);
    }

    #[Test]
    public function anUnclosedBlockIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->template('SELECT 1[[ AND x = 1', []);
    }

    #[Test]
    public function aStrayClosingBlockIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->template('SELECT 1 ]]', []);
    }

    #[Test]
    public function anInjectionAttemptRemainsInsideAQuotedLiteral(): void
    {
        $template = $this->template('SELECT * FROM t WHERE x = {{x}}', [
            new DatasetParameter('x', 'X'),
        ]);

        $sql = $template->render(['x' => "a' OR 1=1 --"], 1, $this->quote(...));

        self::assertSame("SELECT * FROM t WHERE x = 'a\\' OR 1=1 --'", $sql);
        self::assertSame($sql, SqlGuard::assertReadOnly($sql));
    }

    #[Test]
    public function aListIsExpandedIntoQuotedValues(): void
    {
        $template = $this->template('SELECT * FROM t WHERE x IN ({{xs}})', [
            new DatasetParameter('xs', 'XS', DatasetParameter::TYPE_LIST),
        ]);

        self::assertSame(
            "SELECT * FROM t WHERE x IN ('a', 'b')",
            $template->render(['xs' => ['a', 'b', 'a']], 1, $this->quote(...)),
        );
    }

    #[Test]
    public function aBooleanFalseIsNotTreatedAsMissing(): void
    {
        $template = $this->template('SELECT 1[[ AND is_bot = {{is_bot}}]]', [
            new DatasetParameter('is_bot', 'Robot', DatasetParameter::TYPE_BOOLEAN),
        ]);

        self::assertSame(
            'SELECT 1 AND is_bot = 0',
            $template->render(['is_bot' => false], 1, $this->quote(...)),
        );
    }

    /** @param list<DatasetParameter> $parameters */
    private function template(string $sql, array $parameters): DatasetSqlTemplate
    {
        return new DatasetSqlTemplate($sql, $parameters);
    }

    private function quote(string|int|float|bool $value): string
    {
        if (is_string($value)) {
            return "'" . str_replace("'", "\\'", $value) . "'";
        }

        return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }
}
