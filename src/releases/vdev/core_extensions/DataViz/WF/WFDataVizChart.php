<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\WF;

use InvalidArgumentException;
use Throwable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\Traits\TraitCoreSharedHelpers;
use YTassy\Tycms\CoreExts\DataViz\Chart\Chart;
use YTassy\Tycms\CoreExts\DataViz\Chart\ChartConfig;
use YTassy\Tycms\CoreExts\DataViz\Permissions;
use YTassy\Tycms\CoreExts\DataViz\Traits\TraitDataVizHelpers;
use YTassy\Tycms\Exceptions\AccessDeniedException;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\WF\BaseWF;

/**
 * Édition et aperçu des graphiques.
 *
 * Le WF valide la configuration contre les colonnes du dataset, puis délègue
 * l’exécution au moteur en lecture seule. Aucun SQL du navigateur n’est exécuté
 * comme une requête libre : seuls le dataset compilé et les métadonnées
 * validées composent la requête.
 */
final class WFDataVizChart extends BaseWF
{
    use TraitCoreSharedHelpers;
    use TraitDataVizHelpers;

    private const MAX_TITLE_LENGTH = 255;
    private const MAX_DESCRIPTION_LENGTH = 2000;
    private const MAX_DATASET_REF_LENGTH = 191;

    /** @return array<string, mixed> */
    public function getDirectory(): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertView($spaceId);

        $charts = array_map(
            fn (Chart $chart): array => $this->presentChart($chart, false),
            $this->datavizChartRepository->listForSpace($spaceId),
        );

        return [
            'charts' => $charts,
            'can_edit' => $this->coreAclHelper->hasGlobalPermission(Permissions::EDIT, $spaceId),
        ];
    }

    /** @return array<string, mixed> */
    public function getChart(int $id): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertView($spaceId);

        return $this->presentChart($this->requireChart($id, $spaceId), true);
    }

    /** @return array<string, mixed> */
    public function createChart(object $data): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertEdit($spaceId);

        $payload = $this->normalizeChartPayload($data);
        $config = $this->validateChartConfig($payload['dataset_ref'], $payload['config'], $spaceId);

        $id = $this->datavizChartRepository->insert(
            $spaceId,
            $payload['title'],
            $payload['description'],
            $payload['dataset_ref'],
            $config->toArray(),
            $this->currentUserId(),
        );

        $this->logInfo(
            'Graphique Dataviz créé.',
            ['chart_id' => $id, 'space_id' => $spaceId, 'dataset_ref' => $payload['dataset_ref']],
            'DATAVIZ_CHART_CREATED',
            'dataviz',
        );

        return $this->presentChart($this->requireChart($id, $spaceId), true);
    }

    /** @return array<string, mixed> */
    public function updateChart(int $id, object $data): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertEdit($spaceId);
        $this->requireChart($id, $spaceId);

        $payload = $this->normalizeChartPayload($data);
        $config = $this->validateChartConfig($payload['dataset_ref'], $payload['config'], $spaceId);

        $this->datavizChartRepository->update(
            $id,
            $spaceId,
            $payload['title'],
            $payload['description'],
            $payload['dataset_ref'],
            $config->toArray(),
            $this->currentUserId(),
        );

        $this->logInfo(
            'Graphique Dataviz modifié.',
            ['chart_id' => $id, 'space_id' => $spaceId, 'dataset_ref' => $payload['dataset_ref']],
            'DATAVIZ_CHART_UPDATED',
            'dataviz',
        );

        return $this->presentChart($this->requireChart($id, $spaceId), true);
    }

    /** @return array{deleted: bool} */
    public function deleteChart(int $id): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertEdit($spaceId);
        $this->requireChart($id, $spaceId);

        $this->datavizChartRepository->delete($id, $spaceId);

        $this->logInfo(
            'Graphique Dataviz supprimé.',
            ['chart_id' => $id, 'space_id' => $spaceId],
            'DATAVIZ_CHART_DELETED',
            'dataviz',
        );

        return ['deleted' => true];
    }

    /**
     * Exécute un brouillon de graphique sans l’enregistrer.
     *
     * @return array<string, mixed>
     */
    public function previewChart(object $data): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertView($spaceId);

        $raw = $this->normalizeData($data);
        $datasetRef = trim((string) ($raw['dataset_ref'] ?? ''));
        $configRaw = is_array($raw['config'] ?? null) ? $raw['config'] : [];

        if ($datasetRef === '' || strlen($datasetRef) > self::MAX_DATASET_REF_LENGTH) {
            ExceptionResponse::throwWarning('Le dataset du graphique est invalide.');
        }

        $config = $this->validateChartConfig($datasetRef, $configRaw, $spaceId);

        try {
            return $this->datavizChartEngine->preview($datasetRef, $config->toArray(), $spaceId);
        } catch (AccessDeniedException) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour ce dataset.');
        } catch (Throwable $exception) {
            $this->logException($exception);
            ExceptionResponse::throwWarning('Le graphique n’a pas pu être exécuté : ' . $exception->getMessage());
        }
    }

    private function currentSpaceId(): int
    {
        return (int) $this->coreSpaceHelper->getCurrentSpace()->id;
    }

    private function assertView(int $spaceId): void
    {
        if (!$this->coreAclHelper->hasGlobalPermission(Permissions::VIEW, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour consulter Dataviz.');
        }
    }

    private function assertEdit(int $spaceId): void
    {
        if (!$this->coreAclHelper->hasGlobalPermission(Permissions::EDIT, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour modifier un graphique.');
        }
    }

    private function currentUserId(): int
    {
        $userId = $this->session->getUserId();

        if ($userId === null || $userId <= 0) {
            ExceptionResponse::throwDanger('Vous devez être connecté.');
        }

        return $userId;
    }

    /** @return array<string, mixed> */
    private function normalizeData(object $data): array
    {
        $decoded = json_decode(
            json_encode($data, JSON_THROW_ON_ERROR),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        if (!is_array($decoded)) {
            ExceptionResponse::throwWarning('Données invalides.');
        }

        return $decoded;
    }

    /**
     * @return array{title: string, description: string, dataset_ref: string, config: array<string, mixed>}
     */
    private function normalizeChartPayload(object $data): array
    {
        $raw = $this->normalizeData($data);

        $title = trim((string) ($raw['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > self::MAX_TITLE_LENGTH) {
            ExceptionResponse::throwWarning('Le titre est obligatoire et limité à 255 caractères.');
        }

        $description = trim((string) ($raw['description'] ?? ''));
        if (mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
            ExceptionResponse::throwWarning('La description est limitée à 2000 caractères.');
        }

        $datasetRef = trim((string) ($raw['dataset_ref'] ?? ''));
        if ($datasetRef === '' || strlen($datasetRef) > self::MAX_DATASET_REF_LENGTH) {
            ExceptionResponse::throwWarning('Le dataset du graphique est invalide.');
        }

        if (!is_array($raw['config'] ?? null)) {
            ExceptionResponse::throwWarning('La configuration du graphique est invalide.');
        }

        return [
            'title' => $title,
            'description' => $description,
            'dataset_ref' => $datasetRef,
            'config' => $raw['config'],
        ];
    }

    /** @param array<string, mixed> $rawConfig */
    private function validateChartConfig(string $datasetRef, array $rawConfig, int $spaceId): ChartConfig
    {
        $parameters = is_array($rawConfig['parameters'] ?? null) ? $rawConfig['parameters'] : [];

        try {
            $compiled = $this->datavizEngine->compile($datasetRef, $spaceId, $parameters);
        } catch (AccessDeniedException) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour ce dataset.');
        } catch (InvalidArgumentException $exception) {
            ExceptionResponse::throwWarning($exception->getMessage());
        }

        try {
            return ChartConfig::fromArray($rawConfig, $compiled['columns'], $compiled['mode']);
        } catch (InvalidArgumentException $exception) {
            ExceptionResponse::throwWarning($exception->getMessage());
        }
    }

    /** @return array<string, mixed> */
    private function presentChart(Chart $chart, bool $full): array
    {
        $data = [
            'id' => $chart->id,
            'title' => $chart->title,
            'description' => $chart->description,
            'dataset_ref' => $chart->datasetRef,
            'type' => (string) ($chart->config['type'] ?? ChartConfig::TYPE_LINE),
            'updated' => $chart->updated,
        ];

        if ($full) {
            $data['config'] = $chart->config;
        }

        return $data;
    }

    private function requireChart(int $id, int $spaceId): Chart
    {
        $chart = $this->datavizChartRepository->find($id, $spaceId);

        if ($chart === null) {
            ExceptionResponse::throwWarning('Graphique introuvable.');
        }

        return $chart;
    }
}
