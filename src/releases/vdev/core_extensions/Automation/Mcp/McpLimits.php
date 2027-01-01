<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Automation\Mcp;

use YTassy\Tycms\CoreExts\Automation\Language\Limits;

/**
 * Budgets effectifs du serveur MCP, lus dans la configuration du site.
 *
 * Le serveur MCP a son propre profil : ses runs sont courts, authentifiés et
 * limités par jeton. La sortie peut être plus grande que celle d'un scénario
 * pour restituer un document de page, mais elle reste bornée et configurable.
 * Les valeurs hors bornes sont ramenées au maximum ou remplacées par le défaut,
 * comme pour les limites de taille des pages.
 */
final class McpLimits
{
    public const DEFAULT_SOURCE_BYTES = 131_072;
    public const MAX_SOURCE_BYTES = 262_144;
    public const DEFAULT_OUTPUT_BYTES = 4_194_304;
    public const MAX_OUTPUT_BYTES = 8_388_608;
    public const MAX_RUN_SECONDS = 45.0;
    public const MAX_LOOP_ITERATIONS_PER_LOOP = 50_000;
    public const MAX_LOOP_ITERATIONS = 200_000;
    public const MAX_CALL_DEPTH = 64;
    public const MAX_ACTION_CALLS = 1_000;

    public static function fromConfiguration(object $configuration): Limits
    {
        return new Limits(
            maxSourceBytes: self::configuredInt(
                $configuration->mcp_max_source_bytes ?? null,
                self::DEFAULT_SOURCE_BYTES,
                self::MAX_SOURCE_BYTES,
            ),
            maxTokens: 40_000,
            maxAstDepth: 128,
            maxBlockDepth: 64,
            maxFunctions: 128,
            maxParameters: 32,
            maxSteps: 400_000,
            maxLoopIterations: self::configuredInt(
                $configuration->mcp_max_loop_iterations ?? null,
                self::MAX_LOOP_ITERATIONS,
                self::MAX_LOOP_ITERATIONS,
            ),
            maxLoopIterationsPerLoop: self::configuredInt(
                $configuration->mcp_max_loop_iterations_per_loop ?? null,
                self::MAX_LOOP_ITERATIONS_PER_LOOP,
                self::MAX_LOOP_ITERATIONS_PER_LOOP,
            ),
            maxCallDepth: self::configuredInt(
                $configuration->mcp_max_call_depth ?? null,
                self::MAX_CALL_DEPTH,
                self::MAX_CALL_DEPTH,
            ),
            maxActionCalls: self::configuredInt(
                $configuration->mcp_max_action_calls ?? null,
                self::MAX_ACTION_CALLS,
                self::MAX_ACTION_CALLS,
            ),
            maxRunSeconds: self::configuredSeconds(
                $configuration->mcp_max_run_seconds ?? null,
                self::MAX_RUN_SECONDS,
            ),
            maxStringBytes: 8_388_608,
            maxArrayItems: 50_000,
            maxJournalEntries: 5_000,
            maxOutputBytes: self::configuredInt(
                $configuration->mcp_max_output_bytes ?? null,
                self::DEFAULT_OUTPUT_BYTES,
                self::MAX_OUTPUT_BYTES,
            ),
        );
    }

    private static function configuredInt(mixed $value, int $default, int $maximum): int
    {
        return is_int($value) && $value > 0 ? min($value, $maximum) : $default;
    }

    private static function configuredSeconds(mixed $value, float $maximum): float
    {
        if (!is_int($value) && !is_float($value)) {
            return $maximum;
        }

        return $value > 0 ? (float) min($value, $maximum) : $maximum;
    }
}
