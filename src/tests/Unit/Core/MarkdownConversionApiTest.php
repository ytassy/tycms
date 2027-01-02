<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Core;

use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\Controllers\Admin\AdminMarkdownController;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class MarkdownConversionApiTest extends FrameworkTestCase
{
    #[Test]
    public function itConvertsMarkdownForAnAuthenticatedUser(): void
    {
        $app = $this->applicationForUser();
        $controller = new AdminMarkdownController($app);

        $response = $controller->convert((object) [
            'direction' => 'markdown_to_html',
            'content' => '# Titre',
        ]);

        $payload = json_decode((string) $response->body, true);
        self::assertIsArray($payload);
        self::assertStringContainsString('<h1>Titre</h1>', $payload['content']);
    }

    #[Test]
    public function itRejectsUnknownDirections(): void
    {
        $app = $this->applicationForUser();
        $controller = new AdminMarkdownController($app);

        $this->expectException(\Throwable::class);
        $controller->convert((object) [
            'direction' => 'inconnue',
            'content' => 'Texte',
        ]);
    }

    private function applicationForUser(): Application
    {
        $app = $this->createApplication();
        $session = $this->createMock(Session::class);
        $session->method('getUserId')->willReturn(5);
        (new ReflectionProperty(Application::class, 'session'))->setValue($app, $session);

        return $app;
    }
}
