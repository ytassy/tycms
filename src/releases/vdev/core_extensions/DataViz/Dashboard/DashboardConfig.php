<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Dashboard;

use InvalidArgumentException;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetParameter;

/**
 * Configuration d’un dashboard.
 *
 * Un dashboard contient des onglets, des paramètres et des widgets. Chaque
 * widget pointe un chart du même Space, occupe une largeur de 1 à 12 colonnes
 * et peut mapper les paramètres de son dataset vers ceux du dashboard.
 */
final class DashboardConfig
{
    private const MAX_TABS = 10;
    private const MAX_WIDGETS = 30;
    private const MAX_PARAMETERS = 20;
    private const TAB_ID_PATTERN = '/\A[a-z0-9][a-z0-9_-]{0,39}\z/';
    private const WIDGET_ID_PATTERN = '/\A[a-z0-9][a-z0-9_-]{0,39}\z/';

    /** @param array<string, mixed> $data */
    private function __construct(public readonly array $data)
    {
    }

    /**
     * @param array<string, mixed> $raw
     * @param array<int, array{title: string, parameters: list<array<string, mixed>>}> $charts
     */
    public static function fromArray(array $raw, array $charts): self
    {
        $tabs = self::normalizeTabs($raw['tabs'] ?? null);
        $parameters = self::normalizeParameters($raw['parameters'] ?? []);
        $widgets = self::normalizeWidgets($raw['widgets'] ?? [], $tabs, $parameters, $charts);

        return new self([
            'tabs' => $tabs,
            'parameters' => $parameters,
            'widgets' => $widgets,
        ]);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * @return list<array{id: string, title: string}>
     */
    private static function normalizeTabs(mixed $raw): array
    {
        if ($raw === null || $raw === []) {
            return [['id' => 'main', 'title' => 'Vue d’ensemble']];
        }

        if (!is_array($raw) || count($raw) > self::MAX_TABS) {
            throw new InvalidArgumentException('Un dashboard est limité à dix onglets.');
        }

        $tabs = [];
        $ids = [];

        foreach ($raw as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Onglet de dashboard invalide.');
            }

            $id = trim((string) ($item['id'] ?? ''));

            if ($id === '' || preg_match(self::TAB_ID_PATTERN, $id) !== 1) {
                throw new InvalidArgumentException('Identifiant d’onglet invalide.');
            }

            if (isset($ids[$id])) {
                throw new InvalidArgumentException('Onglet en double : ' . $id);
            }

            $title = trim((string) ($item['title'] ?? ''));

            if ($title === '' || mb_strlen($title) > 100) {
                throw new InvalidArgumentException('Le titre d’un onglet est obligatoire et limité à 100 caractères.');
            }

            $ids[$id] = true;
            $tabs[] = ['id' => $id, 'title' => $title];
        }

        if ($tabs === []) {
            throw new InvalidArgumentException('Un dashboard doit avoir au moins un onglet.');
        }

        return $tabs;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function normalizeParameters(mixed $raw): array
    {
        if ($raw !== null && !is_array($raw)) {
            throw new InvalidArgumentException('Les paramètres du dashboard sont invalides.');
        }

        if (count($raw ?? []) > self::MAX_PARAMETERS) {
            throw new InvalidArgumentException('Un dashboard est limité à vingt paramètres.');
        }

        $parameters = [];
        $names = [];

        foreach ($raw ?? [] as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Paramètre de dashboard invalide.');
            }

            try {
                $parameter = DatasetParameter::fromArray($item);
            } catch (InvalidArgumentException $exception) {
                throw new InvalidArgumentException($exception->getMessage());
            }

            if (isset($names[$parameter->name])) {
                throw new InvalidArgumentException('Paramètre de dashboard en double : ' . $parameter->name);
            }

            $names[$parameter->name] = true;
            $parameters[] = $parameter->toArray();
        }

        return $parameters;
    }

    /**
     * @param mixed $raw
     * @param list<array{id: string, title: string}> $tabs
     * @param list<array<string, mixed>> $parameters
     * @param array<int, array{title: string, parameters: list<array<string, mixed>>}> $charts
     * @return list<array<string, mixed>>
     */
    private static function normalizeWidgets(mixed $raw, array $tabs, array $parameters, array $charts): array
    {
        if ($raw === null) {
            return [];
        }

        if (!is_array($raw) || count($raw) > self::MAX_WIDGETS) {
            throw new InvalidArgumentException('Un dashboard est limité à trente widgets.');
        }

        $tabIds = array_column($tabs, 'id');
        $defaultTab = $tabIds[0];
        $parameterTypes = [];

        foreach ($parameters as $parameter) {
            $parameterTypes[(string) $parameter['name']] = (string) $parameter['type'];
        }

        $widgets = [];
        $ids = [];

        foreach ($raw as $index => $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Widget de dashboard invalide.');
            }

            $id = trim((string) ($item['id'] ?? 'w' . ($index + 1)));

            if (preg_match(self::WIDGET_ID_PATTERN, $id) !== 1) {
                throw new InvalidArgumentException('Identifiant de widget invalide.');
            }

            if (isset($ids[$id])) {
                throw new InvalidArgumentException('Widget en double : ' . $id);
            }

            $chartId = (int) ($item['chart_id'] ?? 0);

            if ($chartId <= 0 || !isset($charts[$chartId])) {
                throw new InvalidArgumentException('Chart de widget introuvable : ' . $chartId);
            }

            $tabId = trim((string) ($item['tab_id'] ?? $defaultTab));

            if (!in_array($tabId, $tabIds, true)) {
                throw new InvalidArgumentException('Onglet de widget inconnu : ' . $tabId);
            }

            $width = (int) ($item['width'] ?? 6);

            if ($width < 1 || $width > 12) {
                throw new InvalidArgumentException('La largeur d’un widget doit être comprise entre 1 et 12.');
            }

            $title = trim((string) ($item['title'] ?? ''));
            if (mb_strlen($title) > 100) {
                throw new InvalidArgumentException('Le titre d’un widget est limité à 100 caractères.');
            }

            if ($title === '') {
                $title = (string) $charts[$chartId]['title'];
            }

            $widget = [
                'id' => $id,
                'chart_id' => $chartId,
                'tab_id' => $tabId,
                'title' => $title,
                'width' => $width,
                'bindings' => self::normalizeBindings(
                    $item['bindings'] ?? [],
                    $charts[$chartId]['parameters'],
                    $parameterTypes,
                ),
            ];

            $ids[$id] = true;
            $widgets[] = $widget;
        }

        return $widgets;
    }

    /**
     * @param mixed $raw
     * @param list<array<string, mixed>> $datasetParameters
     * @param array<string, string> $dashboardParameterTypes
     * @return array<string, string>
     */
    private static function normalizeBindings(mixed $raw, array $datasetParameters, array $dashboardParameterTypes): array
    {
        if ($raw === null || $raw === []) {
            return [];
        }

        if (!is_array($raw)) {
            throw new InvalidArgumentException('Les mappings de paramètres sont invalides.');
        }

        $datasetTypes = [];

        foreach ($datasetParameters as $parameter) {
            $datasetTypes[(string) $parameter['name']] = (string) $parameter['type'];
        }

        $bindings = [];

        foreach ($raw as $target => $source) {
            if (!is_string($target) || !isset($datasetTypes[$target])) {
                throw new InvalidArgumentException('Paramètre de dataset inconnu : ' . (string) $target);
            }

            if ($target === DatasetParameter::SPACE_PARAMETER) {
                throw new InvalidArgumentException('Le paramètre space_id ne peut pas être mappé.');
            }

            if (!is_string($source) || $source === '' || !isset($dashboardParameterTypes[$source])) {
                throw new InvalidArgumentException('Paramètre de dashboard inconnu : ' . (string) $source);
            }

            $datasetType = $datasetTypes[$target];
            $dashboardType = $dashboardParameterTypes[$source];

            if ($datasetType !== $dashboardType
                && !($dashboardType === DatasetParameter::TYPE_SELECT
                    && in_array($datasetType, [DatasetParameter::TYPE_STRING, DatasetParameter::TYPE_NUMBER], true))) {
                throw new InvalidArgumentException(
                    'Types incompatibles entre « ' . $target . ' » et « ' . $source . ' ».',
                );
            }

            $bindings[$target] = $source;
        }

        return $bindings;
    }
}
