<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\Automation\CoreAutomationActions;
use YTassy\Tycms\CoreExts\Form\Automation\FormAutomationDefinitions;

/**
 * Vérifie la structure des schémas de retour sans exécuter d'action.
 *
 * Le schéma reste documentaire, mais sa forme et son type général doivent
 * rester valides et correspondre au returnType déclaré. La conformité des
 * sorties réelles est vérifiée séparément par les tests d'intégration.
 */
final class ActionReturnSchemaTest extends TestCase
{
    private const TYPES = [
        'int', 'float', 'string', 'bool', 'null', 'date', 'mixed', 'map', 'list',
    ];

    #[Test]
    public function everyActionHasAValidSchemaMatchingItsReturnType(): void
    {
        $definitions = [
            ...CoreAutomationActions::definitions(),
            ...FormAutomationDefinitions::actions(),
        ];

        self::assertNotEmpty($definitions);

        foreach ($definitions as $definition) {
            self::assertNotNull(
                $definition->returnSchema,
                'Schéma de retour manquant pour ' . $definition->id . '.',
            );
            self::assertSame(
                $definition->returnType,
                $definition->returnSchema['type'] ?? null,
                'Le type général du schéma ne correspond pas au returnType de ' . $definition->id . '.',
            );

            $this->assertSchema($definition->returnSchema, $definition->id);
        }
    }

    #[Test]
    public function exposesTheFieldsOfImportantActions(): void
    {
        $definitions = array_column(
            [...CoreAutomationActions::definitions(), ...FormAutomationDefinitions::actions()],
            null,
            'id',
        );

        $getPage = $definitions['core::getPage']->returnSchema;
        self::assertSame('map', $getPage['type']);
        self::assertSame('string|null', $getPage['fields']['dataJson']['type'] ?? null);

        $listRoles = $definitions['core::listRoles']->returnSchema;
        self::assertSame('list', $listRoles['fields']['roles']['type'] ?? null);
        self::assertArrayHasKey('spaceId', $listRoles['fields']['roles']['items']['fields'] ?? []);

        $readRange = $definitions['google_sheets::readRange']->returnSchema;
        self::assertSame('list', $readRange['type']);
        self::assertSame('list', $readRange['items']['type'] ?? null);

        $getAnswers = $definitions['form::getAnswers']->returnSchema;
        self::assertSame('mixed', $getAnswers['values']['type'] ?? null);
    }

    /**
     * @param array<string, mixed> $schema
     */
    private function assertSchema(array $schema, string $path): void
    {
        self::assertArrayHasKey('type', $schema, $path);
        self::assertIsString($schema['type'], $path);

        $types = explode('|', $schema['type']);
        self::assertNotSame([], $types, $path);

        foreach ($types as $type) {
            self::assertContains($type, self::TYPES, $path . ' : type inconnu « ' . $type . ' »');
        }

        $hasMap = in_array('map', $types, true);
        $hasList = in_array('list', $types, true);

        $allowed = ['type'];
        if ($hasMap) {
            $allowed[] = 'fields';
            $allowed[] = 'values';
        }
        if ($hasList) {
            $allowed[] = 'items';
        }

        foreach (array_keys($schema) as $key) {
            self::assertContains($key, $allowed, $path . ' : clé de schéma inconnue « ' . $key . ' »');
        }

        if ($hasList) {
            self::assertArrayHasKey('items', $schema, $path . ' : une liste doit décrire ses éléments');
        }

        if (array_key_exists('fields', $schema)) {
            self::assertIsArray($schema['fields'], $path . '.fields');
            self::assertNotSame([], $schema['fields'], $path . '.fields');

            foreach ($schema['fields'] as $name => $field) {
                self::assertIsString($name, $path . '.fields');
                self::assertIsArray($field, $path . '.' . $name);
                $this->assertSchema($field, $path . '.' . $name);
            }
        }

        if (array_key_exists('values', $schema)) {
            self::assertIsArray($schema['values'], $path . '.values');
            $this->assertSchema($schema['values'], $path . '.*');
        }

        if (array_key_exists('items', $schema)) {
            self::assertIsArray($schema['items'], $path . '.items');
            $this->assertSchema($schema['items'], $path . '[]');
        }
    }
}
