<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1;

/**
 * Documentation statique d'une extension pour la référence MCP.
 *
 * Les sections sont exposées uniquement par `tycms.reference` (section
 * `extensions`). Elles ne sont pas ajoutées aux consignes d'initialisation.
 */
interface IAutomationMcpDocumentationProvider
{
    /**
     * Sections propres à l'extension, indexées par une clé locale.
     *
     * @return array<string, array{title: string, markdown: string}>
     */
    public function coreOnMcpReference(): array;
}
