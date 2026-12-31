<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;

/**
 * Date, heure ou instant UTC.
 *
 * Un seul type porte les trois modes. La date et l'heure sont des valeurs
 * civiles locales, sans conversion de fuseau ; un instant `datetime` est
 * toujours exprimé en UTC et doit se terminer par `Z`. Le serveur ne déduit
 * jamais un fuseau depuis sa propre configuration.
 */
final class DateTimeQuestionType extends AbstractQuestionType
{
    public const MODES = ['date', 'time', 'datetime'];

    private const DATE_PATTERN = '/\A(\d{4})-(\d{2})-(\d{2})\z/';
    private const TIME_PATTERN = '/\A(\d{2}):(\d{2})(?::(\d{2}))?\z/';
    private const DATETIME_PATTERN = '/\A(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?(?:\.\d+)?Z\z/';

    public function getDefaultConfig(): array
    {
        return ['mode' => 'date', 'min' => null, 'max' => null];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['mode', 'min', 'max'], 'config');

        $mode = $config['mode'] ?? 'date';

        if (!in_array($mode, self::MODES, true)) {
            throw new FormQuestionTypeException('invalid_option', 'config.mode');
        }

        $min = $this->normalizeBound($config['min'] ?? null, $mode, 'config.min');
        $max = $this->normalizeBound($config['max'] ?? null, $mode, 'config.max');

        if ($min !== null && $max !== null && strcmp($min, $max) > 0) {
            throw new FormQuestionTypeException('invalid_range', 'config.min');
        }

        return ['mode' => $mode, 'min' => $min, 'max' => $max];
    }

    public function normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed
    {
        if ($answer === null || $answer === '') {
            return null;
        }

        if (!is_string($answer)) {
            throw new FormQuestionTypeException('invalid_type', 'answers.' . $context->question['id']);
        }

        $mode = (string) ($context->question['config']['mode'] ?? 'date');

        return $this->canonicalize(trim($answer), $mode, 'answers.' . $context->question['id']);
    }

    public function validateAnswer(mixed $answer, FormQuestionContext $context): array
    {
        $required = ($context->question['required'] ?? false) === true;

        if ($answer === null) {
            return $required ? ['required'] : [];
        }

        $config = $context->question['config'] ?? [];
        $codes = [];

        if (isset($config['min']) && strcmp($answer, (string) $config['min']) < 0) {
            $codes[] = 'out_of_range';
        }

        if (isset($config['max']) && strcmp($answer, (string) $config['max']) > 0) {
            $codes[] = 'out_of_range';
        }

        return $codes;
    }

    /** Normalise une borne de configuration, ou refuse sa forme. */
    private function normalizeBound(mixed $bound, string $mode, string $path): ?string
    {
        if ($bound === null || $bound === '') {
            return null;
        }

        if (!is_string($bound)) {
            throw new FormQuestionTypeException('invalid_option', $path);
        }

        return $this->canonicalize(trim($bound), $mode, $path);
    }

    /**
     * Convertit une valeur dans la forme canonique du mode.
     *
     * @throws FormQuestionTypeException quand la forme ou les bornes sont invalides
     */
    private function canonicalize(string $value, string $mode, string $path): string
    {
        if ($mode === 'date') {
            if (preg_match(self::DATE_PATTERN, $value, $matches) !== 1) {
                throw new FormQuestionTypeException('invalid_date', $path);
            }

            [, $year, $month, $day] = $matches;

            if (!checkdate((int) $month, (int) $day, (int) $year)) {
                throw new FormQuestionTypeException('invalid_date', $path);
            }

            return $value;
        }

        if ($mode === 'time') {
            if (preg_match(self::TIME_PATTERN, $value, $matches) !== 1) {
                throw new FormQuestionTypeException('invalid_time', $path);
            }

            return $this->formatTime($matches, $path);
        }

        if (preg_match(self::DATETIME_PATTERN, $value, $matches) !== 1) {
            throw new FormQuestionTypeException('invalid_datetime', $path);
        }

        [, $year, $month, $day, $hour, $minute] = $matches;

        if (!checkdate((int) $month, (int) $day, (int) $year)) {
            throw new FormQuestionTypeException('invalid_datetime', $path);
        }

        $second = $matches[6] ?? '00';

        if ((int) $hour > 23 || (int) $minute > 59 || (int) $second > 59) {
            throw new FormQuestionTypeException('invalid_datetime', $path);
        }

        return sprintf('%s-%s-%sT%s:%s:%sZ', $year, $month, $day, $hour, $minute, $second);
    }

    /**
     * @param array<int, string> $matches
     */
    private function formatTime(array $matches, string $path): string
    {
        [, $hour, $minute] = $matches;
        $second = $matches[3] ?? '00';

        if ((int) $hour > 23 || (int) $minute > 59 || (int) $second > 59) {
            throw new FormQuestionTypeException('invalid_time', $path);
        }

        return sprintf('%s:%s:%s', $hour, $minute, $second);
    }
}
