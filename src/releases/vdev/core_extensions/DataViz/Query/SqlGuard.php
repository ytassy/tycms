<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Query;

use InvalidArgumentException;

/**
 * Garde-fou des requêtes SQL libres.
 *
 * Il ne remplace pas les privilèges de la base : il refuse tôt les formes
 * manifestement dangereuses, puis le moteur exécute la requête dans une
 * transaction en lecture seule. Les mots-clés sont cherchés hors chaînes,
 * identifiants entre backticks et commentaires.
 */
final class SqlGuard
{
    private const MAX_LENGTH = 20000;

    /**
     * Mots-clés refusés, en majuscules.
     *
     * La liste vise les écritures, les fichiers, les verrous, les procédures et
     * les fonctions capables de bloquer la connexion. Une requête de lecture
     * ordinaire n’en a pas besoin.
     */
    private const FORBIDDEN_KEYWORDS = [
        'INSERT', 'UPDATE', 'DELETE', 'REPLACE', 'MERGE',
        'DROP', 'ALTER', 'CREATE', 'TRUNCATE', 'RENAME',
        'GRANT', 'REVOKE', 'CALL', 'EXECUTE', 'PREPARE', 'DEALLOCATE',
        'HANDLER', 'LOAD', 'LOAD_FILE', 'OUTFILE', 'DUMPFILE', 'INTO',
        'SLEEP', 'BENCHMARK', 'GET_LOCK', 'RELEASE_LOCK', 'MASTER_POS_WAIT',
        'LOCK', 'UNLOCK', 'SET', 'USE', 'PROCEDURE', 'ANALYSE', 'ANALYZE',
        'KILL', 'SHUTDOWN', 'RESET', 'PURGE', 'FLUSH', 'OPTIMIZE', 'REPAIR',
        'CHECK', 'CHECKSUM',
    ];

    /** Retourne le SQL nettoyé, ou lève une exception si la forme est refusée. */
    public static function assertReadOnly(string $sql): string
    {
        $sql = trim($sql);

        if ($sql === '') {
            throw new InvalidArgumentException('La requête SQL est vide.');
        }

        if (strlen($sql) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('La requête SQL est trop longue.');
        }

        $tokens = self::tokenize($sql);

        if ($tokens === []) {
            throw new InvalidArgumentException('La requête SQL ne contient aucune instruction.');
        }

        // Une seule instruction : le point-virgule n’est toléré qu’en dernier.
        $lastIndex = count($tokens) - 1;
        foreach ($tokens as $index => $token) {
            if ($token['type'] === 'semicolon' && $index !== $lastIndex) {
                throw new InvalidArgumentException('Une seule instruction SQL est autorisée.');
            }
        }

        $keywords = [];
        foreach ($tokens as $token) {
            if ($token['type'] === 'word') {
                $keywords[] = $token['value'];
            }
        }

        $first = $keywords[0] ?? null;
        if (!in_array($first, ['SELECT', 'WITH'], true)) {
            throw new InvalidArgumentException('La requête doit commencer par SELECT ou WITH.');
        }

        if ($first === 'WITH' && !in_array('SELECT', $keywords, true)) {
            throw new InvalidArgumentException('Une requête WITH doit contenir un SELECT.');
        }

        foreach ($keywords as $keyword) {
            if (in_array($keyword, self::FORBIDDEN_KEYWORDS, true)) {
                throw new InvalidArgumentException('Mot-clé SQL interdit : ' . $keyword . '.');
            }
        }

        // Le point-virgule final est retiré pour l’exécution ; les éventuels
        // points-virgules intérieurs ont déjà été refusés.
        $sql = rtrim($sql);
        if (str_ends_with($sql, ';')) {
            $sql = rtrim(substr($sql, 0, -1));
        }

        return $sql;
    }

    /**
     * Découpe grossièrement la requête en mots et ponctuations utiles.
     *
     * @return list<array{type: string, value: string}>
     */
    private static function tokenize(string $sql): array
    {
        $tokens = [];
        $length = strlen($sql);
        $index = 0;

        while ($index < $length) {
            $char = $sql[$index];

            // Espaces et retours à la ligne.
            if (ctype_space($char)) {
                $index++;
                continue;
            }

            // Commentaire de ligne : « # » toujours, « -- » seulement s’il est
            // suivi d’un espace, comme le serveur. Sinon, « -- » reste un
            // opérateur et ne doit pas masquer une seconde instruction.
            $isDashComment = $char === '-' && ($sql[$index + 1] ?? '') === '-'
                && (($sql[$index + 2] ?? '') === '' || ctype_space($sql[$index + 2]));

            if ($char === '#' || $isDashComment) {
                while ($index < $length && $sql[$index] !== "\n") {
                    $index++;
                }
                continue;
            }

            // Commentaire de bloc. Les commentaires exécutables MySQL et
            // MariaDB (`/*! ... */`, `/*M! ... */`) peuvent contenir une
            // instruction : ils sont refusés au lieu d’être ignorés.
            if ($char === '/' && ($sql[$index + 1] ?? '') === '*') {
                $marker = $sql[$index + 2] ?? '';
                $mariaMarker = ($marker === 'M' || $marker === 'm') && ($sql[$index + 3] ?? '') === '!';

                if ($marker === '!' || $mariaMarker) {
                    throw new InvalidArgumentException('Les commentaires SQL exécutables sont interdits.');
                }

                $end = strpos($sql, '*/', $index + 2);
                if ($end === false) {
                    throw new InvalidArgumentException('Commentaire SQL non terminé.');
                }
                $index = $end + 2;
                continue;
            }

            // Chaîne ou identifiant entre backticks : le contenu est ignoré.
            if ($char === "'" || $char === '"' || $char === '`') {
                $index = self::skipQuoted($sql, $index, $char);
                continue;
            }

            // Mot : mot-clé, fonction ou identifiant nu.
            if (preg_match('/\G[A-Za-z_][A-Za-z0-9_$]*/', $sql, $match, 0, $index) === 1) {
                $tokens[] = ['type' => 'word', 'value' => strtoupper($match[0])];
                $index += strlen($match[0]);
                continue;
            }

            if ($char === ';') {
                $tokens[] = ['type' => 'semicolon', 'value' => ';'];
                $index++;
                continue;
            }

            // Les autres ponctuations ne portent pas de décision.
            $tokens[] = ['type' => 'punct', 'value' => $char];
            $index++;
        }

        return $tokens;
    }

    /** Avance après une chaîne ou un identifiant entre backticks. */
    private static function skipQuoted(string $sql, int $index, string $quote): int
    {
        $length = strlen($sql);
        $index++;

        while ($index < $length) {
            $char = $sql[$index];

            // Les échappements par backslash ne s’appliquent pas aux backticks.
            if ($char === '\\' && $quote !== '`') {
                $index += 2;
                continue;
            }

            if ($char === $quote) {
                // Un guillemet doublé reste dans la chaîne.
                if (($sql[$index + 1] ?? '') === $quote) {
                    $index += 2;
                    continue;
                }

                return $index + 1;
            }

            $index++;
        }

        throw new InvalidArgumentException('Chaîne SQL non terminée.');
    }
}
