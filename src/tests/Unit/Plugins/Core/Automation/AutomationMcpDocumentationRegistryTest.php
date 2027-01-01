<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\IAutomationMcpDocumentationProvider;
use YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1\AutomationMcpDocumentationRegistry;

final class AutomationMcpDocumentationRegistryTest extends TestCase
{
    #[Test]
    public function collectsSectionsByExtension(): void
    {
        $registry = new AutomationMcpDocumentationRegistry();
        $registry->registerProvider('plg_lms', new McpDocumentationFixture([
            'cours' => ['title' => 'Cours', 'markdown' => '## Cours'],
        ]));
        $registry->registerProvider('plg_form', new McpDocumentationFixture([
            'formulaires' => ['title' => 'Formulaires', 'markdown' => '## Formulaires'],
        ]));

        self::assertSame([
            'plg_lms' => [
                'cours' => ['title' => 'Cours', 'markdown' => '## Cours'],
            ],
            'plg_form' => [
                'formulaires' => ['title' => 'Formulaires', 'markdown' => '## Formulaires'],
            ],
        ], $registry->all());
    }

    #[Test]
    public function rejectsInvalidSectionKeys(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Clé de documentation MCP invalide');

        (new AutomationMcpDocumentationRegistry())->registerProvider('plg_test', new McpDocumentationFixture([
            'Clé invalide' => ['title' => 'Titre', 'markdown' => 'Contenu'],
        ]));
    }

    #[Test]
    public function rejectsDuplicateSectionsFromTheSameExtension(): void
    {
        $registry = new AutomationMcpDocumentationRegistry();
        $provider = new McpDocumentationFixture([
            'guide' => ['title' => 'Guide', 'markdown' => 'Contenu'],
        ]);

        $registry->registerProvider('plg_test', $provider);
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('déjà enregistrée');
        $registry->registerProvider('plg_test', $provider);
    }

    #[Test]
    public function rejectsOversizedSections(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('trop longue');

        (new AutomationMcpDocumentationRegistry())->registerProvider('plg_test', new McpDocumentationFixture([
            'guide' => ['title' => 'Guide', 'markdown' => str_repeat('a', 16_385)],
        ]));
    }
}

final class McpDocumentationFixture implements IAutomationMcpDocumentationProvider
{
    /** @param array<string, array{title: string, markdown: string}> $sections */
    public function __construct(private readonly array $sections)
    {
    }

    public function coreOnMcpReference(): array
    {
        return $this->sections;
    }
}
