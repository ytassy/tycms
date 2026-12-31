<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Automation\Migration\Mig_1_0_3;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class AutomationLanguageMigrationTest extends FrameworkTestCase
{
    #[Test]
    public function existingScenariosArePlacedInV2WhenTheColumnIsCreated(): void
    {
        $statements = $this->migrationStatements(languageVersionColumnExists: false, expectedExecutions: 2);

        self::assertStringContainsString('DEFAULT 2', $statements[0]);
        self::assertStringContainsString('SET `language_version` = 2', $statements[1]);
        self::assertStringContainsString('WHERE `language_version` < 2', $statements[1]);
    }

    #[Test]
    public function existingV1RowsAreMovedToV2EvenIfTheColumnAlreadyExists(): void
    {
        $statements = $this->migrationStatements(languageVersionColumnExists: true, expectedExecutions: 1);

        self::assertStringContainsString('SET `language_version` = 2', $statements[0]);
    }

    /**
     * @return list<string>
     */
    private function migrationStatements(bool $languageVersionColumnExists, int $expectedExecutions): array
    {
        $app = $this->createApplication();
        $db = $this->createMock(Database::class);
        $db->method('selectOneOrNull')->willReturnCallback(
            static function (string $query, ?array $values = null) use ($languageVersionColumnExists): ?object {
                if (!$languageVersionColumnExists) {
                    return null;
                }

                if (($values[0] ?? null) === 'language_version') {
                    return (object) ['present' => 1];
                }

                return null;
            },
        );

        $statements = [];
        $db->expects(self::exactly($expectedExecutions))
            ->method('execute')
            ->willReturnCallback(static function (string $query, ?array $values = null) use (&$statements): int {
                $statements[] = $query;

                return 1;
            });

        (new ReflectionProperty(Application::class, 'database'))->setValue($app, $db);
        (new Mig_1_0_3($app))->run();

        return $statements;
    }
}
