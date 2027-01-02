<?php

declare(strict_types=1);

namespace YTassy\Tycms\Lib\Markdown;

/**
 * Protège les shortcodes et les marqueurs historiques pendant une conversion
 * Markdown/HTML. Les marqueurs restent dans le texte ; leur contenu Markdown
 * est rendu normalement, sauf le bloc DIAGRAM qui contient du code Mermaid.
 */
final class MarkdownShortcodeProtector
{
    private int $counter = 0;

    /** @var array<string, string> */
    private array $replacements = [];

    public function protect(string $value): string
    {
        $this->counter = 0;
        $this->replacements = [];

        // Le code Mermaid ne doit pas être interprété comme du Markdown.
        $value = $this->replace(
            $value,
            '~\[\[DIAGRAM(?:,[^\]]*)?\]\].*?\[\[/DIAGRAM\]\]~is',
        );

        // Toutes les balises de shortcode : [[...]] et [[/...]].
        $value = $this->replace($value, '~\[\[[^\]]+\]\]~s');

        // Marqueurs historiques, avec ou sans paramètres.
        $value = $this->replace(
            $value,
            '~\[(?:SECTION_BUILDER|SB_?\d+|SBNOT_?\d+|NOTE|NOTE_AL\d+|TEXT_AL\d+|LESSON|LESSON_BTN|COURSE_BTN|ALL_LESSONS|CONTENTS|PRINT_BTN|PRINT_ONLY|NO_PRINT_ONLY|IF_ACCEPTED|IF_NOT_ACCEPTED|IF_ROLE|ACCEPT_BTN|ACCEPTED_DATE|MODULE|PAGE|SURVEY|YT|EXT|URL|VIDEO|AUDIO|END)(?:,[^\]]*)?\](?!\()~i',
        );

        // Anciens délimiteurs texte et commentaires.
        $value = $this->replace($value, '~/\*\*[\s\S]*?\*\*/~');
        $value = $this->replace($value, '~\*\*/~');

        return $value;
    }

    public function restore(string $value): string
    {
        return $this->replacements === [] ? $value : strtr($value, $this->replacements);
    }

    private function replace(string $value, string $pattern): string
    {
        $result = preg_replace_callback(
            $pattern,
            function (array $matches): string {
                $placeholder = 'TYCMSMDPLACEHOLDER' . $this->counter . 'END';
                $this->counter++;
                $this->replacements[$placeholder] = $matches[0];

                return $placeholder;
            },
            $value,
        );

        return $result ?? $value;
    }
}
