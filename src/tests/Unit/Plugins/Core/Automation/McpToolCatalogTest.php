<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Core\Automation;

use PHPUnit\Framework\Attributes\Test;
use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationActionDefinition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1\AutomationActionRegistry;
use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationParameterDefinition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApiAdapter\V1\AutomationTriggerRegistry;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\IAutomationProvider;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationTriggers;
use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationLanguageActions;
use YTassy\Tycms\CoreExts\Automation\Language\Action\IAutomationLanguageProvider;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\BaseAutomationAction;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\IAutomationAction;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\ActionContext;
use YTassy\Tycms\CoreExts\Automation\Language\Registry\FunctionEffect;
use YTassy\Tycms\CoreExts\Automation\Language\Limits;
use YTassy\Tycms\CoreExts\Automation\Mcp\McpLanguageGuide;
use YTassy\Tycms\CoreExts\Automation\Mcp\McpReferenceMarkdown;
use YTassy\Tycms\CoreExts\Automation\Mcp\McpToolCatalog;
use YTassy\Tycms\Tests\Support\FrameworkTestCase;

final class McpToolCatalogTest extends FrameworkTestCase
{
    #[Test]
    public function hidesExternalActionsFromTheMcpCatalogue(): void
    {
        $app = $this->createApplication();
        $registry = new AutomationActionRegistry($app);
        $registry->registerProvider('plg_test', new McpCatalogProvider([
            new AutomationActionDefinition(
                'test::read',
                'Lire',
                McpCatalogAction::class,
                effect: FunctionEffect::READ,
                parameters: [new AutomationParameterDefinition('id', 'int')],
                returnSchema: [
                    'type' => 'map',
                    'fields' => ['id' => ['type' => 'int']],
                ],
            ),
            new AutomationActionDefinition(
                'test::mail',
                'Mail',
                McpCatalogAction::class,
                effect: FunctionEffect::EXTERNAL,
            ),
        ]));

        $catalog = new McpToolCatalog($registry);
        $actions = $catalog->actions();

        // L'action externe n'est jamais proposée au client MCP.
        self::assertSame(['test::read'], array_column($actions, 'id'));
        self::assertArrayHasKey('description', $actions[0]);
        self::assertArrayNotHasKey('parameters', $actions[0]);
        self::assertArrayNotHasKey('returnSchema', $actions[0]);
        self::assertArrayNotHasKey('allowed', $actions[0]);

        $details = $catalog->actionDetails(['test::read', 'test::mail', 'test::missing']);

        self::assertSame(['test::read'], array_column($details['actions'], 'id'));
        self::assertSame('id', $details['actions'][0]['parameters'][0]['name']);
        self::assertSame('int', $details['actions'][0]['returnSchema']['fields']['id']['type'] ?? null);
        self::assertSame(['test::mail', 'test::missing'], $details['missing']);
    }

    #[Test]
    public function emptyRegistryProducesAnEmptyCatalogue(): void
    {
        $catalog = new McpToolCatalog(null);

        self::assertSame([], $catalog->actions());
        self::assertSame(
            ['actions' => [], 'missing' => ['test::missing']],
            $catalog->actionDetails(['test::missing']),
        );
    }

    #[Test]
    public function contextAndReferenceDescribeTheLanguage(): void
    {
        $catalog = new McpToolCatalog(null);

        $context = $catalog->context();
        self::assertSame('function main()', $context['entryPoint']);
        self::assertNotSame([], $context['variables']);
        // La syntaxe d'appel est rappelée dans le contexte, pas seulement dans
        // la référence : un agent qui ne lit qu'un document ne doit pas se
        // tromper sur les arguments nommés.
        self::assertStringContainsString('positionnels', $context['callStyle']);

        $reference = $catalog->reference();
        self::assertNotSame([], $reference['functions']);
        self::assertArrayNotHasKey('actions', $reference);
    }

    /**
     * Le document servi par le MCP est la seule documentation de l'agent : il
     * doit rester autosuffisant (architecture, vocabulaire, syntaxe) et à jour.
     */
    #[Test]
    public function referenceIsSelfSufficientForAnAgentWithoutOtherDocs(): void
    {
        $reference = (new McpToolCatalog(null))->reference();

        // Architecture et vocabulaire expliqués, pas seulement supposés.
        self::assertArrayHasKey('architecture', $reference);
        self::assertNotSame([], $reference['architecture']['overview']);
        self::assertNotSame([], $reference['architecture']['howToProceed']);

        // Syntaxe réelle : entrée, appels positionnels, exemples exécutables.
        $syntax = $reference['syntax'];
        self::assertStringContainsString('main()', $syntax['entryPoint']);
        self::assertStringContainsString('POSITIONNELS', $syntax['callStyle']);
        self::assertNotSame([], $syntax['examples']);

        // La ponctuation est une règle, pas seulement montrée par les exemples :
        // le « ; » final est la cause d'erreur la plus fréquente d'un agent.
        self::assertStringContainsString('point-virgule', $syntax['semicolons']);
        self::assertStringContainsString('OBLIGATOIRE', $syntax['semicolons']);
        self::assertStringContainsString('accolade fermante', $syntax['semicolons']);

        foreach ($syntax['examples'] as $example) {
            self::assertStringContainsString('function main()', $example['code']);
        }

        // Le rendu Markdown reste généré depuis le même contrat.
        $markdown = McpLanguageGuide::markdown();
        self::assertStringContainsString('## Le vocabulaire du serveur', $markdown);
        self::assertStringContainsString('## Syntaxe du langage', $markdown);
    }

    /**
     * Chaque action porte un exemple d'appel utilisable : c'est lui qui évite
     * à l'agent d'essayer des arités au hasard.
     */
    #[Test]
    public function everyActionExposesAPositionalCallExample(): void
    {
        $app = $this->createApplication();
        $registry = new AutomationActionRegistry($app);
        $registry->registerProvider('plg_test', new McpCatalogProvider([
            new AutomationActionDefinition(
                'test::call',
                'Appel',
                McpCatalogAction::class,
                effect: FunctionEffect::READ,
                parameters: [
                    new AutomationParameterDefinition('userId', 'int', true),
                    new AutomationParameterDefinition('label', 'string', false, 'defaut'),
                    new AutomationParameterDefinition('flag', 'bool', false, true),
                ],
            ),
        ]));

        $details = (new McpToolCatalog($registry))->actionDetails(['test::call']);

        // Les arguments suivent l'ordre des paramètres, sans clé nommée, et les
        // valeurs par défaut apparaissent aux positions correspondantes.
        self::assertSame(
            'test::call(0 /* userId */, "defaut", true);',
            $details['actions'][0]['call'] ?? null,
        );
    }

    /**
     * Le catalogue signale les actions exécutables par le compte courant sans
     * remplacer le contrôle du dispatcher.
     */
    #[Test]
    public function announcesPermissionsForTheCurrentAccount(): void
    {
        $app = $this->createApplication();
        $registry = new AutomationActionRegistry($app);
        $registry->registerProvider('plg_test', new McpCatalogProvider([
            new AutomationActionDefinition(
                'test::restricted',
                'Restreinte',
                McpCatalogAction::class,
                effect: FunctionEffect::READ,
                requiredPermissions: ['plg_core__USERS_READ', 'plg_core__USERS_CRUD'],
            ),
        ]));

        $partial = (new McpToolCatalog(
            $registry,
            static fn (string $permission): bool => $permission === 'plg_core__USERS_READ',
        ))->actions()[0];

        self::assertFalse($partial['allowed']);
        self::assertSame(['plg_core__USERS_CRUD'], $partial['missingPermissions']);

        $complete = (new McpToolCatalog($registry, static fn (string $permission): bool => true))->actions()[0];

        self::assertTrue($complete['allowed']);
        self::assertSame([], $complete['missingPermissions']);
    }

    #[Test]
    public function instructionsIntroduceTheLanguageAndTheCatalogue(): void
    {
        $instructions = McpLanguageGuide::instructions();

        self::assertStringContainsString('main()', $instructions);
        self::assertStringContainsString('documentation', $instructions);
        self::assertStringContainsString('allowed', $instructions);
        self::assertStringContainsString('tycms.get_actions', $instructions);
        self::assertStringContainsString('effet externe', $instructions);
        self::assertStringContainsString('La sortie de main() est limitée', $instructions);
    }

    #[Test]
    public function referenceMarkdownPointsToTheActionTools(): void
    {
        $markdown = McpReferenceMarkdown::render([
            'functions' => [],
        ]);

        self::assertStringContainsString('tycms.list_actions', $markdown);
        self::assertStringContainsString('tycms.get_actions', $markdown);
    }

    #[Test]
    public function contextAndReferenceExposeTheEffectiveMcpLimits(): void
    {
        $limits = new Limits(maxSourceBytes: 131_072, maxRunSeconds: 30.0, maxOutputBytes: 4_194_304);
        $catalog = new McpToolCatalog(null, null, $limits);

        $context = $catalog->context();
        self::assertSame(131_072, $context['sourceBytesLimit']);
        self::assertSame(131_072, $context['limits']['sourceBytes']);
        self::assertSame(30.0, $context['limits']['runSeconds']);
        self::assertSame(4_194_304, $context['limits']['outputBytes']);

        $budgets = $catalog->reference()['architecture']['budgets'];
        self::assertSame('128 Kio', $budgets['source']);
        self::assertSame('30 s', $budgets['exercice']);
        self::assertSame('4 Mio', $budgets['output']);
    }

    #[Test]
    public function referenceCanBeLimitedToASection(): void
    {
        $catalog = new McpToolCatalog(null);
        $section = $catalog->reference('context');

        self::assertSame(['context'], array_keys($section));
        self::assertArrayNotHasKey('actions', $section);
    }

    #[Test]
    public function extensionDocumentationIsExposedOnlyByTheReference(): void
    {
        $documentation = [
            'plg_test' => [
                'guide' => [
                    'title' => 'Guide test',
                    'markdown' => "## Règle\n\nTexte de l’extension.",
                ],
            ],
        ];
        $catalog = new McpToolCatalog(null, null, null, $documentation);

        self::assertSame($documentation, $catalog->reference()['extensions']);
        self::assertSame(['extensions' => $documentation], $catalog->reference('extensions'));
        self::assertArrayNotHasKey('extensions', $catalog->reference('context'));

        $markdown = McpReferenceMarkdown::render($catalog->reference());
        self::assertStringContainsString('## Documentation des extensions', $markdown);
        self::assertStringContainsString('plg_test', $markdown);
        self::assertStringContainsString('Guide test', $markdown);
        self::assertStringContainsString('## Règle', $markdown);
        self::assertStringContainsString('Texte de l’extension.', $markdown);
        self::assertStringNotContainsString('Texte de l’extension.', McpLanguageGuide::instructions());
    }
}

final class McpCatalogProvider implements IAutomationProvider, IAutomationLanguageProvider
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

final class McpCatalogAction extends BaseAutomationAction implements IAutomationAction
{
    public function execute(ActionContext $context, array $params): mixed
    {
        return null;
    }
}
