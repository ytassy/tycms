<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Mcp;

use YTassy\Tycms\CoreExts\Automation\Language\Limits;

/**
 * Rendu Markdown de la référence MCP complète.
 *
 * L'agent reçoit le même contenu par `tycms.reference` en JSON ; ce rendu sert
 * la lecture humaine et une copie téléchargeable, avec les exemples du
 * langage.
 */
final class McpReferenceMarkdown
{
    /**
     * @param array<string, mixed> $reference Sortie de `McpToolCatalog::reference()`.
     */
    public static function render(array $reference, ?Limits $limits = null): string
    {
        $lines = [
            '# TyCMS — référence du serveur MCP',
            '',
            'Document généré par le serveur MCP. Le langage, les fonctions standard et le modèle du '
                . 'site sont décrits ici ; le catalogue d’actions est fourni par tycms.list_actions '
                . 'et tycms.get_actions.',
            '',
            McpLanguageGuide::markdown($limits),
            '',
            McpDomainGuide::markdown(),
            '',
        ];

        $pageStyles = $reference['pageStyles'] ?? null;

        if (is_array($pageStyles)) {
            $lines[] = '## Styles communs des composants';
            $lines[] = '';
            $lines[] = (string) ($pageStyles['principe'] ?? '');
            $lines[] = '';
            $lines[] = '```json';
            array_push($lines, ...explode("\n", (string) json_encode(
                $pageStyles['schema'] ?? [],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            )));
            $lines[] = '```';
            $lines[] = '';
        }

        $lines = [
            ...$lines,
            '## Fonctions standard',
            '',
            'Les signatures ci-dessous sont descriptives : les arguments se passent '
                . 'toujours positionnellement et dans l’ordre indiqué.',
            '',
        ];

        $namespace = null;

        foreach ($reference['functions'] ?? [] as $function) {
            if (($function['namespace'] ?? '') !== $namespace) {
                $namespace = $function['namespace'];
                $lines[] = '### `' . $namespace . '`';
                $lines[] = '';
            }

            $lines[] = '- `' . $function['signature'] . '` — ' . self::cell($function['description']);
        }

        $extensions = $reference['extensions'] ?? [];

        if (is_array($extensions) && $extensions !== []) {
            $lines[] = '';
            $lines[] = '## Documentation des extensions';
            $lines[] = '';

            foreach ($extensions as $ownerId => $sections) {
                if (!is_array($sections)) {
                    continue;
                }

                foreach ($sections as $section) {
                    if (!is_array($section)) {
                        continue;
                    }

                    $lines[] = '### ' . self::cell((string) $ownerId)
                        . ' — ' . self::cell((string) ($section['title'] ?? ''));
                    $lines[] = '';
                    $lines[] = trim((string) ($section['markdown'] ?? ''));
                    $lines[] = '';
                }
            }
        }

        $lines[] = '';
        $lines[] = '## Actions métier';
        $lines[] = '';
        $lines[] = 'Le catalogue n’est pas recopié ici pour rester léger. Utilisez '
            . '`tycms.list_actions` pour la liste résumée et `tycms.get_actions` pour les '
            . 'paramètres, l’exemple d’appel et le schéma de retour des actions choisies.';
        $lines[] = '';

        return implode("\n", $lines);
    }

    private static function cell(string $value): string
    {
        return trim(str_replace(['|', "\r", "\n"], ['\\|', ' ', ' '], $value));
    }
}
