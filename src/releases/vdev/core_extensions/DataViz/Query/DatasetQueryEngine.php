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
     * Exécute un dataset et retourne ses colonnes et ses lignes.
     *
     * @param array<string, mixed> $parameters Valeurs des variables du modèle.
     * @return array{id: string, columns: list<array<string, mixed>>, rows: list<array<string, mixed>>, truncated: bool}
     */
    public function run(string $datasetId, int $spaceId, int $limit = 5000, array $parameters = []): array
    {
        $this->assertView($spaceId);

        $datasetId = trim($datasetId);

        if (preg_match('/\Asql:(\d+)\z/', $datasetId, $matches) === 1) {
            return $this->runSqlDataset((int) $matches[1], $spaceId, $limit, $parameters);
        }

        return $this->runNativeDataset($datasetId, $spaceId, $limit, $parameters);
    }

    /** La permission d’écriture SQL est réservée à ROOT pour son attribution. */
    public function canAuthorSql(int $spaceId): bool
    {
        return $this->coreAclHelper->hasGlobalPermission(Permissions::SQL, $spaceId);
    }

    /**
     * @return array{id: string, columns: list<array<string, mixed>>, rows: list<array<string, mixed>>, truncated: bool}
     */
    private function runNativeDataset(string $datasetId, int $spaceId, int $limit, array $parameters): array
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

        $result = $this->datavizReadOnlyQueryRunner->run(
            $sql,
            min($limit, $definition->maxRows),
        );

        return [
            'id' => $datasetId,
            'columns' => array_map(
                static fn (DatasetColumn $column): array => $column->toArray(),
                $definition->columns,
            ),
            'rows' => $result['rows'],
            'truncated' => $result['truncated'],
        ];
    }

    /**
     * @return array{id: string, columns: list<array<string, mixed>>, rows: list<array<string, mixed>>, truncated: bool}
     */
    private function runSqlDataset(int $id, int $spaceId, int $limit, array $parameters): array
    {
        $dataset = $this->datavizSqlDatasetRepository->find($id, $spaceId);

        if ($dataset === null) {
            throw new InvalidArgumentException('Dataset SQL introuvable.');
        }

        $sql = $this->renderSql($dataset->sql, $dataset->parameters, $parameters, $spaceId);

        $result = $this->datavizReadOnlyQueryRunner->run(
            $sql,
            min($limit, $dataset->maxRows),
        );

        // Les colonnes sont introspectées à l’enregistrement. Une ancienne
        // ligne sans métadonnées reste lisible grâce à une description tardive.
        $columns = $dataset->columns;
        if ($columns === []) {
            $columns = $this->datavizReadOnlyQueryRunner->describe($sql);
        }

        return [
            'id' => 'sql:' . $dataset->id,
            'columns' => $columns,
            'rows' => $result['rows'],
            'truncated' => $result['truncated'],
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
