<?php

namespace YTassy\Tycms\CoreExts\Core\Helper\ShortCode;

/**
 * Onglets Bootstrap pour un texte riche.
 *
 * Syntaxe :
 *   [[TABS]]
 *     [[TAB, Premier onglet]] ... [[/TAB]]
 *     [[TAB, Second onglet]] ... [[/TAB]]
 *   [[/TABS]]
 *
 * La version écran utilise les onglets Bootstrap ; la version imprimable
 * reprend tous les contenus à la suite. Le contenu est déjà rendu par les
 * autres shortcodes et n'est pas re-parcouru ici.
 */
final class TabsShortCode
{
    public static function replace(string $html): string
    {
        for ($pass = 0; $pass < 10; $pass++) {
            $changed = false;
            $result = preg_replace_callback(
                '~\[\[TABS\]\](?<content>(?:(?!\[\[TABS\]\]).)*?)\[\[/TABS\]\]~is',
                static function (array $match) use (&$changed): string {
                    $changed = true;
                    return self::render($match['content']);
                },
                $html,
            );
            if ($result === null) {
                break;
            }
            $html = $result;
            if (!$changed) {
                break;
            }
        }

        return $html;
    }

    private static function render(string $content): string
    {
        $matches = [];
        if (preg_match_all(
            '~\[\[TAB,([^\]]+)\]\](?<content>.*?)\[\[/TAB\]\]~is',
            $content,
            $matches,
            PREG_SET_ORDER,
        ) < 1) {
            return $content;
        }

        $prefix = 'tycms-tabs-' . bin2hex(random_bytes(8));
        $print = '<div class="tycms-tabs-print print-only">';
        $nav = '';
        $panes = '';

        foreach ($matches as $index => $match) {
            $label = trim(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($label === '') {
                $label = 'Onglet ' . ($index + 1);
            }
            $label = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $id = $prefix . '-' . ($index + 1);
            $active = $index === 0;

            $print .= '<div class="tycms-tab-print">'
                . '<p class="tycms-tab-print-title"><strong>' . $label . '</strong></p>'
                . $match['content'] . '</div>';

            $nav .= '<li class="nav-item" role="presentation">'
                . '<button class="nav-link' . ($active ? ' active' : '') . '"'
                . ' id="' . $id . '-tab" data-bs-toggle="tab" data-bs-target="#' . $id . '"'
                . ' type="button" role="tab" aria-controls="' . $id . '"'
                . ' aria-selected="' . ($active ? 'true' : 'false') . '">' . $label . '</button></li>';

            $panes .= '<div class="tab-pane fade' . ($active ? ' show active' : '') . '"'
                . ' id="' . $id . '" role="tabpanel" aria-labelledby="' . $id . '-tab">'
                . $match['content'] . '</div>';
        }

        $print .= '</div>';
        $screen = '<div class="tycms-tabs d-print-none">'
            . '<ul class="nav nav-tabs" role="tablist">' . $nav . '</ul>'
            . '<div class="tab-content">' . $panes . '</div></div>';

        return $print . $screen;
    }
}
