<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\DataViz;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\DataViz\Query\SqlAccessToken;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class SqlAccessTokenTest extends FrameworkTestCase
{
    #[Test]
    public function aConfiguredTokenOnlyAcceptsItsExactValue(): void
    {
        $app = $this->createApplication();
        $app->getConf()->dataviz_sql_token = 'jeton-de-test-long-et-unique';

        $token = new SqlAccessToken($app);

        self::assertTrue($token->isConfigured());
        self::assertTrue($token->isValid('jeton-de-test-long-et-unique'));
        self::assertFalse($token->isValid('mauvais-jeton'));
        self::assertFalse($token->isValid(null));
        self::assertFalse($token->isValid(''));
    }

    #[Test]
    public function anEmptyConfigurationDisablesTheFeature(): void
    {
        $app = $this->createApplication();
        $app->getConf()->dataviz_sql_token = '   ';

        $token = new SqlAccessToken($app);

        self::assertFalse($token->isConfigured());
        self::assertFalse($token->isValid(''));
    }
}
