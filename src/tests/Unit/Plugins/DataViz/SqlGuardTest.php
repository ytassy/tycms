<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\DataViz;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\DataViz\Query\SqlGuard;

final class SqlGuardTest extends TestCase
{
    #[Test]
    public function simpleSelectIsAcceptedAndNormalized(): void
    {
        self::assertSame(
            'SELECT * FROM users',
            SqlGuard::assertReadOnly('  SELECT * FROM users ;  '),
        );
    }

    #[Test]
    public function withSelectIsAccepted(): void
    {
        self::assertSame(
            'WITH t AS (SELECT 1 AS x) SELECT x FROM t',
            SqlGuard::assertReadOnly('WITH t AS (SELECT 1 AS x) SELECT x FROM t'),
        );
    }

    #[Test]
    public function keywordsInStringsCommentsAndBackticksAreIgnored(): void
    {
        $sql = "SELECT 'DROP TABLE users' AS `update`, \"DELETE\" AS b FROM t /* INSERT INTO x */ -- DELETE\n";

        self::assertSame(
            "SELECT 'DROP TABLE users' AS `update`, \"DELETE\" AS b FROM t /* INSERT INTO x */ -- DELETE",
            SqlGuard::assertReadOnly($sql),
        );
    }

    #[Test]
    public function aDoubleDashWithoutSpaceDoesNotHideASecondStatement(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SqlGuard::assertReadOnly('SELECT 1--2; DROP TABLE users');
    }

    #[Test]
    public function emptyQueryIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SqlGuard::assertReadOnly('   ');
    }

    #[Test]
    public function multipleStatementsAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SqlGuard::assertReadOnly('SELECT 1; SELECT 2');
    }

    #[Test]
    public function doubleTrailingSemicolonIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SqlGuard::assertReadOnly('SELECT 1;;');
    }

    #[Test]
    public function writeStatementIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SqlGuard::assertReadOnly('UPDATE users SET admin = 1');
    }

    #[Test]
    public function intoOutfileIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SqlGuard::assertReadOnly("SELECT * FROM users INTO OUTFILE '/tmp/users.txt'");
    }

    #[Test]
    public function loadFileIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SqlGuard::assertReadOnly("SELECT LOAD_FILE('/etc/passwd')");
    }

    #[Test]
    public function sleepAndBenchmarkAreRefused(): void
    {
        foreach (['SELECT SLEEP(10)', 'SELECT BENCHMARK(1000000, MD5(1))'] as $sql) {
            try {
                SqlGuard::assertReadOnly($sql);
                self::fail('Requête acceptée : ' . $sql);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    #[Test]
    public function rowLocksAreRefused(): void
    {
        foreach (['SELECT * FROM users FOR UPDATE', 'SELECT * FROM users LOCK IN SHARE MODE'] as $sql) {
            try {
                SqlGuard::assertReadOnly($sql);
                self::fail('Requête acceptée : ' . $sql);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    #[Test]
    public function procedureAnalyseIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SqlGuard::assertReadOnly('SELECT * FROM users PROCEDURE ANALYSE()');
    }

    #[Test]
    public function unterminatedStringIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SqlGuard::assertReadOnly("SELECT 'abc");
    }

    #[Test]
    public function unterminatedCommentIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SqlGuard::assertReadOnly('SELECT 1 /* commentaire');
    }

    #[Test]
    public function executableCommentsAreRefused(): void
    {
        foreach ([
            'SELECT 1 /*!50000 UNION SELECT 2 */',
            'SELECT 1 /*M!100100 UNION SELECT 2 */',
        ] as $sql) {
            try {
                SqlGuard::assertReadOnly($sql);
                self::fail('Commentaire exécutable accepté : ' . $sql);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
