<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Form\Conditions\FormConditionEvaluator;

final class FormConditionEvaluatorTest extends TestCase
{
    #[Test]
    public function emptyDefinitionMatchesTheContract(): void
    {
        $evaluator = new FormConditionEvaluator();
        $answers = [
            'null' => null,
            'empty' => '',
            'list' => [],
            'zero' => 0,
            'float' => 0.0,
            'false' => false,
            'string_zero' => '0',
        ];

        foreach (['null', 'empty', 'list'] as $question) {
            self::assertTrue($evaluator->evaluate($this->leaf($question, 'is_empty'), $answers), $question);
            self::assertFalse($evaluator->evaluate($this->leaf($question, 'is_not_empty'), $answers), $question);
        }

        foreach (['zero', 'float', 'false', 'string_zero'] as $question) {
            self::assertFalse($evaluator->evaluate($this->leaf($question, 'is_empty'), $answers), $question);
            self::assertTrue($evaluator->evaluate($this->leaf($question, 'is_not_empty'), $answers), $question);
        }
    }

    #[Test]
    public function equalityIsTypeAwareExceptBetweenNumbers(): void
    {
        $evaluator = new FormConditionEvaluator();

        self::assertTrue($evaluator->evaluate($this->leaf('n', 'eq', 1), ['n' => 1.0]));
        self::assertFalse($evaluator->evaluate($this->leaf('n', 'eq', '1'), ['n' => 1]));
        self::assertTrue($evaluator->evaluate($this->leaf('n', 'eq', null), ['n' => null]));
        self::assertTrue($evaluator->evaluate($this->leaf('n', 'neq', 'x'), ['n' => null]));
        self::assertTrue($evaluator->evaluate($this->leaf('n', 'eq', '0'), ['n' => '0']));
        self::assertTrue($evaluator->evaluate($this->leaf('n', 'eq', false), ['n' => false]));
    }

    #[Test]
    public function comparisonsAndIntervalsUseNumbersThenStrings(): void
    {
        $evaluator = new FormConditionEvaluator();

        self::assertTrue($evaluator->evaluate($this->leaf('n', 'lt', 10), ['n' => 9]));
        self::assertTrue($evaluator->evaluate($this->leaf('n', 'gte', 10), ['n' => 10]));
        self::assertFalse($evaluator->evaluate($this->leaf('n', 'gt', 10), ['n' => 10]));
        self::assertTrue($evaluator->evaluate($this->leaf('d', 'lt', '2026-02-01'), ['d' => '2026-01-31']));
        self::assertTrue($evaluator->evaluate([
            'question' => 'n', 'operator' => 'between', 'value' => ['min' => 2, 'max' => 4],
        ], ['n' => 3]));
        self::assertFalse($evaluator->evaluate($this->leaf('n', 'lt', 1), ['n' => null]));
    }

    #[Test]
    public function listOperatorsFollowTheNullTable(): void
    {
        $evaluator = new FormConditionEvaluator();

        self::assertTrue($evaluator->evaluate($this->leaf('l', 'in', ['a', 'b']), ['l' => 'b']));
        self::assertFalse($evaluator->evaluate($this->leaf('l', 'in', []), ['l' => 'b']));
        self::assertTrue($evaluator->evaluate($this->leaf('l', 'not_in', []), ['l' => 'b']));
        self::assertTrue($evaluator->evaluate($this->leaf('l', 'not_in', ['a']), ['l' => null]));
        self::assertFalse($evaluator->evaluate($this->leaf('l', 'contains_any', ['x']), ['l' => null]));
        self::assertTrue($evaluator->evaluate($this->leaf('l', 'excludes', ['x']), ['l' => null]));
        self::assertTrue($evaluator->evaluate($this->leaf('l', 'contains_any', ['x']), ['l' => ['x', 'y']]));
        self::assertTrue($evaluator->evaluate($this->leaf('l', 'contains_all', ['x', 'y']), ['l' => ['y', 'x', 'z']]));
        self::assertFalse($evaluator->evaluate($this->leaf('l', 'contains_all', ['x', 'y']), ['l' => ['x']]));
        self::assertTrue($evaluator->evaluate($this->leaf('l', 'excludes', ['x', 'y']), ['l' => ['z']]));
    }

    #[Test]
    public function textOperatorsAreCaseSensitiveAndNullSafe(): void
    {
        $evaluator = new FormConditionEvaluator();

        self::assertTrue($evaluator->evaluate($this->leaf('t', 'contains', 'ami'), ['t' => 'Camille']));
        self::assertFalse($evaluator->evaluate($this->leaf('t', 'contains', 'Ami'), ['t' => 'Camille']));
        self::assertTrue($evaluator->evaluate($this->leaf('t', 'starts_with', 'Cam'), ['t' => 'Camille']));
        self::assertTrue($evaluator->evaluate($this->leaf('t', 'ends_with', 'ille'), ['t' => 'Camille']));
        self::assertTrue($evaluator->evaluate($this->leaf('t', 'not_contains', 'x'), ['t' => null]));
        self::assertFalse($evaluator->evaluate($this->leaf('t', 'starts_with', 'x'), ['t' => null]));
    }

    #[Test]
    public function groupsCombineConditions(): void
    {
        $evaluator = new FormConditionEvaluator();
        $answers = ['a' => 'x', 'b' => 2];

        self::assertTrue($evaluator->evaluate(['all' => [
            $this->leaf('a', 'eq', 'x'),
            $this->leaf('b', 'gte', 2),
        ]], $answers));
        self::assertTrue($evaluator->evaluate(['any' => [
            $this->leaf('a', 'eq', 'no'),
            $this->leaf('b', 'gte', 2),
        ]], $answers));
        self::assertTrue($evaluator->evaluate(['not' => $this->leaf('a', 'eq', 'no')], $answers));
        self::assertTrue($evaluator->evaluate(['all' => []], $answers));
        self::assertFalse($evaluator->evaluate(['any' => []], $answers));
        self::assertTrue($evaluator->evaluate(['not' => ['any' => []]], $answers));
    }

    #[Test]
    public function betweenIsInclusiveAndComparesIsoDates(): void
    {
        $evaluator = new FormConditionEvaluator();
        $between = static fn (mixed $min, mixed $max): array => [
            'question' => 'q', 'operator' => 'between', 'value' => ['min' => $min, 'max' => $max],
        ];

        self::assertTrue($evaluator->evaluate($between(2, 4), ['q' => 2]));
        self::assertTrue($evaluator->evaluate($between(2, 4), ['q' => 4]));
        self::assertFalse($evaluator->evaluate($between(2, 4), ['q' => 1]));
        self::assertFalse($evaluator->evaluate($between(2, 4), ['q' => 5]));
        self::assertTrue($evaluator->evaluate($between('2026-01-01', '2026-12-31'), ['q' => '2026-06-15']));
        self::assertFalse($evaluator->evaluate($between('2026-01-01', '2026-12-31'), ['q' => '2027-01-01']));
    }

    #[Test]
    public function negativeTextOperatorsAreTrueOnNullAndWrongTypes(): void
    {
        $evaluator = new FormConditionEvaluator();

        self::assertTrue($evaluator->evaluate($this->leaf('t', 'not_contains', 'x'), ['t' => null]));
        self::assertTrue($evaluator->evaluate($this->leaf('t', 'not_starts_with', 'x'), ['t' => null]));
        self::assertTrue($evaluator->evaluate($this->leaf('t', 'not_ends_with', 'x'), ['t' => null]));
        self::assertFalse($evaluator->evaluate($this->leaf('t', 'not_contains', 'ami'), ['t' => 'Camille']));
        self::assertFalse($evaluator->evaluate($this->leaf('t', 'not_starts_with', 'Cam'), ['t' => 'Camille']));
        self::assertFalse($evaluator->evaluate($this->leaf('t', 'not_ends_with', 'ille'), ['t' => 'Camille']));
    }

    #[Test]
    public function membershipRemainsTypeAware(): void
    {
        $evaluator = new FormConditionEvaluator();

        self::assertFalse($evaluator->evaluate($this->leaf('q', 'in', [1, 2]), ['q' => '1']));
        self::assertTrue($evaluator->evaluate($this->leaf('q', 'in', ['1']), ['q' => '1']));
        self::assertFalse($evaluator->evaluate($this->leaf('q', 'contains_all', ['x']), ['q' => null]));
        self::assertTrue($evaluator->evaluate($this->leaf('q', 'excludes', ['x']), ['q' => []]));
    }

    /** @return array<string, mixed> */
    private function leaf(string $question, string $operator, mixed $value = null): array
    {
        $leaf = ['question' => $question, 'operator' => $operator];

        if ($value !== null || in_array($operator, ['eq', 'neq', 'lt', 'lte', 'gt', 'gte', 'in', 'not_in', 'contains', 'not_contains', 'starts_with', 'not_starts_with', 'ends_with', 'not_ends_with', 'contains_any', 'contains_all', 'excludes'], true)) {
            $leaf['value'] = $value;
        }

        return $leaf;
    }
}
