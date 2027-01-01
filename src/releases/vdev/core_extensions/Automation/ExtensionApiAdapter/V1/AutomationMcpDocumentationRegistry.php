<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\IAutomationMcpDocumentationProvider;

/**
 * Collecte et borne la documentation MCP fournie par les extensions.
 */
final class AutomationMcpDocumentationRegistry
{
    private const MAX_KEY_LENGTH = 64;
    private const MAX_TITLE_BYTES = 200;
    private const MAX_SECTION_BYTES = 16384;
    private const MAX_EXTENSION_BYTES = 32768;
    private const MAX_TOTAL_BYTES = 65536;

    /** @var array<string, array<string, array{title: string, markdown: string}>> */
    private array $sections = [];

    public function registerProvider(string $ownerId, IAutomationMcpDocumentationProvider $provider): void
    {
        $this->collect($ownerId, $provider->coreOnMcpReference());
    }

    /**
     * Valide le retour d'une extension, qui peut ne pas respecter son type
     * annoncé malgré le contrat PHP.
     *
     * @param array<array-key, mixed> $sections
     */
    private function collect(string $ownerId, array $sections): void
    {
        foreach ($sections as $key => $section) {
            if (!is_string($key) || preg_match('/\A[a-z][a-z0-9_-]{0,' . (self::MAX_KEY_LENGTH - 1) . '}\z/', $key) !== 1) {
                throw new \LogicException('Clé de documentation MCP invalide pour ' . $ownerId . '.');
            }

            if (!is_array($section) || !is_string($section['title'] ?? null)
                || !is_string($section['markdown'] ?? null)) {
                throw new \LogicException('Section de documentation MCP invalide pour ' . $ownerId . ' : ' . $key . '.');
            }

            $title = trim($section['title']);
            $markdown = $section['markdown'];

            if ($title === '' || strlen($title) > self::MAX_TITLE_BYTES) {
                throw new \LogicException('Titre de documentation MCP invalide pour ' . $ownerId . ' : ' . $key . '.');
            }

            if (trim($markdown) === '') {
                throw new \LogicException('Documentation MCP vide pour ' . $ownerId . ' : ' . $key . '.');
            }

            if (strlen($markdown) > self::MAX_SECTION_BYTES) {
                throw new \LogicException('Section de documentation MCP trop longue pour ' . $ownerId . ' : ' . $key . '.');
            }

            if (isset($this->sections[$ownerId][$key])) {
                throw new \LogicException('Section de documentation MCP déjà enregistrée : ' . $ownerId . '/' . $key . '.');
            }

            $extensionBytes = 0;
            foreach ($this->sections[$ownerId] ?? [] as $existing) {
                $extensionBytes += strlen($existing['markdown']);
            }
            if ($extensionBytes + strlen($markdown) > self::MAX_EXTENSION_BYTES) {
                throw new \LogicException('Documentation MCP trop longue pour l’extension ' . $ownerId . '.');
            }

            $totalBytes = 0;
            foreach ($this->sections as $ownerSections) {
                foreach ($ownerSections as $existing) {
                    $totalBytes += strlen($existing['markdown']);
                }
            }
            if ($totalBytes + strlen($markdown) > self::MAX_TOTAL_BYTES) {
                throw new \LogicException('Documentation MCP totale trop longue.');
            }

            $this->sections[$ownerId][$key] = [
                'title' => $title,
                'markdown' => $markdown,
            ];
        }
    }

    /** @return array<string, array<string, array{title: string, markdown: string}>> */
    public function all(): array
    {
        return $this->sections;
    }
}
