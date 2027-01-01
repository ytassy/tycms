<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderResult;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\Breadcrumb;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\ContentTemplate;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\TemplateResponse;

/** Rendu des contenus de page dans la template du Space. */
interface Templates
{
    /** @return object Paramètres de configuration de la template. */
    public function getParams(string $templateName, ?int $spaceId = null): object;

    /** @return array<string, mixed> Configuration globale transmise à la RIA. */
    public function getRiaGlobalVariables(array $templateColors): array;

    public function render(
        string|PageRenderResult|ContentTemplate $content,
        ?int $spaceId = null,
        ?string $title = null,
        ?Breadcrumb $breadcrumb = null,
        bool $showSubHeaderTitle = true,
    ): TemplateResponse;
}
