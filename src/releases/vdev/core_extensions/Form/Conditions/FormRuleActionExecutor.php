<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Conditions;

/**
 * Applique les règles dans leur ordre déclaré.
 *
 * La première action de visibilité et la première action de valeur sur une
 * cible décident ; les suivantes sont ignorées. Les conditions sont évaluées
 * sur les réponses initiales, jamais sur les valeurs calculées, ce qui évite
 * toute cascade et tout point fixe.
 */
final class FormRuleActionExecutor
{
    public function __construct(
        private readonly FormConditionEvaluator $evaluator = new FormConditionEvaluator(),
    ) {
    }

    /**
     * @param array<string, mixed> $content Contenu de version validé.
     * @param array<string, mixed> $answers Réponses normalisées initiales.
     */
    public function execute(array $content, array $answers): FormConditionResult
    {
        $pages = [];
        $sections = [];
        $elements = [];

        foreach ($content['pages'] ?? [] as $page) {
            if (!is_array($page) || !is_string($page['id'] ?? null)) {
                continue;
            }

            $pageId = $page['id'];
            $pages[$pageId] = true;

            foreach ($page['sections'] ?? [] as $section) {
                if (!is_array($section) || !is_string($section['id'] ?? null)) {
                    continue;
                }

                $sectionId = $section['id'];
                $sections[$sectionId] = $pageId;

                foreach ($section['elements'] ?? [] as $element) {
                    if (is_array($element) && is_string($element['id'] ?? null)) {
                        $elements[$element['id']] = $sectionId;
                    }
                }
            }
        }

        $visibility = [];
        $controlled = [];

        foreach ($content['rules'] ?? [] as $rule) {
            if (!is_array($rule) || ($rule['enabled'] ?? false) !== true) {
                continue;
            }

            $when = $rule['when'] ?? null;

            if (!is_array($when) || !$this->evaluator->evaluate($when, $answers)) {
                continue;
            }

            foreach ($rule['then'] ?? [] as $action) {
                if (!is_array($action)) {
                    continue;
                }

                $kind = $action['action'] ?? null;
                $target = $action['target'] ?? null;

                if (!is_string($kind) || !is_string($target)) {
                    continue;
                }

                if (!isset($pages[$target]) && !isset($sections[$target]) && !isset($elements[$target])) {
                    continue;
                }

                if ($kind === 'show' || $kind === 'hide') {
                    if (!array_key_exists($target, $visibility)) {
                        $visibility[$target] = $kind === 'show';
                    }

                    continue;
                }

                if ($kind === 'set_value' || $kind === 'copy_value') {
                    if (array_key_exists($target, $controlled)) {
                        continue;
                    }

                    if ($kind === 'set_value') {
                        $controlled[$target] = array_key_exists('value', $action) ? $action['value'] : null;
                        continue;
                    }

                    $source = $action['source'] ?? null;
                    $controlled[$target] = is_string($source) ? ($answers[$source] ?? null) : null;
                }
            }
        }

        $effective = [];

        foreach (array_keys($pages) as $pageId) {
            $effective[$pageId] = $visibility[$pageId] ?? true;
        }

        foreach ($sections as $sectionId => $pageId) {
            $effective[$sectionId] = ($visibility[$sectionId] ?? true) && ($effective[$pageId] ?? true);
        }

        foreach ($elements as $elementId => $sectionId) {
            $effective[$elementId] = ($visibility[$elementId] ?? true) && ($effective[$sectionId] ?? true);
        }

        return new FormConditionResult($effective, $controlled);
    }
}
