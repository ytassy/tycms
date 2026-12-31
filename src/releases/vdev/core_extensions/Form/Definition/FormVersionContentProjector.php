<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Definition;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormQuestionContext;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormRendererMode;
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormContentFormat;
use YTassy\Tycms\CoreExts\Form\Question\FormQuestionTypeRegistry;
use YTassy\Tycms\Lib\HtmlSanitizer\HtmlSanitizer;

/**
 * Projette le contenu validé d'une version vers une donnée de présentation.
 *
 * La projection ne remplace jamais une définition de confiance : le serveur
 * relit toujours la version stockée. Elle résout les textes déclarés localisés,
 * retire les données internes de calcul et ne sérialise ni callback ni secret.
 * Le mot « document » seul est réservé à la ressource d'une extension hôte.
 */
final class FormVersionContentProjector
{
    public function __construct(private readonly FormQuestionTypeRegistry $types)
    {
    }

    /**
     * @param array<string, mixed> $content
     * @param callable(mixed, string): string $localize Résout variante et clé `LG_`.
     * @return array<string, mixed>
     */
    public function project(array $content, string $locale, callable $localize): array
    {
        $settings = $content['settings'] ?? [];
        $background = $settings['background_color'] ?? null;

        $projected = [
            'schema_version' => $content['schema_version'] ?? FormVersionContentValidator::SCHEMA_VERSION,
            'pages' => [],
            'rules' => $content['rules'] ?? [],
            'evaluation' => null,
            'settings' => [
                // Le message est du texte riche : le rendu repurifie toujours.
                'store_responses' => ($settings['store_responses'] ?? true) !== false,
                'show_scenario_result' => ($settings['show_scenario_result'] ?? false) === true,
                'success_message' => HtmlSanitizer::sanitize($localize($settings['success_message'] ?? '', $locale)),
                'previous_label' => $localize($settings['previous_label'] ?? '', $locale),
                'next_label' => $localize($settings['next_label'] ?? '', $locale),
                'max_width' => $settings['max_width'] ?? null,
                'background_color' => $background,
                'background_text' => $settings['background_text'] ?? 'dark',
                'after_submit' => $settings['after_submit'] ?? ['mode' => 'message', 'redirect_path' => ''],
            ],
        ];

        if (($content['evaluation'] ?? null) !== null) {
            $projected['evaluation'] = $this->projectEvaluation($content['evaluation'], $locale, $localize);
        }

        foreach ($content['pages'] ?? [] as $page) {
            $projected['pages'][] = [
                'id' => $page['id'],
                'kind' => 'page',
                'title' => $localize($page['title'] ?? '', $locale),
                'sections' => array_map(
                    fn (array $section): array => $this->projectSection($section, $content, $locale, $localize),
                    $page['sections'] ?? [],
                ),
            ];
        }

        return $projected;
    }

    /**
     * @param array<string, mixed> $section
     * @param array<string, mixed> $content
     * @param callable(mixed, string): string $localize
     * @return array<string, mixed>
     */
    private function projectSection(array $section, array $content, string $locale, callable $localize): array
    {
        return [
            'id' => $section['id'],
            'kind' => 'section',
            'title' => $localize($section['title'] ?? '', $locale),
            'show_title' => ($section['show_title'] ?? false) === true,
            'elements' => array_map(
                fn (array $element): array => $this->projectElement($element, $content, $locale, $localize),
                $section['elements'] ?? [],
            ),
        ];
    }

    /**
     * @param array<string, mixed> $element
     * @param array<string, mixed> $content
     * @param callable(mixed, string): string $localize
     * @return array<string, mixed>
     */
    private function projectElement(array $element, array $content, string $locale, callable $localize): array
    {
        $kind = (string) ($element['kind'] ?? '');
        $type = (string) ($element['type'] ?? '');
        $definition = $this->types->find($type);
        $handler = $this->types->handler($type);

        // Un type absent conserve son nœud identifiable mais n'expose ni
        // configuration ni substitut : le runtime refusera la soumission.
        if ($definition === null || $handler === null) {
            return [
                'id' => $element['id'] ?? null,
                'kind' => $kind,
                'type' => $type,
                'ui' => $element['ui'] ?? [],
                'unavailable' => true,
            ];
        }

        // Les options de présentation peuvent porter un texte localisé,
        // comme le texte d'invite d'un champ.
        $ui = is_array($element['ui'] ?? null) ? $element['ui'] : [];

        foreach ($definition->localizedUiPaths as $localizedPath) {
            $this->resolvePath($ui, explode('.', $localizedPath), $localize, $locale);
        }

        $projected = [
            'id' => $element['id'],
            'kind' => $kind,
            'type' => $type,
            'ui' => $ui,
        ];

        if ($kind === 'static') {
            if ($definition->contentKey === 'content') {
                $staticContent = $localize($element['content'] ?? '', $locale);

                // Défense en profondeur : le stockage est déjà purifié, mais une
                // version importée ou ancienne ne doit jamais atteindre le DOM.
                $projected['content'] = $definition->contentFormat === FormContentFormat::HTML
                    ? HtmlSanitizer::sanitize($staticContent)
                    : $staticContent;
            }

            if (array_key_exists('help', $element)) {
                $projected['help'] = $localize($element['help'], $locale);
            }
        }

        if ($kind === 'question') {
            $projected['label'] = $localize($element['label'] ?? '', $locale);
            $projected['help'] = $localize($element['help'] ?? '', $locale);
            $projected['required'] = ($element['required'] ?? false) === true;
            $projected['default'] = $element['default'] ?? null;
            $projected['validation'] = $element['validation'] ?? [];
        }

        $context = new FormQuestionContext(
            question: $element,
            content: $content,
            mode: FormRendererMode::CREATE,
            locale: $locale,
        );

        $config = $handler->getPublicConfig($element, $context);

        // Une configuration d'évaluation reste interne : seuls l'ID et le
        // libellé des options sont utiles avant une soumission.
        unset($config['coefficient'], $config['hidden_policy']);

        foreach ($definition->localizedConfigPaths as $path) {
            $this->resolvePath($config, explode('.', $path), $localize, $locale);
        }

        // Les libellés d'options statiques suivent la locale demandée ; les
        // options dynamiques sont déjà préparées par le scénario.
        if (isset($config['options_source']['options']) && is_array($config['options_source']['options'])) {
            foreach ($config['options_source']['options'] as $index => $option) {
                if (isset($option['label'])) {
                    $config['options_source']['options'][$index]['label'] = $localize($option['label'], $locale);
                }
            }
        }

        $projected['config'] = $config;

        return $projected;
    }

    /**
     * @param array<string, mixed> $evaluation
     * @param callable(mixed, string): string $localize
     * @return array<string, mixed>
     */
    private function projectEvaluation(array $evaluation, string $locale, callable $localize): array
    {
        // Les scores et coefficients restent côté serveur : la projection ne
        // contient que ce qui sert à afficher les choix.
        return [
            'axes' => array_map(
                static fn (array $axis): array => [
                    'id' => $axis['id'],
                    'label' => $localize($axis['label'] ?? '', $locale),
                ],
                $evaluation['axes'] ?? [],
            ),
            'options' => array_map(
                static fn (array $option): array => [
                    'id' => $option['id'],
                    'label' => $localize($option['label'] ?? '', $locale),
                ],
                $evaluation['options'] ?? [],
            ),
        ];
    }

    /**
     * Résout un chemin localisé de configuration, par exemple `label`.
     *
     * @param array<string, mixed> $node
     * @param list<string> $segments
     * @param callable(mixed, string): string $localize
     */
    private function resolvePath(array &$node, array $segments, callable $localize, string $locale): void
    {
        $segment = array_shift($segments);

        if ($segment === null || !array_key_exists($segment, $node)) {
            return;
        }

        if ($segments === []) {
            $node[$segment] = $localize($node[$segment], $locale);

            return;
        }

        if (is_array($node[$segment])) {
            $this->resolvePath($node[$segment], $segments, $localize, $locale);
        }
    }
}
