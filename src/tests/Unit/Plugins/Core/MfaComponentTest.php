<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\Application;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderMode;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageComponentRegistry;
use YTassy\Tycms\CoreExts\Core\PageComponents\Mfa;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\Session\Session;
use YTassy\Tycms\Tests\Support\PageFixtures;

final class MfaComponentTest extends TestCase
{
    #[Test]
    public function anonymousPublicRenderingContainsNoAccountData(): void
    {
        $session = $this->createStub(Session::class);
        $session->method('getUserId')->willReturn(null);
        $app = $this->createMock(Application::class);
        $app->method('getSession')->willReturn($session);
        $app->expects(self::never())->method('getDatabase');

        $component = new Mfa($app);
        $node = (object) ['props' => (object) Mfa::getDefaultData()];
        $context = PageFixtures::renderContext();

        self::assertStringContainsString('Connectez-vous', $component->render($node, $context));
        $props = (array) $component->getPublicProps($node, $context);
        self::assertSame(['settings', 'authenticated'], array_keys($props));
        self::assertFalse($props['authenticated']);
    }

    #[Test]
    public function editorRegistersTheComponentAndRejectsUnknownOptions(): void
    {
        $registry = PageFixtures::application()->getOrAddSharedExtensionsClass(PageComponentRegistry::class);
        $entry = array_values(array_filter(
            $registry->catalogue(),
            static fn (array $item): bool => $item['id'] === 'core.mfa',
        ))[0];
        self::assertSame('core/mfa', $entry['formVue']);
        self::assertSame('core/mfa', $entry['publicVueId']);

        $document = PageFixtures::decode('{"items":[{"type":"row","columns":[{"items":[{"type":"core.mfa","props":{"readonly":true,"show_sms":false,"unknown":true}}]}]}]}');
        $this->expectException(ExceptionResponse::class);
        $registry->normalizeDocument($document, 7);
    }

    #[Test]
    public function previewShowsTheSectionsWithoutAnySecret(): void
    {
        $component = new Mfa(PageFixtures::application());
        $public = PageFixtures::renderContext();
        $context = new PageRenderContext($public->pageId, $public->spaceId, 'fr', PageRenderMode::CANVAS,
            static fn (array $items): string => '', static fn (object $props): bool => true,
            static fn (object $props): string => '', static fn (mixed $value): string => (string) $value);

        $html = $component->render((object) ['props' => (object) Mfa::getDefaultData()], $context);
        self::assertStringContainsString('Application d’authentification', $html);
        self::assertStringContainsString('8 codes de secours', $html);
        self::assertStringNotContainsString('otpauth', $html);
        self::assertStringNotContainsString('secret', $html);
    }
}
