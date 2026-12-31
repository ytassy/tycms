<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page;

/** Enregistrement public d'un type de composant de page. */
interface PageComponentCatalog
{
    public function register(string $class): void;

    public function withOwner(string $owner, callable $callback): void;
}
