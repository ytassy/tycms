<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionTypeException;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\IFormQuestionType;

/**
 * Base des types natifs de `plg_form`.
 *
 * Elle ne fournit que des comportements neutres : un type qui ne surcharge pas
 * `normalizeAnswer` accepte la valeur telle quelle, et un type à configuration
 * vide n'écrit rien. Les helpers de lecture de configuration refusent les
 * valeurs hors bornes par une exception à code stable.
 */
abstract class AbstractQuestionType extends BaseApplicationItem implements IFormQuestionType
{
    public function getDefaultConfig(): array
    {
        return [];
    }

    public function getDefaultAnswer(array $question): mixed
    {
        return null;
    }

    public function normalizeConfig(array $config): array
    {
        return $config;
    }

    public function normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed
    {
        return $answer;
    }

    public function validateAnswer(mixed $answer, FormQuestionContext $context): array
    {
        return [];
    }

    public function getPublicConfig(array $question, FormQuestionContext $context): array
    {
        $config = $question['config'] ?? [];

        return is_array($config) ? $config : [];
    }

    /**
     * Refuse une clé de configuration non déclarée par le type.
     *
     * @param array<string, mixed> $config
     * @param list<string> $allowed
     *
     * @throws FormQuestionTypeException
     */
    protected function assertKnownKeys(array $config, array $allowed, string $path): void
    {
        foreach (array_keys($config) as $key) {
            if (!in_array($key, $allowed, true)) {
                throw new FormQuestionTypeException('unknown_property', $path . '.' . $key);
            }
        }
    }

    /**
     * Lit une longueur maximale bornée dans la configuration.
     *
     * @param array<string, mixed> $config
     */
    protected function readMaxLength(array $config, int $default, int $maximum): int
    {
        $value = $config['max_length'] ?? $default;

        if (!is_int($value) || $value < 1 || $value > $maximum) {
            throw new FormQuestionTypeException('invalid_max_length', 'config.max_length');
        }

        return $value;
    }

    /**
     * Lit une valeur entière bornée, ou son défaut.
     *
     * @param array<string, mixed> $config
     */
    protected function readIntOption(array $config, string $key, int $default, int $min, int $max): int
    {
        $value = $config[$key] ?? $default;

        if (!is_int($value) || $value < $min || $value > $max) {
            throw new FormQuestionTypeException('invalid_option', 'config.' . $key);
        }

        return $value;
    }
}
