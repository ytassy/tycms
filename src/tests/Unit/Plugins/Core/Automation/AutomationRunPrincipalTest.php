<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Automation\Runtime\AutomationRunExecutor;
use YTassy\Tycms\CoreExts\Automation\Runtime\AutomationTransientRunner;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

#[Group('SEC-013')]
final class AutomationRunPrincipalTest extends FrameworkTestCase
{
    #[DataProvider('entryPoints')]
    public function testAnUnavailableAuthorIsRefusedBeforeStartingTheScenario(string $entry): void
    {
        $scenario = (object) [
            'id' => 1,
            'space_id' => 7,
            'status' => 'active',
            'principal_mode' => 'author',
            'execution_user_id' => 42,
        ];
        $db = $this->createMock(Database::class);
        $db->expects(self::never())->method('execute');
        $db->method('selectOneOrNull')->willReturnCallback(static function (string $sql, array $params) use ($scenario): ?object {
            if (str_contains($sql, 'FROM automation_scenarios')) {
                return $scenario;
            }

            if (str_contains($sql, 'FROM automation_versions')) {
                return (object) ['id' => 2];
            }

            if (str_contains($sql, 'FROM automation_triggers')) {
                return (object) ['trigger_id' => 'test.prepare', 'enabled' => 1];
            }

            self::assertStringContainsString('blocked = 0', $sql);
            self::assertSame([42], $params);

            return null;
        });
        $app = $this->createApplication();
        new ReflectionProperty(Application::class, 'database')->setValue($app, $db);
        $executor = new AutomationRunExecutor($app);
        $result = match ($entry) {
            'published manual' => $executor->runManual(1, [], 99),
            'synchronous' => $executor->runNow(1, [], 99, 'test.sync'),
            'event' => $executor->runFromEvent(1, (object) ['principal_type' => 'user', 'principal_id' => 99]),
            'transient' => (new AutomationTransientRunner($app))->execute(7, 'test.prepare', 'test', []),
        };

        if ($entry === 'event') {
            self::assertFalse($result);
            return;
        }

        self::assertIsArray($result);
        self::assertSame('failed', $result['status']);
        self::assertNull($result['output']);
    }

    public static function entryPoints(): iterable
    {
        yield 'manual published' => ['published manual'];
        yield 'synchronous trigger' => ['synchronous'];
        yield 'event' => ['event'];
        yield 'transient preparation' => ['transient'];
    }
}
