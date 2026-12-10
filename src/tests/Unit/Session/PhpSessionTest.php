<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Session;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Session\PhpSession;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class PhpSessionTest extends FrameworkTestCase
{
    #[Group('SEC-013')]
    #[RunInSeparateProcess]
    public function testResumingABlockedAccountClearsItsPhpSession(): void
    {
        $path = sys_get_temp_dir() . '/tycms-unit-session-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($path, 0700));

        try {
            $app = $this->createApplication();
            $app->getConf()->session_php_start_options = [
                'save_path' => $path,
                'use_cookies' => false,
                'cache_limiter' => '',
            ];
            $db = $this->createMock(Database::class);
            $db->expects(self::exactly(2))->method('selectOneOrNull')
                ->with(self::stringContains('blocked = 0'), [42])
                ->willReturn((object) ['id' => 42], null);
            new ReflectionProperty(Application::class, 'database')->setValue($app, $db);
            $session = new PhpSession($app);
            $session->initialize();
            $session->setUser(42);
            $oldToken = $session->getCsrfToken();
            $oldId = session_id();
            session_write_close();

            $session->initialize();
            self::assertSame(42, $session->getUserId());
            self::assertTrue($session->verifyCsrfToken($oldToken));
            session_write_close();

            $session->initialize();
            self::assertNull($session->getUserId());
            self::assertFalse($session->verifyCsrfToken($oldToken));
            self::assertNotSame($oldId, session_id());
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            foreach (glob($path . '/sess_*') ?: [] as $sessionFile) {
                unlink($sessionFile);
            }
            rmdir($path);
        }
    }
}
