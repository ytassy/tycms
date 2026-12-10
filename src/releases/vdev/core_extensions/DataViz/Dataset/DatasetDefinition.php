<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Dataset;

use YTassy\Tycms\CoreExts\DataViz\Query\DatasetSqlTemplate;
use YTassy\Tycms\Exceptions\TechException;

/**
 * Définition d’un dataset fourni par le code d’une extension.
 *
 * Le SQL est du code de confiance : il n’est jamais fourni par le navigateur.
 * En mode `detail` et `spaceScoped`, le moteur enveloppe la requête et impose
 * `space_id`. En mode `aggregate`, la requête doit gérer elle-même son
 * périmètre, car une agrégation ne expose plus forcément la colonne.
 */
final class DatasetDefinition
{
    public const MODE_DETAIL = 'detail';
    public const MODE_AGGREGATE = 'aggregate';

    private const ID_PATTERN = '/\A[a-z][a-z0-9_]{0,63}\z/';
    private const PERMISSION_PATTERN = '/\A(?:plg|mod|tpl)_[a-z][a-z0-9_]*__[A-Z][A-Z0-9_]*\z/';
    private const MAX_SQL_LENGTH = 20000;
    private const MAX_ROWS = 10000;

    /**
     * @param list<DatasetColumn> $columns
     * @param list<DatasetParameter> $parameters
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $description,
        public readonly string $sql,
        public readonly array $columns,
        public readonly array $parameters = [],
        public readonly string $mode = self::MODE_DETAIL,
        public readonly bool $spaceScoped = true,
        public readonly ?string $requiredPermission = null,
        public readonly int $maxRows = 5000,
    ) {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new TechException('Identifiant de dataset invalide : ' . $id);
        }

        if (trim($label) === '') {
            throw new TechException('Le libellé du dataset « ' . $id . ' » est obligatoire.');
        }

        if (trim($sql) === '' || strlen($sql) > self::MAX_SQL_LENGTH) {
            throw new TechException('Le SQL du dataset « ' . $id . ' » est vide ou trop long.');
        }

        if (!in_array($mode, [self::MODE_DETAIL, self::MODE_AGGREGATE], true)) {
            throw new TechException('Mode de dataset inconnu : ' . $mode);
        }

        if ($spaceScoped && $mode !== self::MODE_DETAIL) {
            throw new TechException(
                'Un dataset agrégé ne peut pas être enveloppé par le filtre Space : '
                . 'déclarer spaceScoped à false et filtrer dans le SQL.',
            );
        }

        if ($maxRows < 1 || $maxRows > self::MAX_ROWS) {
            throw new TechException('Limite de lignes invalide pour le dataset « ' . $id . ' ».');
        }

        if ($requiredPermission !== null && preg_match(self::PERMISSION_PATTERN, $requiredPermission) !== 1) {
            throw new TechException('Permission de dataset invalide : ' . $requiredPermission);
        }

        if ($columns === []) {
            throw new TechException('Le dataset « ' . $id . ' » doit déclarer au moins une colonne.');
        }

        $names = [];
        foreach ($columns as $column) {
            if (!$column instanceof DatasetColumn) {
                throw new TechException('Colonne de dataset invalide pour « ' . $id . ' ».');
            }

            if (isset($names[$column->name])) {
                throw new TechException('Colonne de dataset en double : ' . $column->name);
            }

            $names[$column->name] = true;
        }

        if ($spaceScoped && !isset($names['space_id'])) {
            throw new TechException(
                'Un dataset filtré par Space doit exposer la colonne space_id : ' . $id,
            );
        }

        $parameterNames = [];
        foreach ($parameters as $parameter) {
            if (!$parameter instanceof DatasetParameter) {
                throw new TechException('Paramètre de dataset invalide pour « ' . $id . ' ».');
            }

            if (isset($parameterNames[$parameter->name])) {
                throw new TechException('Paramètre de dataset en double : ' . $parameter->name);
            }

            $parameterNames[$parameter->name] = true;
        }

        // Les placeholders et les blocs optionnels sont contrôlés dès le
        // chargement : une faute de nom ne doit pas attendre le premier chart.
        try {
            DatasetSqlTemplate::validate($sql, $parameters);
        } catch (\InvalidArgumentException $exception) {
            throw new TechException(
                'Modèle SQL invalide pour le dataset « ' . $id . ' » : ' . $exception->getMessage(),
                0,
                $exception,
            );
        }
    }
}
