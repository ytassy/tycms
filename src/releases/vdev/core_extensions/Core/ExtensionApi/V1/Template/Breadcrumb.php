<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template;

/**
 * Fil d'Ariane transmis avec le contenu d'une réponse HTML.
 *
 * La template décide de l'emplacement et du style. La limite de dix éléments
 * évite qu'une erreur de construction produise une barre illisible.
 */
final readonly class Breadcrumb
{
    /** @var list<BreadcrumbItem> */
    public array $items;

    /** @param array<mixed> $items */
    public function __construct(array $items)
    {
        if (count($items) > 10) {
            throw new \InvalidArgumentException('Un fil d’Ariane ne peut pas dépasser dix éléments.');
        }

        $validated = [];
        foreach ($items as $item) {
            if (!$item instanceof BreadcrumbItem) {
                throw new \InvalidArgumentException('Élément de fil d’Ariane invalide.');
            }
            $validated[] = $item;
        }

        $this->items = $validated;
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }
}
