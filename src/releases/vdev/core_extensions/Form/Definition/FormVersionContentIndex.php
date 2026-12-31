<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Definition;

use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Question\FormNodeKind;

/**
 * Index des nœuds d'un contenu de version pendant sa validation.
 *
 * Il relie chaque identifiant à son kind, sa page et sa section, ce qui permet
 * de vérifier les références des règles et de savoir si une question peut être
 * masquée par un ancêtre.
 *
 * @internal Utilitaire de validation, jamais persisté.
 */
final class FormVersionContentIndex
{
    /** @var array<string, array{kind: FormNodeKind, node: array<string, mixed>, page_id: ?string, section_id: ?string}> */
    private array $nodes = [];

    /** @var list<array{id: string, kind: FormNodeKind, path: string}> */
    private array $duplicates = [];

    /** @param array<string, mixed> $node */
    public function register(
        string $id,
        FormNodeKind $kind,
        array $node,
        ?string $pageId = null,
        ?string $sectionId = null,
        string $path = '',
    ): void {
        if (array_key_exists($id, $this->nodes)) {
            $this->duplicates[] = ['id' => $id, 'kind' => $kind, 'path' => $path];

            return;
        }

        $this->nodes[$id] = [
            'kind' => $kind,
            'node' => $node,
            'page_id' => $pageId,
            'section_id' => $sectionId,
        ];
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->nodes);
    }

    public function kindOf(string $id): ?FormNodeKind
    {
        return $this->nodes[$id]['kind'] ?? null;
    }

    public function pageOf(string $id): ?string
    {
        return $this->nodes[$id]['page_id'] ?? null;
    }

    public function sectionOf(string $id): ?string
    {
        return $this->nodes[$id]['section_id'] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function node(string $id): ?array
    {
        return $this->nodes[$id]['node'] ?? null;
    }

    /** @return list<array{id: string, kind: FormNodeKind, path: string}> */
    public function duplicates(): array
    {
        return $this->duplicates;
    }

    /** @return array<string, array<string, mixed>> */
    public function questions(): array
    {
        $questions = [];

        foreach ($this->nodes as $id => $node) {
            if ($node['kind'] === FormNodeKind::QUESTION) {
                $questions[$id] = $node['node'];
            }
        }

        return $questions;
    }
}
