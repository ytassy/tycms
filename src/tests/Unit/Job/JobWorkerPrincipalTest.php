<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Job;

use PHPUnit\Framework\Attributes\Group;
use ReflectionMethod;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\JobQueue\JobPrincipalException;
use YTassy\Tycms\CoreExts\Core\JobQueue\JobWorker;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class JobWorkerPrincipalTest extends FrameworkTestCase
{
    #[Group('SEC-013')]
    public function testCachedApplicationCannotRunAnotherJobAfterTheAccountIsBlocked(): void
    {
        $app = $this->createApplication();
        $db = $this->createMock(Database::class);
        $db->expects(self::exactly(2))->method('selectOneOrNull')
            ->with(self::stringContains('blocked = 0'), [42])
            ->willReturn((object) ['id' => 42], null);
        new ReflectionProperty(Application::class, 'database')->setValue($app, $db);

        $worker = new JobWorker($app);
        $cachedApp = $this->createApplication();
        new ReflectionProperty(JobWorker::class, 'applications')->setValue($worker, ['user:42:7' => $cachedApp]);
        $executionApplication = new ReflectionMethod(JobWorker::class, 'executionApplication');
        $job = (object) ['principal' => 'user', 'exec_user_id' => 42, 'space_id' => 7];

        self::assertSame($cachedApp, $executionApplication->invoke($worker, $job));

        $this->expectException(JobPrincipalException::class);
        $executionApplication->invoke($worker, $job);
    }

    #[Group('SEC-013')]
    public function testAJobWithoutAnAccountRetainsItsExecutionContext(): void
    {
        $worker = new JobWorker($this->createApplication());
        $cachedApp = $this->createApplication();
        new ReflectionProperty(JobWorker::class, 'applications')->setValue($worker, ['none::7' => $cachedApp]);
        $executionApplication = new ReflectionMethod(JobWorker::class, 'executionApplication');
        $job = (object) ['principal' => 'none', 'exec_user_id' => null, 'space_id' => 7];

        self::assertSame($cachedApp, $executionApplication->invoke($worker, $job));
    }
}
