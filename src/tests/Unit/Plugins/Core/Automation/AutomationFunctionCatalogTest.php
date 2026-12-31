<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationActionDefinition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1\AutomationActionRegistry;
use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationParameterDefinition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationTriggerDefinition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1\AutomationTriggerRegistry;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\BaseAutomationAction;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\IAutomationAction;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\IAutomationProvider;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationTriggers;
use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationLanguageActions;
use YTassy\Tycms\CoreExts\Automation\Language\Action\IAutomationLanguageProvider;
use YTassy\Tycms\CoreExts\Automation\Language\Registry\BuiltinFunctionCatalog;
use YTassy\Tycms\CoreExts\Automation\Language\Registry\FunctionEffect;
use YTassy\Tycms\CoreExts\Automation\Runtime\AutomationFunctionCatalog;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class AutomationFunctionCatalogTest extends FrameworkTestCase
{
    #[Test]
    public function mergesBuiltinsAndActionDefinitions(): void
    {
        $app = $this->createApplication();
        $registry = new AutomationActionRegistry($app);
        $registry->registerProvider('plg_test', new CatalogTestProvider([
            new AutomationActionDefinition(
                'test::action',
                'Test',
                CatalogTestAction::class,
                parameters: [
                    new AutomationParameterDefinition('required', 'string', true),
                    new AutomationParameterDefinition('optional', 'string', false),
                ],
            ),
        ]));

        $catalog = new AutomationFunctionCatalog(BuiltinFunctionCatalog::create(), $registry);

        self::assertNotNull($catalog->find('str::length'));
        $action = $catalog->find('test::action');
        self::assertNotNull($action);
        self::assertSame(1, $action->minArity);
        self::assertSame(2, $action->maxArity);
        self::assertNull($catalog->find('test::missing'));
    }

    #[Test]
    public function theRegistryWinsOverFallbackSignatures(): void
    {
        $app = $this->createApplication();
        $registry = new AutomationActionRegistry($app);
        $registry->registerProvider('plg_test', new CatalogTestProvider([
            // La signature de secours de `core::listUsers` annonçait trois
            // paramètres ; le registre en déclare quatre. Le registre doit
            // primer, sinon un paramètre ajouté devient inappelable.
            new AutomationActionDefinition(
                'core::listUsers',
                'Lister',
                CatalogTestAction::class,
                effect: FunctionEffect::READ,
                parameters: [
                    new AutomationParameterDefinition('page', 'int', false),
                    new AutomationParameterDefinition('perPage', 'int', false),
                    new AutomationParameterDefinition('search', 'string', false),
                    new AutomationParameterDefinition('type', 'string', false),
                ],
            ),
        ]));

        $catalog = new AutomationFunctionCatalog(BuiltinFunctionCatalog::create(), $registry);
        $signature = $catalog->find('core::listUsers');

        self::assertNotNull($signature);
        self::assertSame(0, $signature->minArity);
        self::assertSame(4, $signature->maxArity);
        self::assertTrue($signature->accepts(4));
    }

    #[Test]
    public function excludedEffectsBecomeUnknownFunctions(): void
    {
        $app = $this->createApplication();
        $registry = new AutomationActionRegistry($app);
        $registry->registerProvider('plg_test', new CatalogTestProvider([
            new AutomationActionDefinition(
                'test::read',
                'Read',
                CatalogTestAction::class,
                effect: FunctionEffect::READ,
            ),
            new AutomationActionDefinition(
                'test::mail',
                'Mail',
                CatalogTestAction::class,
                effect: FunctionEffect::EXTERNAL,
            ),
        ]));

        $catalog = new AutomationFunctionCatalog(
            BuiltinFunctionCatalog::create(),
            $registry,
            [FunctionEffect::EXTERNAL],
        );

        // L'action en lecture reste disponible, l'action à effet externe
        // devient inconnue à la compilation.
        self::assertNotNull($catalog->find('test::read'));
        self::assertNull($catalog->find('test::mail'));
    }
}

final class CatalogTestProvider implements IAutomationProvider, IAutomationLanguageProvider
{
    /** @param list<AutomationActionDefinition> $actions */
    public function __construct(private readonly array $actions)
    {
    }

    public function coreOnRegisterLanguageActions(int $languageVersion, AutomationLanguageActions $actions): void
    {
        foreach ($this->actions as $action) {
            $actions->register($action);
        }
    }

    public function coreOnRegisterAutomationTriggers(AutomationTriggers $triggers): void
    {
    }
}

final class CatalogTestAction extends BaseAutomationAction implements IAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        return null;
    }
}
