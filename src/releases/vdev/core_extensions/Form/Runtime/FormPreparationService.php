<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Runtime;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\Services\AutomationServices;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\Form\Definition\FormTextLimits;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormContentFormat;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Runtime\FormRuntimeException;
use YTassy\Tycms\CoreExts\Form\Plugin;
use YTassy\Tycms\Lib\HtmlSanitizer\HtmlSanitizer;

/**
 * Applique les patches d'un scénario de préparation à une copie de la version.
 *
 * Le contenu stocké n'est jamais modifié. Une copie sert à la projection et à
 * la validation de soumission ; les options préparées deviennent une source
 * statique sur cette copie. Le scénario est exécuté sans run ni outbox.
 */
final class FormPreparationService extends BaseHelper
{
    private const MAX_PATCHES = 100;
    private const MAX_DYNAMIC_OPTIONS = 100;

    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    /**
     * @param array<string, mixed> $content
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function prepare(array $content, string $locale, int $spaceId, array $context): array
    {
        $scenarioKey = $content['automations']['display_scenario'] ?? null;

        if (!is_string($scenarioKey) || $scenarioKey === '' || ($context['run_preparation'] ?? true) === false) {
            return $content;
        }

        $cacheKey = implode('|', [
            (string) ($context['form_id'] ?? 0),
            (string) ($context['version_id'] ?? 0),
            $locale,
            (string) $spaceId,
            (string) ($context['owner_extension'] ?? ''),
            (string) ($context['owner_type'] ?? ''),
            (string) ($context['owner_id'] ?? ''),
            (string) ($context['visitor_user_id'] ?? 0),
            $scenarioKey,
        ]);

        if (isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }

        $plugin = $this->formPlugin();

        if ($plugin === null) {
            throw new FormRuntimeException('preparation_unavailable');
        }

        $automation = $this->app->getExtensions()['plg_automation'] ?? null;

        if ($automation === null) {
            $this->logWarning('Automatisation de préparation indisponible.', [
                'space_id' => $spaceId,
                'form_id' => (int) ($context['form_id'] ?? 0),
                'version_id' => (int) ($context['version_id'] ?? 0),
            ], 'FORM_AUTOMATION_UNAVAILABLE', 'form');

            throw new FormRuntimeException('preparation_unavailable');
        }

        $input = [
            'space_id' => $spaceId,
            'form_id' => (int) ($context['form_id'] ?? 0),
            'version_id' => (int) ($context['version_id'] ?? 0),
            'locale' => $locale,
            'owner_extension' => (string) ($context['owner_extension'] ?? ''),
            'owner_type' => (string) ($context['owner_type'] ?? ''),
            'owner_id' => (string) ($context['owner_id'] ?? ''),
            'visitor_user_id' => $context['visitor_user_id'] ?? null,
        ];

        try {
            $result = $this->getExtensionService(AutomationServices::class)
                ->runner()
                ->runTransient($spaceId, 'form.display.prepare', $scenarioKey, $input);
        } catch (\Throwable $exception) {
            $this->preparationFailure($spaceId, $context, 'FORM_PREPARATION_FAILED');
            $this->logException($exception);
            throw new FormRuntimeException('preparation_failed');
        }

        if (($result['status'] ?? '') !== 'success') {
            $this->preparationFailure($spaceId, $context, 'FORM_PREPARATION_FAILED');
            throw new FormRuntimeException('preparation_failed');
        }

        $prepared = $this->applyPatches($content, $result['output'] ?? null, $plugin, $spaceId, $context);
        $this->cache[$cacheKey] = $prepared;

        return $prepared;
    }

    /**
     * @param array<string, mixed> $content
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function applyPatches(
        array $content,
        mixed $output,
        Plugin $plugin,
        int $spaceId,
        array $context,
    ): array {
        if (!is_array($output) || !is_array($output['patches'] ?? null) || !array_is_list($output['patches'])) {
            $this->preparationFailure($spaceId, $context, 'FORM_PREPARATION_INVALID');
            throw new FormRuntimeException('preparation_failed');
        }

        $patches = $output['patches'];

        if (count($patches) > self::MAX_PATCHES) {
            $this->preparationFailure($spaceId, $context, 'FORM_PREPARATION_INVALID');
            throw new FormRuntimeException('preparation_failed');
        }

        // Copie profonde : aucune écriture ne doit atteindre la version stockée.
        try {
            $patched = json_decode(
                json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
        } catch (\Throwable $exception) {
            $this->preparationFailure($spaceId, $context, 'FORM_PREPARATION_INVALID');
            $this->logException($exception);
            throw new FormRuntimeException('preparation_failed');
        }
        $types = $plugin->getQuestionTypeRegistry();

        foreach ($patches as $patch) {
            try {
                $this->applyPatch($patched, $patch, $types);
            } catch (\Throwable $exception) {
                $this->logException($exception);
                $this->preparationFailure($spaceId, $context, 'FORM_PREPARATION_INVALID');
                throw new FormRuntimeException('preparation_failed');
            }
        }

        return $patched;
    }

    /**
     * @param array<string, mixed> $content
     * @param array<string, mixed> $patch
     */
    private function applyPatch(array &$content, array $patch, mixed $types): void
    {
        $target = $patch['target'] ?? null;
        $kind = $patch['kind'] ?? null;

        if (!is_string($target) || trim($target) === '' || !is_string($kind)) {
            throw new \InvalidArgumentException('Cible de patch invalide.');
        }

        $allowedKeys = $kind === 'options' ? ['target', 'kind', 'options'] : ['target', 'kind', 'value'];
        $patchKeys = array_keys($patch);
        sort($patchKeys);
        sort($allowedKeys);

        if ($patchKeys !== $allowedKeys) {
            throw new \InvalidArgumentException('Propriétés de patch invalides.');
        }

        $this->patchElement($content, $target, function (array &$element) use ($kind, $patch, $types): void {
            $type = (string) ($element['type'] ?? '');
            $definition = $types?->find($type);

            if ($definition === null) {
                throw new \InvalidArgumentException('Type de question inconnu.');
            }

            if ($kind === 'options') {
                if (($element['kind'] ?? null) !== 'question' || !in_array($type, [
                    'form.question.select', 'form.question.radio', 'form.question.checkbox',
                ], true)) {
                    throw new \InvalidArgumentException('Options interdites sur cet élément.');
                }

                $element['config']['options_source'] = [
                    'mode' => 'static',
                    'options' => $this->options($patch['options'] ?? null),
                ];

                return;
            }

            if ($kind === 'text') {
                if (($element['kind'] ?? null) !== 'static' || $definition->contentKey !== 'content') {
                    throw new \InvalidArgumentException('Texte interdit sur cet élément.');
                }

                $value = $this->text($patch['value'] ?? null, FormTextLimits::CONTENT, true);
                $element['content'] = $definition->contentFormat === FormContentFormat::HTML
                    ? HtmlSanitizer::sanitize($value)
                    : $value;

                return;
            }

            if (($element['kind'] ?? null) !== 'question') {
                throw new \InvalidArgumentException('Patch réservé aux questions.');
            }

            if ($kind === 'label') {
                $element['label'] = $this->text($patch['value'] ?? null, FormTextLimits::LABEL);

                return;
            }

            if ($kind === 'help') {
                $element['help'] = $this->text($patch['value'] ?? null, FormTextLimits::HELP, true);

                return;
            }

            if ($kind === 'placeholder') {
                if (!in_array('placeholder', $definition->uiKeys, true)) {
                    throw new \InvalidArgumentException('Placeholder interdit sur ce type.');
                }

                $element['ui']['placeholder'] = $this->text(
                    $patch['value'] ?? null,
                    FormTextLimits::PLACEHOLDER,
                    true,
                );

                return;
            }

            throw new \InvalidArgumentException('Type de patch inconnu.');
        });
    }

    /** @return list<array{value: string, label: string, disabled: bool}> */
    private function options(mixed $options): array
    {
        if (!is_array($options) || !array_is_list($options) || count($options) > self::MAX_DYNAMIC_OPTIONS) {
            throw new \InvalidArgumentException('Liste d’options invalide.');
        }

        $result = [];
        $seen = [];

        foreach ($options as $option) {
            if (!is_array($option)
                || array_diff(array_keys($option), ['value', 'label', 'disabled']) !== []
                || !array_key_exists('value', $option)
                || !array_key_exists('label', $option)) {
                throw new \InvalidArgumentException('Option invalide.');
            }

            $value = $option['value'];
            $label = $option['label'];
            $disabled = $option['disabled'] ?? false;

            if (!is_string($value) || $value === '' || mb_strlen($value) > 255 || isset($seen[$value])) {
                throw new \InvalidArgumentException('Valeur d’option invalide ou dupliquée.');
            }

            if (!is_string($label) || $label === '' || mb_strlen($label) > 200) {
                throw new \InvalidArgumentException('Libellé d’option invalide.');
            }

            if (!is_bool($disabled)) {
                throw new \InvalidArgumentException('État d’option invalide.');
            }

            $seen[$value] = true;
            $result[] = ['value' => $value, 'label' => $label, 'disabled' => $disabled];
        }

        return $result;
    }

    private function text(mixed $value, int $maxLength, bool $allowEmpty = false): string
    {
        if (!is_string($value) || mb_strlen($value) > $maxLength) {
            throw new \InvalidArgumentException('Texte préparé invalide.');
        }

        $value = trim($value);

        if (!$allowEmpty && $value === '') {
            throw new \InvalidArgumentException('Texte préparé vide.');
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $content
     * @param callable(array<string, mixed>&): void $patch
     */
    private function patchElement(array &$content, string $target, callable $patch): void
    {
        foreach ($content['pages'] as &$page) {
            foreach ($page['sections'] as &$section) {
                foreach ($section['elements'] as &$element) {
                    if (!is_array($element)) {
                        continue;
                    }

                    // `target` est soit l'UUID de l'élément, soit le nom
                    // technique stable d'une question.
                    if (($element['id'] ?? null) !== $target
                        && (($element['kind'] ?? null) !== 'question'
                            || ($element['technical_name'] ?? null) !== $target)) {
                        continue;
                    }

                    $patch($element);
                    unset($element, $section, $page);

                    return;
                }
            }
        }

        unset($element, $section, $page);
        throw new \InvalidArgumentException('Cible de patch introuvable.');
    }

    /** @param array<string, mixed> $context */
    private function preparationFailure(int $spaceId, array $context, string $code): void
    {
        $this->logWarning('Préparation d’affichage invalide ou indisponible.', [
            'space_id' => $spaceId,
            'form_id' => (int) ($context['form_id'] ?? 0),
            'version_id' => (int) ($context['version_id'] ?? 0),
            'kind' => $code,
        ], $code, 'form');
    }

    private function formPlugin(): ?Plugin
    {
        $plugin = $this->app->getExtensions()['plg_form'] ?? null;

        return $plugin instanceof Plugin ? $plugin : null;
    }
}
