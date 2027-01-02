<?php

declare(strict_types=1);

namespace YTassy\Tycms\Lib\Markdown;

use League\HTMLToMarkdown\HtmlConverter;
use League\HTMLToMarkdown\Converter\StrikethroughConverter;
use League\HTMLToMarkdown\Converter\TableConverter;

/** Convertit du HTML éditorial en source Markdown en préservant les shortcodes. */
final class MarkdownConverter
{
    public function __construct(private readonly int $maxInputBytes = 2_000_000)
    {
    }

    public function convert(string $html): string
    {
        if (strlen($html) > $this->maxInputBytes) {
            throw new MarkdownLimitException('Le HTML dépasse la taille maximale.');
        }

        $protector = new MarkdownShortcodeProtector();
        $protected = $protector->protect($html);
        $converter = new HtmlConverter([
            'header_style' => 'atx',
            'hard_break' => true,
            'strip_tags' => false,
            'remove_nodes' => 'script style',
        ]);
        // L'environnement par défaut de la librairie n'inclut pas les tableaux
        // ni le barré : on les ajoute pour conserver le GFM du contenu riche.
        $converter->getEnvironment()->addConverter(new TableConverter());
        $converter->getEnvironment()->addConverter(new StrikethroughConverter());

        return $protector->restore((string) $converter->convert($protected));
    }
}
