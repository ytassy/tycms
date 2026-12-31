<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Query;

use Throwable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;

/**
 * Exécution d’une requête de dataset en lecture seule.
 *
 * Trois protections se cumulent : le garde-fou SQL, une transaction MariaDB
 * `READ ONLY` et une limite de lignes. Le délai maximal est appliqué au mieux :
 * un moteur qui ne connaît pas `max_statement_time` ne doit pas empêcher la
 * lecture.
 */
final class ReadOnlyQueryRunner extends BaseHelper
{
    /** Plafond absolu, même si un dataset demande davantage. */
    public const HARD_ROW_LIMIT = 5000;

    private const TIMEOUT_SECONDS = 10;

    /**
     * @return array{rows: list<array<string, mixed>>, truncated: bool}
     */
    public function run(string $sql, int $limit): array
    {
        $sql = SqlGuard::assertReadOnly($sql);
        $limit = max(1, min($limit, self::HARD_ROW_LIMIT));

        // Lire une ligne de plus permet de signaler une troncature sans
        // compter le résultat complet.
        $wrapped = 'SELECT * FROM (' . $sql . ') AS dataviz_result LIMIT ' . ($limit + 1);

        $rows = $this->readOnly(fn (): array => $this->db->select($wrapped));
        $truncated = count($rows) > $limit;

        return [
            'rows' => array_map(
                static fn (object $row): array => get_object_vars($row),
                array_slice($rows, 0, $limit),
            ),
            'truncated' => $truncated,
        ];
    }

    /**
     * Décrit les colonnes sans lire les lignes.
     *
     * @return list<array{name: string, type: string}>
     */
    public function describe(string $sql): array
    {
        $sql = SqlGuard::assertReadOnly($sql);
        $wrapped = 'SELECT * FROM (' . $sql . ') AS dataviz_result LIMIT 0';

        return $this->readOnly(fn (): array => $this->db->describe($wrapped));
    }

    /**
     * Exécute un rappel dans une transaction en lecture seule.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function readOnly(callable $callback): mixed
    {
        // Limite de durée MariaDB. L’échec de ce réglage est ignoré : le LIMIT
        // et la transaction restent les protections principales.
        $timeoutSet = false;
        try {
            $this->db->execute('SET SESSION max_statement_time = ' . self::TIMEOUT_SECONDS);
            $timeoutSet = true;
        } catch (Throwable) {
            // Moteur sans max_statement_time.
        }

        $this->db->execute('START TRANSACTION READ ONLY');
        $result = null;
        $error = null;

        try {
            $result = $callback();
        } catch (Throwable $exception) {
            $error = $exception;
        } finally {
            try {
                $this->db->execute('ROLLBACK');
            } catch (Throwable $rollbackError) {
                $this->logError(
                    'La clôture de la transaction de lecture Dataviz a échoué.',
                    ['reason' => $rollbackError::class],
                    'DATAVIZ_ROLLBACK_FAILED',
                    'dataviz',
                );
            }

            if ($timeoutSet) {
                try {
                    $this->db->execute('SET SESSION max_statement_time = 0');
                } catch (Throwable) {
                    // Le délai reste borné à la connexion courante.
                }
            }
        }

        if ($error !== null) {
            throw $error;
        }

        return $result;
    }
}
