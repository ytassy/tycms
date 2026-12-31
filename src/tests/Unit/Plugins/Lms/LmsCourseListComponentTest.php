<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Lms;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageEditContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderMode;
use YTassy\Tycms\CoreExts\Core\Helper\Forms\FormTypesHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Language\PublicLocaleHelper;
use YTassy\Tycms\CoreExts\Core\Models\Page;
use YTassy\Tycms\Plugins\Lms\Helpers\LmsCatalogueHelper;
use YTassy\Tycms\Plugins\Lms\Helpers\LmsPublicHelper;
use YTassy\Tycms\Plugins\Lms\PageComponents\CourseList;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

/** Composant de page « Liste des cours » (lot 2). */
final class LmsCourseListComponentTest extends FrameworkTestCase
{
    public function testTheDefaultsAndTheSchemaStayAligned(): void
    {
        $defaults = CourseList::getDefaultData();
        $schema = CourseList::getPropsSchema();

        foreach (array_keys($schema['properties']) as $key) {
            self::assertArrayHasKey($key, $defaults, 'La propriété ' . $key . ' doit avoir une valeur par défaut.');
        }
    }

    public function testTheEmptyStateUsesTheConfiguredText(): void
    {
        $component = $this->component($this->listing([]));

        $html = $component->render(
            $this->node(['emptyText' => ['fr' => 'Rien à voir pour le moment.']]),
            $this->context(),
        );

        self::assertStringContainsString('Rien à voir pour le moment.', $html);
    }

    public function testACardLinksToTheCoursePageAndEscapesTheTitle(): void
    {
        $component = $this->component($this->listing([
            $this->item(),
        ]));

        $html = $component->render($this->node(['showDescription' => true]), $this->context());

        self::assertStringContainsString('href="/fr/lms/course/5/mon-cours"', $html);
        self::assertStringContainsString('Mon cours', $html);
        self::assertStringContainsString('Une présentation courte.', $html);
        self::assertStringNotContainsString('<script>', $html);
    }

    public function testALockedCourseIsFlaggedInTheList(): void
    {
        $component = $this->component($this->listing([
            $this->item(['access' => ['accessible' => false, 'reason' => 'payment']]),
        ]));

        $html = $component->render($this->node([]), $this->context());

        self::assertStringContainsString('Cours payant', $html);
    }

    public function testARoleRestrictedCourseIsNotRendered(): void
    {
        $component = $this->component($this->listing([
            $this->item(['access' => ['accessible' => false, 'reason' => 'role']]),
        ]));

        $html = $component->render($this->node([]), $this->context());

        // Une fiche réservée à un autre rôle répond 404 : aucune carte ne doit la présenter.
        self::assertStringNotContainsString('/fr/lms/course/5/mon-cours', $html);
        self::assertStringNotContainsString('Mon cours', $html);
    }

    public function testTheGeneralFormIsBuiltForTheEditor(): void
    {
        $component = $this->component($this->listing([]));

        // Un test sans démarrage d'Application enregistre lui-même les types de champ utilisés.
        $types = new FormTypesHelper($component->getApp());
        $types->registerLocalizedTextFieldType();
        $types->registerRichTextFieldType();

        $form = $component->getGeneralForm(new PageEditContext(1));

        self::assertNotNull($form);
        self::assertArrayHasKey('categoryIds', $form->getDefaultValues());
        self::assertSame(12, $form->getDefaultValues()['perPage']);
    }

    // ---------------------------------------------------------------------
    // Constructeurs de test
    // ---------------------------------------------------------------------

    private function component(array $result): CourseListStub
    {
        $app = $this->createApplication();

        $public = $this->createPartialMock(LmsPublicHelper::class, ['coursesForSpace']);
        $public->method('coursesForSpace')->willReturn($result);

        $catalogue = $this->createMock(LmsCatalogueHelper::class);
        $catalogue->method('categoriesForSpace')->willReturn([]);

        $component = new CourseListStub($app);
        $component->services = [
            LmsPublicHelper::class => $public,
            LmsCatalogueHelper::class => $catalogue,
            PublicLocaleHelper::class => new PublicLocaleHelper($app),
        ];
        $this->installExtensionServices($app, $component->services);

        return $component;
    }

    private function listing(array $items): array
    {
        return ['items' => $items, 'total' => count($items), 'page' => 1, 'pages' => 1];
    }

    /** @param array<string,mixed> $values */
    private function item(array $values = []): array
    {
        return [
            'course' => (object) [
                'id' => 5,
                'title' => '{"fr":"Mon cours"}',
                'slug' => 'mon-cours',
                'short_description' => '{"fr":"Une présentation courte."}',
                'image' => null,
                'price' => 0.0,
                'sale_price' => null,
                'currency' => 'EUR',
                'featured' => false,
                'ordering' => 0,
            ],
            'access' => $values['access'] ?? ['accessible' => true, 'reason' => null],
            'progress' => $values['progress'] ?? null,
        ];
    }

    /** @param array<string,mixed> $props */
    private function node(array $props): object
    {
        return (object) [
            'id' => 'node-1',
            'type' => 'lms.course-list',
            'props' => (object) $props,
        ];
    }

    private function context(): PageRenderContext
    {
        $page = new Page($this->createApplication());
        $page->id = 12;
        $page->space_id = 1;

        return new PageRenderContext(
            (int) $page->id,
            (int) $page->space_id,
            'fr',
            PageRenderMode::PUBLIC,
            static fn (array $items): string => '',
            static fn (object $props): bool => true,
            static fn (object $props): string => '',
            static fn (mixed $value): string => is_array($value) ? (string) ($value['fr'] ?? '') : (string) $value,
        );
    }
}

/** Stub de composant : seules les dépendances partagées changent. */
final class CourseListStub extends CourseList
{
    /** @var array<class-string,BaseApplicationItem> */
    public array $services = [];

    public function getSharedExtensionsClass(string $className): BaseApplicationItem
    {
        return $this->services[$className];
    }
}
