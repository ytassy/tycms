<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Chart;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;
use YTassy\Tycms\CoreExts\DataViz\Traits\TraitDataVizHelpers;

/**
 * Exécution d’un graphique.
 *
 * Le dataset est compilé avec ses paramètres et son filtre Space, puis le
 * builder ajoute les dimensions, métriques et filtres du graphique. Le tout
 * passe par le moteur de lecture seule.
 */
final class ChartQueryEngine extends BaseHelper
{
    use TraitDataVizHelpers;

    /**
     * @param array<string, mixed> $config Configuration normalisée.
     * @param bool $authorizedForPage Le composant de page a déjà contrôlé la page et le rôle.
     * @return array{columns: list<array<string, mixed>>, rows: list<array<string, mixed>>, truncated: bool}
     */
    public function preview(string $datasetRef, array $config, int $spaceId, bool $authorizedForPage = false): array
    {
        $compiled = $this->datavizEngine->compile(
            $datasetRef,
            $spaceId,
            is_array($config['parameters'] ?? null) ? $config['parameters'] : [],
            $authorizedForPage,
        );

        $chart = (new ChartSqlBuilder())->build(
            $config,
            $compiled,
            fn (string|int|float|bool $value): string => $this->db->quote($value),
        );

        $result = $this->datavizReadOnlyQueryRunner->run(
            $chart['sql'],
            max(1, min(500, (int) $config['limit'])),
        );

        return [
            'columns' => $chart['columns'],
            'rows' => $result['rows'],
            'truncated' => $result['truncated'],
        ];
    }
}
