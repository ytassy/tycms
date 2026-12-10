<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\PageComponents\Support;

use YTassy\Tycms\Lib\Forms\FormOptionContext;
use YTassy\Tycms\Lib\Forms\FormOptionsProvider;

/**
 * Choix de scénario du composant HTML.
 *
 * La liste vient du contexte d'édition, déjà filtré par Space et par droits.
 * La valeur courante est réajoutée à la soumission : un compte qui ne peut pas
 * lister les automatisations doit tout de même pouvoir enregistrer la page sans
 * perdre un scénario déjà valide.
 */
final class ScenarioOptions implements FormOptionsProvider
{
    public function resolve(FormOptionContext $context): array
    {
        $pageContext = $context->getAttribute('pageContext', []);
        $options = is_array($pageContext) && is_array($pageContext['plg_core_page_scenarios'] ?? null)
            ? $pageContext['plg_core_page_scenarios']
            : [];

        $current = $context->getValue('scenario_key');

        if (is_string($current)
            && preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/', $current) === 1
            && !in_array($current, array_column($options, 'value'), true)) {
            $options[] = ['value' => $current, 'label' => 'Scénario actuel (' . $current . ')'];
        }

        return array_merge(
            [['value' => '', 'label' => 'Choisir un scénario publié']],
            $options,
        );
    }
}
