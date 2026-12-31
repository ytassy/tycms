<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\Breadcrumb;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\BreadcrumbItem;
use YTassy\Tycms\CoreExts\MainTemplate\Template;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class MainTemplateBreadcrumbTest extends FrameworkTestCase
{
    public function testTemplateEscapesLabelsAndMarksTheLastItemAsCurrent(): void
    {
        $template = new Template($this->createApplication());
        $breadcrumb = new Breadcrumb([
            new BreadcrumbItem('Accueil', '/'),
            new BreadcrumbItem('Cours <x>', '/fr/lms/course/1/cours'),
            new BreadcrumbItem('Leçon & <', '/fr/lms/lesson/2/lecon'),
        ]);

        $html = $template->renderBreadcrumb($breadcrumb);

        self::assertStringContainsString('class="main-template-breadcrumb"', $html);
        self::assertStringContainsString('aria-label="Fil d’Ariane"', $html);
        self::assertStringContainsString('<a href="/">Accueil</a>', $html);
        self::assertStringContainsString('Cours &lt;x&gt;', $html);
        self::assertStringContainsString('aria-current="page"', $html);
        self::assertStringContainsString('Leçon &amp; &lt;', $html);

        // Le dernier élément est courant même s'il possède une URL : il ne
        // doit pas produire un lien vers lui-même.
        self::assertStringNotContainsString('href="/fr/lms/lesson/2/lecon"', $html);
    }

    public function testEmptyOrMissingBreadcrumbProducesNothing(): void
    {
        $template = new Template($this->createApplication());

        self::assertSame('', $template->renderBreadcrumb(null));
        self::assertSame('', $template->renderBreadcrumb(new Breadcrumb([])));
    }
}
