<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Runtime;

use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationPrincipalMode;
use YTassy\Tycms\CoreExts\Automation\Language\Limits;
use YTassy\Tycms\CoreExts\Automation\Language\Registry\FunctionEffect;
use YTassy\Tycms\CoreExts\Automation\Language\LanguageRegistry;
use YTassy\Tycms\CoreExts\Automation\Language\LanguageVersion;
use YTassy\Tycms\CoreExts\Automation\Plugin;
use YTassy\Tycms\CoreExts\Automation\Runtime\Action\DryRunActionDispatcher;
use YTassy\Tycms\CoreExts\Automation\Runtime\Action\RegistryActionDispatcher;
use YTassy\Tycms\CoreExts\Automation\Runtime\Builtin\BuiltinFunctionRegistry;
use YTassy\Tycms\CoreExts\Automation\Traits\TraitAutomationHelpers;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;

/**
 * Exécution d'un scénario de préparation, sans run ni outbox.
 *
 * Le scénario est publié et associé au déclencheur demandé. Les effets
 * d'écriture et les appels externes sont exclus dès la compilation et le
 * répartiteur de simulation les refuse une seconde fois. Aucun run, step,
 * événement ou notification n'est créé.
 */
final class AutomationTransientRunner extends BaseHelper
{
    use TraitAutomationHelpers;

    /**
     * @param array<mixed> $input
     * @return array<string, mixed>
     */
    public function execute(int $spaceId, string $triggerId, string $scenarioKey, array $input): array
    {
        $scenario = $this->automationRepository->findScenarioByKey($spaceId, $scenarioKey);

        if ($scenario === null || (string) $scenario->status !== 'active') {
            return self::failure('Scénario transitoire introuvable ou inactif.');
        }

        $trigger = $this->automationRepository->findTrigger((int) $scenario->id);

        if ($trigger === null
            || (string) $trigger->trigger_id !== $triggerId
            || (int) $trigger->enabled !== 1) {
            return self::failure('Ce scénario n’est pas associé au déclencheur demandé.');
        }

        if ((string) $scenario->principal_mode !== AutomationPrincipalMode::AUTHOR) {
            return self::failure('Un scénario transitoire doit utiliser le mode Auteur.');
        }

        $authorId = (int) ($scenario->execution_user_id ?? 0);

        $version = $this->automationRepository->findPublishedVersion((int) $scenario->id);

        if ($version === null) {
            return self::failure('Aucune version publiée pour ce scénario.');
        }

        // Le scénario doit s'exécuter avec la session de son auteur, jamais
        // avec celle du visiteur qui affiche le formulaire.
        $executionApp = $this->automationRunExecutor->createAuthorApplication($authorId, $spaceId);

        if ($executionApp === null) {
            return self::failure('Le scénario transitoire n’a pas d’auteur disponible.');
        }

        $plugin = $executionApp->getExtensions()['plg_automation'] ?? null;

        if (!$plugin instanceof Plugin) {
            return self::failure('Le moteur Automation est indisponible.');
        }

        $languageVersion = isset($version->language_version)
            ? (int) $version->language_version
            : LanguageVersion::CURRENT;
        $actions = $plugin->getActionRegistry($languageVersion);

        if ($actions === null || $plugin->getTriggerRegistry()?->find($triggerId) === null) {
            return self::failure('Le déclencheur transitoire est indisponible.');
        }

        $languageRegistry = new LanguageRegistry();
        $limits = self::limits();
        $catalog = new AutomationFunctionCatalog(
            $languageRegistry->builtins($languageVersion),
            $actions,
            [FunctionEffect::WRITE, FunctionEffect::EXTERNAL],
        );
        $compiled = $languageRegistry
            ->compiler($languageVersion, $catalog, $limits)
            ->compile((string) $version->source);

        if (!$compiled->isSuccessful() || $compiled->program === null) {
            return [
                ...self::failure('La source du scénario transitoire contient des erreurs.'),
                'diagnostics' => $this->presentDiagnostics($compiled->diagnostics),
            ];
        }

        $principal = $this->automationRunExecutor->principalFor($authorId);
        $space = $this->automationRunExecutor->spaceFor($spaceId);
        $dispatcher = new DryRunActionDispatcher(
            new RegistryActionDispatcher($executionApp, $actions),
            $actions,
        );
        $context = ExecutionContext::create(
            $input,
            $principal,
            $space,
            [
                'id' => 0,
                'scenarioId' => (int) $scenario->id,
                'versionId' => (int) $version->id,
                'trigger' => $triggerId,
            ],
            $dispatcher,
        );
        $result = (new Interpreter($catalog, new BuiltinFunctionRegistry(), $limits))
            ->execute($compiled->program, $context);

        return [
            'status' => $result->status->value,
            'output' => $result->output,
            'message' => $result->message,
            'diagnostics' => $this->presentDiagnostics($result->diagnostics),
            'steps' => $result->steps,
            'action_calls' => $result->actionCalls,
            'duration_ms' => (int) round($result->durationSeconds * 1000),
        ];
    }

    /** @return array<string, mixed> */
    private static function failure(string $message): array
    {
        return [
            'status' => 'failed',
            'output' => null,
            'message' => $message,
            'diagnostics' => [],
            'steps' => 0,
            'action_calls' => 0,
            'duration_ms' => 0,
        ];
    }

    private static function limits(): Limits
    {
        return new Limits(
            maxSourceBytes: 32768,
            maxTokens: 10000,
            maxAstDepth: 48,
            maxBlockDepth: 24,
            maxFunctions: 32,
            maxParameters: 12,
            maxSteps: 2000,
            maxLoopIterations: 1000,
            maxLoopIterationsPerLoop: 100,
            maxCallDepth: 16,
            maxActionCalls: 20,
            maxRunSeconds: 3.0,
            maxStringBytes: 131072,
            maxArrayItems: 500,
            maxJournalEntries: 100,
        );
    }

    /**
     * @param list<\YTassy\Tycms\CoreExts\Automation\Language\Diagnostic> $diagnostics
     * @return list<array<string, mixed>>
     */
    private function presentDiagnostics(array $diagnostics): array
    {
        return array_map(
            static fn ($diagnostic): array => [
                'code' => $diagnostic->code,
                'message' => $diagnostic->message,
                'severity' => $diagnostic->severity->value,
                'line' => $diagnostic->span->start->line,
                'column' => $diagnostic->span->start->column,
            ],
            $diagnostics,
        );
    }
}
