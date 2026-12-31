<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageEditContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderContext;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\PageRenderMode;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageComponentRegistry;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageScenarioHtmlHelper;
use YTassy\Tycms\CoreExts\Core\Models\Page;
use YTassy\Tycms\CoreExts\Core\PageComponents\AutomationHtml;
use YTassy\Tycms\CoreExts\Core\PageComponents\Support\ScenarioOptions;
use YTassy\Tycms\Lib\Forms\Form;
use YTassy\Tycms\Lib\Forms\FormOptionContext;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;
use YTassy\Tycms\Tests\Support\PageFixtures;

final class PageAutomationHtmlTest extends FrameworkTestCase
{
    #[Test]
    public function componentDeclaresItsScenarioProperty(): void
    {
        self::assertSame('core.automation-html', AutomationHtml::getId());
        self::assertSame(['scenario_key' => ''], AutomationHtml::getDefaultData());
        self::assertSame(
            ['type' => 'object', 'properties' => ['scenario_key' => ['type' => 'string']], 'additionalProperties' => false],
            AutomationHtml::getPropsSchema(),
        );
    }

    #[Test]
    public function editorFormIsAvailableWithoutTheAutomationExtension(): void
    {
        $registry = PageFixtures::application()->getOrAddSharedExtensionsClass(PageComponentRegistry::class);
        $editor = $registry->prepareEditor(7);

        self::assertTrue(property_exists($editor['forms'], 'core.automation-html'));
    }

    #[Test]
    public function formSubmissionKeepsAnExistingScenarioWithoutTheList(): void
    {
        $app = $this->createApplication();
        $context = new PageEditContext(2);
        $context->add('plg_core', ['plg_core_page_scenarios' => []]);

        $form = (new AutomationHtml($app))->getGeneralForm($context);
        self::assertNotNull($form);

        $result = $form->validateSubmittedValues(
            (object) ['scenario_key' => 'mon_scenario'],
            ['spaceId' => 2, 'pageContext' => $context->toArray()],
        );

        self::assertTrue($result->isValid());
        self::assertSame('mon_scenario', $result->value->scenario_key);
    }

    #[Test]
    public function canvasShowsAPlaceholderWithoutRunningTheScenario(): void
    {
        $component = new AutomationHtml(PageFixtures::application());

        $empty = $component->render(
            (object) ['id' => 'c1', 'props' => (object) ['scenario_key' => '']],
            $this->context(PageRenderMode::CANVAS),
        );
        self::assertStringContainsString('Aucun scénario sélectionné', $empty);

        $configured = $component->render(
            (object) ['id' => 'c1', 'props' => (object) ['scenario_key' => 'mon_scenario']],
            $this->context(PageRenderMode::CANVAS),
        );
        self::assertStringContainsString('visible dans l’aperçu', $configured);
    }

    #[Test]
    public function publicRenderWithoutScenarioProducesNothing(): void
    {
        $component = new AutomationHtml(PageFixtures::application());

        self::assertSame('', $component->render(
            (object) ['id' => 'c1', 'props' => (object) ['scenario_key' => '']],
            $this->context(PageRenderMode::PUBLIC),
        ));
    }

    #[Test]
    public function scenarioOptionsKeepTheCurrentValueWhenItIsNotListed(): void
    {
        $options = (new ScenarioOptions())->resolve(new FormOptionContext(
            new Form($this->createApplication()),
            [],
            ['scenario_key' => 'mon_scenario'],
            ['pageContext' => ['plg_core_page_scenarios' => [
                ['value' => 'autre', 'label' => 'Autre scénario'],
            ]]],
        ));

        self::assertSame(
            [
                ['value' => '', 'label' => 'Choisir un scénario publié'],
                ['value' => 'autre', 'label' => 'Autre scénario'],
                ['value' => 'mon_scenario', 'label' => 'Scénario actuel (mon_scenario)'],
            ],
            $options,
        );
    }

    #[Test]
    public function successfulOutputIsSanitized(): void
    {
        $helper = new PageScenarioHtmlHelper($this->createApplication());

        $html = $helper->htmlFromResult([
            'status' => 'success',
            'output' => '<p>Bonjour</p><script>alert(1)</script>'
                . '<a href="https://example.test" onclick="vol">lien</a>',
        ]);

        self::assertSame(
            '<p>Bonjour</p><a href="https://example.test" rel="noopener noreferrer">lien</a>',
            $html,
        );
    }

    #[Test]
    public function unsafeEmbedsAndHttpLinksAreRemoved(): void
    {
        $helper = new PageScenarioHtmlHelper($this->createApplication());

        $html = $helper->htmlFromResult([
            'status' => 'success',
            'output' => '<iframe src="https://example.test/widget"></iframe>'
                . '<a href="http://example.test">lien</a>',
        ]);

        self::assertStringNotContainsString('<iframe', $html);
        self::assertStringNotContainsString('href="http', $html);
    }

    #[Test]
    public function failedOrNonTextualResultsProduceNothing(): void
    {
        $helper = new PageScenarioHtmlHelper($this->createApplication());

        self::assertSame('', $helper->htmlFromResult(['status' => 'failed', 'output' => '<p>X</p>']));
        self::assertSame('', $helper->htmlFromResult(['status' => 'success', 'output' => ['html' => '<p>X</p>']]));
        self::assertSame('', $helper->htmlFromResult(['status' => 'success', 'output' => '   ']));
    }

    private function context(PageRenderMode $mode): PageRenderContext
    {
        $page = new Page($this->createApplication());
        $page->id = 12;
        $page->space_id = 2;

        return new PageRenderContext(
            (int) $page->id,
            (int) $page->space_id,
            'fr',
            $mode,
            static fn (array $items): string => '',
            static fn (object $props): bool => true,
            static fn (object $props): string => '',
            static fn (mixed $value): string => (string) $value,
        );
    }
}
