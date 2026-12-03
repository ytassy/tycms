<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Conditions;

/**
 * Évaluation pure d'un arbre de conditions.
 *
 * Le moteur ne lit ni la base, ni la requête, ni une ACL. Il reçoit les
 * réponses normalisées et applique la même sémantique que le moteur Vue :
 * arbre `all` / `any` / `not`, opérateurs typés et définition de vide stable.
 */
final class FormConditionEvaluator
{
    /**
     * @param array<string, mixed> $condition
     * @param array<string, mixed> $answers
     */
    public function evaluate(array $condition, array $answers): bool
    {
        if (array_key_exists('all', $condition)) {
            $children = $condition['all'];

            if (!is_array($children) || $children === []) {
                return true;
            }

            foreach ($children as $child) {
                if (!is_array($child) || !$this->evaluate($child, $answers)) {
                    return false;
                }
            }

            return true;
        }

        if (array_key_exists('any', $condition)) {
            $children = $condition['any'];

            if (!is_array($children) || $children === []) {
                return false;
            }

            foreach ($children as $child) {
                if (is_array($child) && $this->evaluate($child, $answers)) {
                    return true;
                }
            }

            return false;
        }

        if (array_key_exists('not', $condition)) {
            $child = $condition['not'];

            return !is_array($child) || !$this->evaluate($child, $answers);
        }

        return $this->evaluateLeaf($condition, $answers);
    }

    /**
     * @param array<string, mixed> $leaf
     * @param array<string, mixed> $answers
     */
    private function evaluateLeaf(array $leaf, array $answers): bool
    {
        $question = $leaf['question'] ?? null;

        if (!is_string($question)) {
            return false;
        }

        $operator = $leaf['operator'] ?? null;

        if (!is_string($operator)) {
            return false;
        }

        $answer = $answers[$question] ?? null;
        $value = array_key_exists('value', $leaf) ? $leaf['value'] : null;
        // `between` porte ses bornes dans `value`, conformément au validateur.
        $min = is_array($value) && array_key_exists('min', $value) ? $value['min'] : null;
        $max = is_array($value) && array_key_exists('max', $value) ? $value['max'] : null;

        return match ($operator) {
            'eq' => $this->scalarEquals($answer, $value),
            'neq' => !$this->scalarEquals($answer, $value),
            'is_empty' => $this->isEmpty($answer),
            'is_not_empty' => !$this->isEmpty($answer),
            'lt' => $this->compare($answer, $value) === -1,
            'lte' => in_array($this->compare($answer, $value), [-1, 0], true),
            'gt' => $this->compare($answer, $value) === 1,
            'gte' => in_array($this->compare($answer, $value), [0, 1], true),
            'between' => $this->between($answer, $min, $max),
            'in' => $this->isIn($answer, $value),
            'not_in' => !$this->isIn($answer, $value),
            'contains' => $this->text($answer, $value, 'contains'),
            'not_contains' => !$this->text($answer, $value, 'contains'),
            'starts_with' => $this->text($answer, $value, 'starts_with'),
            'not_starts_with' => !$this->text($answer, $value, 'starts_with'),
            'ends_with' => $this->text($answer, $value, 'ends_with'),
            'not_ends_with' => !$this->text($answer, $value, 'ends_with'),
            'contains_any' => $this->listIntersects($answer, $value),
            'contains_all' => $this->listContainsAll($answer, $value),
            'excludes' => !$this->listIntersects($answer, $value),
            default => false,
        };
    }

    private function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || (is_array($value) && $value === []);
    }

    /** Comparaison stricte, sauf entre nombres entiers et flottants. */
    private function scalarEquals(mixed $left, mixed $right): bool
    {
        if ($left === null || $right === null) {
            return $left === $right;
        }

        if (is_int($left) || is_float($left)) {
            return (is_int($right) || is_float($right)) && (float) $left === (float) $right;
        }

        if (is_string($left)) {
            return is_string($right) && $left === $right;
        }

        if (is_bool($left)) {
            return is_bool($right) && $left === $right;
        }

        return false;
    }

    /** Retourne -1, 0, 1 ou null si les valeurs ne sont pas comparables. */
    private function compare(mixed $left, mixed $right): ?int
    {
        if (is_int($left) || is_float($left)) {
            if (!is_int($right) && !is_float($right)) {
                return null;
            }

            return (float) $left <=> (float) $right;
        }

        if (is_string($left) && is_string($right)) {
            return $left <=> $right;
        }

        return null;
    }

    private function between(mixed $answer, mixed $min, mixed $max): bool
    {
        if ($min === null || $max === null) {
            return false;
        }

        $low = $this->compare($answer, $min);
        $high = $this->compare($answer, $max);

        return $low !== null && $low >= 0 && $high !== null && $high <= 0;
    }

    private function isIn(mixed $answer, mixed $values): bool
    {
        if ($answer === null || !is_array($values) || $values === []) {
            return false;
        }

        foreach ($values as $candidate) {
            if ($this->scalarEquals($answer, $candidate)) {
                return true;
            }
        }

        return false;
    }

    private function text(mixed $answer, mixed $needle, string $mode): bool
    {
        if (!is_string($answer) || !is_string($needle)) {
            return false;
        }

        return match ($mode) {
            'contains' => str_contains($answer, $needle),
            'starts_with' => str_starts_with($answer, $needle),
            'ends_with' => str_ends_with($answer, $needle),
            default => false,
        };
    }

    private function listIntersects(mixed $answer, mixed $values): bool
    {
        if (!is_array($answer) || !is_array($values)) {
            return false;
        }

        foreach ($values as $candidate) {
            foreach ($answer as $item) {
                if ($this->scalarEquals($item, $candidate)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function listContainsAll(mixed $answer, mixed $values): bool
    {
        if (!is_array($answer) || !is_array($values)) {
            return false;
        }

        foreach ($values as $candidate) {
            $found = false;

            foreach ($answer as $item) {
                if ($this->scalarEquals($item, $candidate)) {
                    $found = true;
                    break;
                }
            }

            if (!$found) {
                return false;
            }
        }

        return true;
    }
}
