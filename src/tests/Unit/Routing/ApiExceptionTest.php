<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Routing;

use ReflectionProperty;
use RuntimeException;
use YTassy\Tycms\Application;
use YTassy\Tycms\ApplicationRouteRunner;
use YTassy\Tycms\DB\Database;
use YTassy\Tycms\Request\Request;
use YTassy\Tycms\Request\RequestMethod;
use YTassy\Tycms\Response\ApiResponse;
use YTassy\Tycms\Routing\Controller\BaseController;
use YTassy\Tycms\Routing\Route;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class ApiExceptionTest extends FrameworkTestCase
{
    public function testApiInternalErrorReturnsGenericJson500(): void
    {
        $app = $this->createApplication();
        (new ReflectionProperty(Application::class, 'request'))->setValue($app, new Request(RequestMethod::POST, '/api/broken'));
        $database = $this->createMock(Database::class);
        $database->method('execute')->willReturn(1);
        (new ReflectionProperty(Application::class, 'database'))->setValue($app, $database);
        $controller = new class($app) extends BaseController {
            public function action(): ApiResponse { throw new RuntimeException('détail interne'); }
        };
        $route = new Route('Test', $controller, 'action', true, [], [], [], false, false, false, false, []);

        $response = (new ApplicationRouteRunner($app))->run($route);

        self::assertInstanceOf(ApiResponse::class, $response);
        self::assertSame(500, $response->code);
        $body = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($body['error']);
        self::assertTrue($body['is_message']);
        self::assertSame('Une erreur interne est survenue. Consultez les journaux.', $body['message']);
        self::assertStringNotContainsString('détail interne', $response->body);
    }
}
