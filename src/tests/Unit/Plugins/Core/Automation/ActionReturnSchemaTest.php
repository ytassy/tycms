<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Core\Automation\CoreAutomationActions;
use YTassy\Tycms\CoreExts\Form\Automation\FormAutomationDefinitions;
use YTassy\Tycms\Tests\Support\Automation\ReturnSchemaValidator;

/**
 * Vérifie la structure des schémas de retour sans exécuter d'action.
 *
 * Le schéma reste documentaire, mais sa forme et son type général doivent
 * rester valides et correspondre au returnType déclaré. La conformité des
 * sorties réelles est vérifiée séparément par les tests d'intégration.
 */
final class ActionReturnSchemaTest extends TestCase
{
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

            try {
                ReturnSchemaValidator::assertValidSchema($definition->returnSchema, $definition->id);
            } catch (\InvalidArgumentException $exception) {
                self::fail($exception->getMessage());
            }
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

        $readVersion = $definitions['core::readPageVersion']->returnSchema;
        self::assertSame('string|null', $readVersion['fields']['rawHtml']['type'] ?? null);
        self::assertSame('string|null', $readVersion['fields']['rawScss']['type'] ?? null);
        self::assertSame('map|null', $readVersion['fields']['data']['type'] ?? null);
    }

}
