<?php

declare(strict_types=1);

namespace YTassy\Tycms\Lib\Markdown;

use League\CommonMark\GithubFlavoredMarkdownConverter;
use YTassy\Tycms\Lib\HtmlSanitizer\HtmlSanitizer;

/**
 * Convertit une source Markdown en HTML sûr.
 *
 * Les shortcodes et marqueurs sont rendus littéralement dans le HTML pour que
 * le moteur de shortcodes / le formateur LMS les interprète au chargement.
 */
final class MarkdownRenderer
{
    public function __construct(private readonly int $maxInputBytes = 2_000_000)
    {
    }

    public function maxInputBytes(): int
    {
        return $this->maxInputBytes;
    }

    public function render(string $markdown): string
    {
        if (strlen($markdown) > $this->maxInputBytes) {
            throw new MarkdownLimitException('La source Markdown dépasse la taille maximale.');
        }

        $protector = new MarkdownShortcodeProtector();
        $protected = $protector->protect($markdown);

        $converter = new GithubFlavoredMarkdownConverter([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 50,
        ]);
        $html = (string) $converter->convert($protected);
        $html = $protector->restore($html);

        return HtmlSanitizer::sanitize($html, max($this->maxInputBytes, strlen($html)));
    }
}
