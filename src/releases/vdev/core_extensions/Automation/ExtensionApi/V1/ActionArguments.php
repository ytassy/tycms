<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1;

/** Contrôles d'arguments fournis aux handlers d'action. */
final class ActionArguments
{
    public static function assertString(mixed $value, SourceSpan $span): string
    {
        if (!is_string($value)) {
            self::typeError('string', $value, $span);
        }

        return $value;
    }

    public static function assertBool(mixed $value, SourceSpan $span): bool
    {
        if (!is_bool($value)) {
            self::typeError('bool', $value, $span);
        }

        return $value;
    }

    public static function assertInt(mixed $value, SourceSpan $span): int
    {
        if (!is_int($value)) {
            self::typeError('int', $value, $span);
        }

        return $value;
    }

    public static function assertFloat(mixed $value, SourceSpan $span): float
    {
        if (!is_float($value)) {
            self::typeError('float', $value, $span);
        }

        return $value;
    }

    public static function assertNumber(mixed $value, SourceSpan $span): int|float
    {
        if (!is_int($value) && !is_float($value)) {
            self::typeError('int|float', $value, $span);
        }

        if (is_float($value) && !is_finite($value)) {
            throw self::error(AutomationActionErrorCode::TYPE_ERROR, 'Nombre non fini.', $span);
        }

        return $value;
    }

    /** @return array<mixed> */
    public static function assertArray(mixed $value, SourceSpan $span): array
    {
        if (!is_array($value)) {
            self::typeError('array', $value, $span);
        }

        return $value;
    }

    public static function assertDate(mixed $value, SourceSpan $span): DateValue
    {
        if (!$value instanceof DateValue) {
            self::typeError('date', $value, $span);
        }

        return $value;
    }

    public static function typeError(string $expected, mixed $actual, SourceSpan $span): never
    {
        throw self::error(
            AutomationActionErrorCode::TYPE_ERROR,
            'Type ' . $expected . ' attendu, ' . self::type($actual) . ' fourni.',
            $span,
        );
    }

    public static function error(string $code, string $message, SourceSpan $span): AutomationActionException
    {
        return new AutomationActionException($code, $message, $span);
    }

    private static function type(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => 'bool',
            is_int($value) => 'int',
            is_float($value) => 'float',
            is_string($value) => 'string',
            is_array($value) => 'array',
            $value instanceof DateValue => 'date',
            default => 'invalid',
        };
    }
}
