<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

use YTassy\Tycms\CoreExts\Form\Definition\FormTextLimits;
use YTassy\Tycms\CoreExts\Form\Definition\LocalizedText;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\Question\FormQuestionTypeException;

/**
 * Base des questions à options.
 *
 * La source est soit une liste statique portée par la version, soit une clé de
 * scénario préparée par `plg_automation`. Les options effectives viennent de la
 * configuration quand elles sont statiques, sinon du contexte fourni par le
 * runtime ; un libellé d'option n'est jamais utilisé comme identifiant.
 */
abstract class AbstractOptionsQuestionType extends AbstractQuestionType
{
    public const MAX_OPTIONS = 500;
    public const MAX_OPTION_VALUE_LENGTH = 255;

    public function getDefaultConfig(): array
    {
        return ['options_source' => ['mode' => 'static', 'options' => []]];
    }

    public function normalizeConfig(array $config): array
    {
        $this->assertKnownKeys($config, ['options_source'], 'config');

        return ['options_source' => $this->normalizeOptionsSource($config['options_source'] ?? null)];
    }

    public function getPublicConfig(array $question, FormQuestionContext $context): array
    {
        return [
            'options_source' => $question['config']['options_source'] ?? ['mode' => 'static', 'options' => []],
            'options' => $context->options,
        ];
    }

    /**
     * Options sur lesquelles la réponse est réellement validée.
     *
     * @param array<string, mixed> $question
     * @return list<array{value: string, label: string, disabled: bool}>
     */
    protected function effectiveOptions(array $question, FormQuestionContext $context): array
    {
        $source = $question['config']['options_source'] ?? [];

        if (($source['mode'] ?? null) === 'static') {
            $options = [];

            foreach ($source['options'] ?? [] as $option) {
                $options[] = [
                    'value' => (string) $option['value'],
                    'label' => '',
                    'disabled' => ($option['disabled'] ?? false) === true,
                ];
            }

            return $options;
        }

        return array_map(
            static fn (array $option): array => [
                'value' => (string) $option['value'],
                'label' => (string) ($option['label'] ?? ''),
                'disabled' => ($option['disabled'] ?? false) === true,
            ],
            $context->options,
        );
    }

    /**
     * Vérifie qu'un identifiant appartient à une option nouvellement choisissable.
     *
     * @param list<array{value: string, label: string, disabled: bool}> $options
     */
    protected function isSelectable(mixed $value, array $options, bool $allowDisabled = false): bool
    {
        if (!is_string($value)) {
            return false;
        }

        foreach ($options as $option) {
            if ($option['value'] === $value) {
                return $allowDisabled || !$option['disabled'];
            }
        }

        return false;
    }

    /** @return array{mode: string, options?: list<array{value: string, label: mixed, disabled: bool}>} */
    private function normalizeOptionsSource(mixed $source): array
    {
        if (!is_array($source) || array_is_list($source)) {
            throw new FormQuestionTypeException('invalid_options_source', 'config.options_source');
        }

        $mode = $source['mode'] ?? null;

        if ($mode === 'static') {
            $this->assertKnownKeys($source, ['mode', 'options'], 'config.options_source');

            return ['mode' => 'static', 'options' => $this->normalizeStaticOptions($source['options'] ?? [])];
        }

        if ($mode === 'automation') {
            $this->assertKnownKeys($source, ['mode', 'scenario_key'], 'config.options_source');

            $scenarioKey = $source['scenario_key'] ?? null;

            if (!is_string($scenarioKey) || preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/', $scenarioKey) !== 1) {
                throw new FormQuestionTypeException('invalid_scenario_key', 'config.options_source.scenario_key');
            }

            return ['mode' => 'automation', 'scenario_key' => $scenarioKey];
        }

        throw new FormQuestionTypeException('invalid_options_source', 'config.options_source.mode');
    }

    /** @return list<array{value: string, label: mixed, disabled: bool}> */
    private function normalizeStaticOptions(mixed $options): array
    {
        if (!is_array($options) || !array_is_list($options)) {
            throw new FormQuestionTypeException('invalid_options_source', 'config.options_source.options');
        }

        if (count($options) > self::MAX_OPTIONS) {
            throw new FormQuestionTypeException('too_many_options', 'config.options_source.options');
        }

        $normalized = [];
        $seen = [];

        foreach ($options as $index => $option) {
            $path = 'config.options_source.options.' . $index;

            if (!is_array($option) || array_is_list($option)) {
                throw new FormQuestionTypeException('invalid_option', $path);
            }

            $this->assertKnownKeys($option, ['value', 'label', 'disabled'], $path);

            $value = $option['value'] ?? null;

            if (!is_string($value) || $value === '' || mb_strlen($value) > self::MAX_OPTION_VALUE_LENGTH) {
                throw new FormQuestionTypeException('invalid_option_value', $path . '.value');
            }

            if (array_key_exists($value, $seen)) {
                throw new FormQuestionTypeException('duplicate_option_value', $path . '.value');
            }

            $seen[$value] = true;

            LocalizedText::assertLocalized($option['label'] ?? null, $path . '.label', FormTextLimits::LABEL);

            $disabled = $option['disabled'] ?? false;

            if (!is_bool($disabled)) {
                throw new FormQuestionTypeException('invalid_option', $path . '.disabled');
            }

            $normalized[] = [
                'value' => $value,
                'label' => $option['label'],
                'disabled' => $disabled,
            ];
        }

        return $normalized;
    }
}
