<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Automation\Language\Registry\FunctionEffect;
use YTassy\Tycms\CoreExts\Automation\Mcp\McpActionReturnSchemas;
use YTassy\Tycms\CoreExts\Core\Automation\CoreAutomationActions;
use YTassy\Tycms\CoreExts\Form\Automation\FormAutomationDefinitions;

final class McpActionReturnSchemasTest extends TestCase
{
    #[Test]
    public function coversEveryActionExposedByTheMcpServer(): void
    {
        $definitions = [
            ...CoreAutomationActions::definitions(),
            ...FormAutomationDefinitions::actions(),
        ];

        foreach ($definitions as $definition) {
            if ($definition->effect === FunctionEffect::EXTERNAL) {
                continue;
            }

            self::assertNotNull(
                McpActionReturnSchemas::for($definition->id),
                'Schéma de retour manquant pour ' . $definition->id . '.',
            );
        }
    }

    #[Test]
    public function exposesTypedFieldsForStructuredActions(): void
    {
        $schema = McpActionReturnSchemas::for('core::listRoles');

        self::assertIsArray($schema);
        self::assertSame('object', $schema['type']);
        self::assertSame('array', $schema['properties']['roles']['type']);
        self::assertSame('integer', $schema['properties']['count']['type']);

        $page = McpActionReturnSchemas::for('core::getPage');
        self::assertIsArray($page);
        self::assertSame(['string', 'null'], $page['properties']['dataJson']['type']);
    }

    #[Test]
    public function returnsNullForAnUnknownAction(): void
    {
        self::assertNull(McpActionReturnSchemas::for('unknown::action'));
    }
}
