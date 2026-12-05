<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Query;

use InvalidArgumentException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetColumn;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetDefinition;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetParameter;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetRegistry;
use YTassy\Tycms\CoreExts\DataViz\Dataset\SqlDataset;
use YTassy\Tycms\CoreExts\DataViz\Permissions;
use YTassy\Tycms\CoreExts\DataViz\Plugin;
use YTassy\Tycms\CoreExts\DataViz\Traits\TraitDataVizHelpers;
use YTassy\Tycms\Exceptions\AccessDeniedException;
use YTassy\Tycms\Exceptions\TechException;

/**
 * Catalogue et exécution des datasets.
 *
 * Le catalogue ne montre que les datasets autorisés pour le Space et le
 * compte. Le SQL d’un dataset de code est enveloppé pour imposer `space_id` ;
 * un dataset SQL libre est exécuté tel quel, dans les limites du moteur en
 * lecture seule.
 */
final class DatasetQueryEngine extends BaseHelper
{
    use TraitDataVizHelpers;

    /**
     * Datasets visibles par le compte.
     *
     * @return list<array<string, mixed>>
     */
    public function catalog(int $spaceId, bool $includeSql = false): array
    {
        $this->assertView($spaceId);

        $items = [];

        foreach ($this->registry()->all() as $id => $definition) {
            if (!$this->canReadNative($definition, $spaceId)) {
                continue;
            }

            $items[] = $this->presentNative($id, $definition);
        }

        // Un dataset SQL ne se crée qu’avec la permission dédiée. Sa lecture
        // par un chart reste soumise à VIEW et au Space de la ligne.
        if ($includeSql && $this->canAuthorSql($spaceId)) {
            foreach ($this->datavizSqlDatasetRepository->listForSpace($spaceId) as $dataset) {
                $items[] = $this->presentSql($dataset);
            }
        }

        return $items;
    }

    /**
     * Compile un dataset sans l’exécuter.
     *
     * Le moteur de graphiques s’en sert pour construire une agrégation sur le
     * SQL déjà filtré par le Space et les paramètres du dataset.
     *
     * @param array<string, mixed> $parameters
     * @param bool $authorizedForPage Le composant de page a déjà contrôlé la page et le rôle.
     * @return array{sql: string, mode: string, max_rows: int, columns: list<array{name: string, label: string, type: string}>, parameters: list<array<string, mixed>>, dataset_id: string, label: string, origin: string}
     */
    public function compile(string $datasetId, int $spaceId, array $parameters = [], bool $authorizedForPage = false): array
    {
        if (!$authorizedForPage) {
            $this->assertView($spaceId);
        } elseif ($spaceId <= 0) {
            throw new InvalidArgumentException('Space invalide.');
        }

        $datasetId = trim($datasetId);

        if (preg_match('/\Asql:(\d+)\z/', $datasetId, $matches) === 1) {
            return $this->compileSqlDataset((int) $matches[1], $spaceId, $parameters);
        }

        return $this->compileNativeDataset($datasetId, $spaceId, $parameters);
    }

    /**
     * Exécute un dataset et retourne ses colonnes et ses lignes.
     *
     * @param array<string, mixed> $parameters Valeurs des variables du modèle.
     * @return array{id: string, columns: list<array<string, mixed>>, rows: list<array<string, mixed>>, truncated: bool}
     */
    public function run(string $datasetId, int $spaceId, int $limit = 5000, array $parameters = [], bool $authorizedForPage = false): array
    {
        $compiled = $this->compile($datasetId, $spaceId, $parameters, $authorizedForPage);

        $result = $this->datavizReadOnlyQueryRunner->run(
            $compiled['sql'],
            min($limit, $compiled['max_rows']),
        );

        return [
            'id' => $compiled['dataset_id'],
            'columns' => $compiled['columns'],
            'rows' => $result['rows'],
            'truncated' => $result['truncated'],
        ];
    }

    /** La permission d’écriture SQL est réservée à ROOT pour son attribution. */
    public function canAuthorSql(int $spaceId): bool
    {
        return $this->coreAclHelper->hasGlobalPermission(Permissions::SQL, $spaceId);
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array{sql: string, mode: string, max_rows: int, columns: list<array{name: string, label: string, type: string}>, parameters: list<array<string, mixed>>, dataset_id: string, label: string, origin: string}
     */
    private function compileNativeDataset(string $datasetId, int $spaceId, array $parameters): array
    {
        $definition = $this->registry()->find($datasetId);

        if ($definition === null) {
            throw new InvalidArgumentException('Dataset introuvable.');
        }

        if (!$this->canReadNative($definition, $spaceId)) {
            throw new AccessDeniedException();
        }

        $sql = $this->renderSql($definition->sql, $definition->parameters, $parameters, $spaceId);

        // Le filtre Space est imposé par le moteur pour un dataset de détail.
        // Un dataset agrégé doit filtrer lui-même et déclare spaceScoped false.
        if ($definition->spaceScoped) {
            $sql = 'SELECT * FROM (' . $sql . ') AS dataviz_ds '
                . 'WHERE dataviz_ds.space_id = ' . $this->db->quote($spaceId);
        }

        return [
            'sql' => $sql,
            'mode' => $definition->mode,
            'max_rows' => $definition->maxRows,
            'columns' => array_map(
                static fn (DatasetColumn $column): array => $column->toArray(),
                $definition->columns,
            ),
            'parameters' => array_map(
                static fn (DatasetParameter $parameter): array => $parameter->toArray(),
                $definition->parameters,
            ),
            'dataset_id' => $datasetId,
            'label' => $definition->label,
            'origin' => 'code',
        ];
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array{sql: string, mode: string, max_rows: int, columns: list<array{name: string, label: string, type: string}>, parameters: list<array<string, mixed>>, dataset_id: string, label: string, origin: string}
     */
    private function compileSqlDataset(int $id, int $spaceId, array $parameters): array
    {
        $dataset = $this->datavizSqlDatasetRepository->find($id, $spaceId);

        if ($dataset === null) {
            throw new InvalidArgumentException('Dataset SQL introuvable.');
        }

        $sql = $this->renderSql($dataset->sql, $dataset->parameters, $parameters, $spaceId);

        $columns = $dataset->columns;
        if ($columns === []) {
            $columns = $this->datavizReadOnlyQueryRunner->describe($sql);
        }

        $columns = array_map(static function (array $column): array {
            return [
                'name' => (string) ($column['name'] ?? ''),
                'label' => (string) ($column['label'] ?? $column['name'] ?? ''),
                'type' => (string) ($column['type'] ?? 'string'),
            ];
        }, $columns);

        return [
            'sql' => $sql,
            'mode' => $dataset->mode,
            'max_rows' => $dataset->maxRows,
            'columns' => $columns,
            'parameters' => array_map(
                static fn (DatasetParameter $parameter): array => $parameter->toArray(),
                $dataset->parameters,
            ),
            'dataset_id' => 'sql:' . $dataset->id,
            'label' => $dataset->title,
            'origin' => 'sql',
        ];
    }

    /**
     * @param list<\YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetParameter> $declared
     * @param array<string, mixed> $values
     */
    private function renderSql(string $sql, array $declared, array $values, int $spaceId): string
    {
        $template = new DatasetSqlTemplate($sql, $declared);

        return $template->render(
            $values,
            $spaceId,
            fn (string|int|float|bool $value): string => $this->db->quote($value),
        );
    }

    private function canReadNative(DatasetDefinition $definition, int $spaceId): bool
    {
        return $definition->requiredPermission === null
            || $this->coreAclHelper->hasGlobalPermission($definition->requiredPermission, $spaceId);
    }

    private function assertView(int $spaceId): void
    {
        if ($spaceId <= 0) {
            throw new InvalidArgumentException('Space invalide.');
        }

        if (!$this->coreAclHelper->hasGlobalPermission(Permissions::VIEW, $spaceId)) {
            throw new AccessDeniedException();
        }
    }

    /** @return array<string, mixed> */
    private function presentNative(string $id, DatasetDefinition $definition): array
    {
        $required = (new DatasetSqlTemplate($definition->sql, $definition->parameters))
            ->requiredParameterNames();

        return [
            'id' => $id,
            'label' => $definition->label,
            'description' => $definition->description,
            'columns' => array_map(
                static fn (DatasetColumn $column): array => $column->toArray(),
                $definition->columns,
            ),
            'parameters' => $this->presentParameters($definition->parameters, $required),
            'mode' => $definition->mode,
            'origin' => 'code',
        ];
    }

    /** @return array<string, mixed> */
    private function presentSql(SqlDataset $dataset): array
    {
        $required = (new DatasetSqlTemplate($dataset->sql, $dataset->parameters))
            ->requiredParameterNames();

        return [
            'id' => 'sql:' . $dataset->id,
            'label' => $dataset->title,
            'description' => $dataset->description,
            'columns' => $dataset->columns,
            'parameters' => $this->presentParameters($dataset->parameters, $required),
            'mode' => $dataset->mode,
            'origin' => 'sql',
        ];
    }

    /**
     * @param list<DatasetParameter> $parameters
     * @param list<string> $required
     * @return list<array<string, mixed>>
     */
    private function presentParameters(array $parameters, array $required): array
    {
        return array_map(
            static fn (DatasetParameter $parameter): array => $parameter->toArray() + [
                'required' => in_array($parameter->name, $required, true),
            ],
            $parameters,
        );
    }

    private function registry(): DatasetRegistry
    {
        $plugin = $this->app->getExtensions()['plg_dataviz'] ?? null;

        if (!$plugin instanceof Plugin) {
            throw new TechException('L’extension Dataviz est indisponible.');
        }

        $registry = $plugin->getDatasetRegistry();

        if ($registry === null) {
            throw new TechException('Le registre des datasets Dataviz n’est pas initialisé.');
        }

        return $registry;
    }
}
