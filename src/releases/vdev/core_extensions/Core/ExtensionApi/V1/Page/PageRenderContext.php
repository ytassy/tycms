<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page;

use YTassy\Tycms\Tools\HtmlTools;

/** Services de rendu limités à l'opération courante ; jamais sérialisés pour Vue. */
final readonly class PageRenderContext
{
    public function __construct(
        public int $pageId,
        public int $spaceId,
        public string $locale,
        public PageRenderMode $mode,
        private \Closure $renderChildren,
        private \Closure $visibility,
        private \Closure $classes,
        private \Closure $projectText,
    ) {
    }

    public function renderItems(array $items): string
    {
        return ($this->renderChildren)($items);
    }

    /** Enveloppe prête à l'emploi pour les styles et la visibilité d'un corps. */
    public function renderZone(object $zone): string
    {
        if (!$this->isVisible($zone->props)) {
            return '';
        }

        return '<div class="' . HtmlTools::escape($this->cssClasses($zone->props))
            . '" data-page-node="' . HtmlTools::escape($zone->id) . '">'
            . $this->renderItems($zone->items) . '</div>';
    }

    public function isVisible(object $props): bool
    {
        return ($this->visibility)($props);
    }

    public function cssClasses(object $props): string
    {
        return ($this->classes)($props);
    }

    public function text(mixed $value): string
    {
        return ($this->projectText)($value);
    }
}
