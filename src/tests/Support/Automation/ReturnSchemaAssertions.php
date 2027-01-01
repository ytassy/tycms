<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Support\Automation;

use YTassy\Tycms\CoreExts\Core\Automation\CoreAutomationActions;
use YTassy\Tycms\CoreExts\Form\Automation\FormAutomationDefinitions;

/** Assertions de test pour confronter une sortie d'action à son schéma. */
trait ReturnSchemaAssertions
{
    private static function assertActionOutputMatchesSchema(string $actionId, mixed $value): void
    {
        static $definitions = null;

        if ($definitions === null) {
            $definitions = array_column(
                [...CoreAutomationActions::definitions(), ...FormAutomationDefinitions::actions()],
                null,
                'id',
            );
        }

        self::assertArrayHasKey($actionId, $definitions, 'Action inconnue : ' . $actionId);
        $definition = $definitions[$actionId];
        self::assertNotNull($definition->returnSchema, 'Schéma de retour manquant pour ' . $actionId);

        try {
            ReturnSchemaValidator::assertMatches($definition->returnSchema, $value, $actionId);
        } catch (\InvalidArgumentException $exception) {
            self::fail($exception->getMessage());
        }
    }
}
