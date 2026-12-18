<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\Template;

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

    /** @param list<BreadcrumbItem> $items */
    public function __construct(array $items)
    {
        if (count($items) > 10) {
            throw new \InvalidArgumentException('Un fil d’Ariane ne peut pas dépasser dix éléments.');
        }

        $this->items = array_values($items);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }
}
