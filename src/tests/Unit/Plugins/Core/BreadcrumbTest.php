<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\Breadcrumb;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\BreadcrumbItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\ContentTemplate;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\VueMode;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class BreadcrumbTest extends FrameworkTestCase
{
    public function testItemRejectsEmptyLabel(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new BreadcrumbItem('   ', '/');
    }

    public function testItemRejectsExternalOrUnsafeUrl(): void
    {
        foreach (['https://example.test', '//example.test', '/ok\\bad', "/ok\nbad", ''] as $url) {
            try {
                new BreadcrumbItem('Libellé', $url);
                self::fail('URL acceptée : ' . $url);
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testBreadcrumbRejectsMoreThanTenItems(): void
    {
        $items = array_map(static fn (int $index): BreadcrumbItem => new BreadcrumbItem('Niveau ' . $index), range(1, 11));

        $this->expectException(\InvalidArgumentException::class);

        new Breadcrumb($items);
    }

    public function testContentTemplateKeepsLegacyConstructorAndCarriesMetadata(): void
    {
        $legacy = new ContentTemplate('<p>contenu</p>');
        self::assertSame('<p>contenu</p>', $legacy->getHtml(false));
        self::assertFalse($legacy->container);
        self::assertNull($legacy->title);
        self::assertNull($legacy->breadcrumb);

        $breadcrumb = new Breadcrumb([new BreadcrumbItem('Accueil', '/')]);
        $template = new ContentTemplate(
            '<p>contenu</p>',
            true,
            true,
            VueMode::FULL_BODY,
            'Titre de page',
            $breadcrumb,
        );

        self::assertTrue($template->container);
        self::assertTrue($template->containerFluid);
        self::assertSame('Titre de page', $template->title);
        self::assertSame($breadcrumb, $template->breadcrumb);
        self::assertStringContainsString('<div class="container-fluid">', $template->getHtml());
    }
}
