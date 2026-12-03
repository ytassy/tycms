<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Form;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Form\Conditions\FormRuleActionExecutor;

/**
 * Cas partagés avec le moteur Vue : visibilité effective et valeurs contrôlées.
 */
final class FormConditionFixturesTest extends TestCase
{
    #[Test]
    public function theSharedFixturesMatchThePhpExecutor(): void
    {
        $path = APP_ROOT . '/ria/tests/fixtures/formConditions.json';
        self::assertFileExists($path);

        $fixtures = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($fixtures['cases'] ?? null);

        foreach ($fixtures['cases'] as $case) {
            $result = (new FormRuleActionExecutor())->execute($case['content'], $case['answers']);

            $visibility = $result->visibility;
            $expectedVisibility = $case['expected']['visibility'];
            ksort($visibility);
            ksort($expectedVisibility);
            self::assertSame($expectedVisibility, $visibility, $case['name']);

            $controlled = $result->controlledValues;
            $expectedControlled = $case['expected']['controlled'];
            ksort($controlled);
            ksort($expectedControlled);
            self::assertSame($expectedControlled, $controlled, $case['name']);
        }
    }
}
