<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\WF;

use InvalidArgumentException;
use Throwable;
use YTassy\Tycms\CoreExts\DataViz\Dashboard\Dashboard;
use YTassy\Tycms\CoreExts\DataViz\Dashboard\DashboardConfig;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetParameter;
use YTassy\Tycms\CoreExts\DataViz\Permissions;
use YTassy\Tycms\CoreExts\DataViz\Traits\TraitDataVizHelpers;
use YTassy\Tycms\Exceptions\AccessDeniedException;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseWF;

/**
 * Édition et consultation des dashboards.
 *
 * Le WF valide la configuration contre les charts et les paramètres réels des
 * datasets, puis fusionne les paramètres du dashboard dans les charts pour
 * produire les données de chaque widget.
 */
final class WFDataVizDashboard extends BaseWF
{
    use TraitDataVizHelpers;

    private const MAX_TITLE_LENGTH = 255;
    private const MAX_DESCRIPTION_LENGTH = 2000;

    /** @return array<string, mixed> */
    public function getDirectory(): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertView($spaceId);

        $dashboards = array_map(
            fn (Dashboard $dashboard): array => $this->presentDashboard($dashboard, false),
            $this->datavizDashboardRepository->listForSpace($spaceId),
        );

        $spaceIds = $this->coreServices->spaces()->getSpaceIdsWithParents($spaceId);
        $roles = [];

        foreach ($this->coreServices->acl()->getRoles() as $role) {
            if (!in_array((int) $role->space_id, $spaceIds, true)) {
                continue;
            }

            $roles[] = [
                'id' => (int) $role->id,
                'name' => (string) $role->name,
                'space_id' => (int) $role->space_id,
                'space_title' => (string) ($role->space_title ?? ''),
            ];
        }

        return [
            'dashboards' => $dashboards,
            'can_edit' => $this->coreServices->acl()->hasGlobalPermission(Permissions::EDIT, $spaceId),
            'roles' => $roles,
        ];
    }

    /** @return array<string, mixed> */
    public function getDashboard(int $id): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertView($spaceId);

        return $this->presentDashboard($this->requireDashboard($id, $spaceId), true);
    }

    /** @return array<string, mixed> */
    public function createDashboard(object $data): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertEdit($spaceId);

        $payload = $this->normalizePayload($data);
        $this->assertRoleAllowed($payload['required_role_id'], $spaceId);
        $config = $this->validateConfig($payload['config'], $spaceId);

        // Un nouveau dashboard reste non publié tant que l’éditeur ne l’a pas
        // explicitement publié : sa configuration peut encore changer.
        $status = $payload['status'] ?? Dashboard::STATUS_UNPUBLISHED;

        $id = $this->datavizDashboardRepository->insert(
            $spaceId,
            $payload['title'],
            $payload['description'],
            $config->toArray(),
            $payload['required_role_id'],
            $status,
            $this->currentUserId(),
        );

        $this->logInfo(
            'Dashboard Dataviz créé.',
            ['dashboard_id' => $id, 'space_id' => $spaceId],
            'DATAVIZ_DASHBOARD_CREATED',
            'dataviz',
        );

        return $this->presentDashboard($this->requireDashboard($id, $spaceId), true);
    }

    /** @return array<string, mixed> */
    public function updateDashboard(int $id, object $data): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertEdit($spaceId);
        $dashboard = $this->requireDashboard($id, $spaceId);

        $payload = $this->normalizePayload($data);
        $this->assertRoleAllowed($payload['required_role_id'], $spaceId);
        $config = $this->validateConfig($payload['config'], $spaceId);

        // Un client qui ne transmet pas le statut conserve celui déjà en base.
        $status = $payload['status'] ?? $dashboard->status;

        $this->datavizDashboardRepository->update(
            $id,
            $spaceId,
            $payload['title'],
            $payload['description'],
            $config->toArray(),
            $payload['required_role_id'],
            $status,
            $this->currentUserId(),
        );

        $this->logInfo(
            'Dashboard Dataviz modifié.',
            ['dashboard_id' => $id, 'space_id' => $spaceId],
            'DATAVIZ_DASHBOARD_UPDATED',
            'dataviz',
        );

        return $this->presentDashboard($this->requireDashboard($id, $spaceId), true);
    }

    /**
     * Change le statut de publication sans réenregistrer toute la configuration.
     *
     * @return array<string, mixed>
     */
    public function changeDashboardStatus(int $id, string $status): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertEdit($spaceId);
        $dashboard = $this->requireDashboard($id, $spaceId);

        $status = filter_var($status, FILTER_VALIDATE_INT);

        if ($status === false || !in_array($status, Dashboard::STATUSES, true)) {
            ExceptionResponse::throwWarning('Statut de dashboard invalide.');
        }

        $oldStatus = $dashboard->status;

        $this->datavizDashboardRepository->updateStatus($id, $spaceId, $status);

        $this->logInfo(
            'Statut du dashboard Dataviz modifié.',
            [
                'dashboard_id' => $id,
                'space_id' => $spaceId,
                'before' => $oldStatus,
                'after' => $status,
            ],
            'DATAVIZ_DASHBOARD_STATUS_CHANGED',
            'dataviz',
        );

        return $this->presentDashboard($this->requireDashboard($id, $spaceId), true);
    }

    /** @return array{deleted: bool} */
    public function deleteDashboard(int $id): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertEdit($spaceId);
        $dashboard = $this->requireDashboard($id, $spaceId);

        // La corbeille est l’étape obligatoire avant une suppression définitive,
        // comme pour les pages et les entrées de menu.
        if ($dashboard->status !== Dashboard::STATUS_TRASHED) {
            ExceptionResponse::throwWarning('Seuls les dashboards dans la corbeille peuvent être supprimés.');
        }

        $this->datavizDashboardRepository->delete($id, $spaceId);

        $this->logInfo(
            'Dashboard Dataviz supprimé.',
            ['dashboard_id' => $id, 'space_id' => $spaceId],
            'DATAVIZ_DASHBOARD_DELETED',
            'dataviz',
        );

        return ['deleted' => true];
    }

    /**
     * Aperçu d’un brouillon de dashboard, sans rôle requis imposé.
     *
     * @return array<string, mixed>
     */
    public function previewDashboard(object $data): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertView($spaceId);

        $raw = $this->normalizeData($data);
        $configRaw = is_array($raw['config'] ?? null) ? $raw['config'] : [];
        $values = is_array($raw['values'] ?? null) ? $raw['values'] : [];

        $config = $this->validateConfig($configRaw, $spaceId);

        return $this->renderDashboard($config, $spaceId, $values);
    }

    /**
     * Données d’un dashboard enregistré, avec contrôle du rôle requis.
     *
     * @return array<string, mixed>
     */
    public function getData(int $id, object $data): array
    {
        $spaceId = $this->currentSpaceId();
        $this->assertView($spaceId);
        $dashboard = $this->requireDashboard($id, $spaceId);
        $this->assertCanViewDashboard($dashboard, $spaceId);

        $raw = $this->normalizeData($data);
        $values = is_array($raw['values'] ?? null) ? $raw['values'] : [];
        $config = $this->validateConfig($dashboard->config, $spaceId);
        $rendered = $this->renderDashboard($config, $spaceId, $values);

        return [
            'dashboard' => [
                'id' => $dashboard->id,
                'title' => $dashboard->title,
                'description' => $dashboard->description,
                'required_role_id' => $dashboard->requiredRoleId,
            ],
            ...$rendered,
        ];
    }

    /**
     * Dashboard consultable par un composant de page.
     *
     * Le composant de page a déjà appliqué la visibilité de la page. On
     * n’exige donc pas les permissions Dataviz d’administration : le rôle du
     * dashboard reste la barrière d’accès aux données.
     */
    public function findPublic(int $id): ?Dashboard
    {
        return $this->datavizDashboardRepository->findPublishedById($id);
    }

    public function canViewPublicDashboard(Dashboard $dashboard, bool $allowAdminPreview = false): bool
    {
        // L’aperçu dans l’éditeur de page reste possible pour les comptes qui
        // éditent Dataviz, quel que soit le statut ou le rôle requis.
        if ($allowAdminPreview
            && $this->coreServices->acl()->hasGlobalPermission(Permissions::VIEW, $dashboard->spaceId)) {
            return true;
        }

        // Hors aperçu, la publication est la première condition d’affichage.
        if (!$dashboard->isPublished()) {
            return false;
        }

        if ($dashboard->requiredRoleId === null) {
            return true;
        }

        if ($this->coreServices->acl()->isRoot()) {
            return true;
        }

        return $this->coreServices->acl()->hasGlobalRole($dashboard->requiredRoleId, $dashboard->spaceId);
    }

    /**
     * Données publiques d’un dashboard déjà autorisé.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public function getPublicDataForDashboard(
        Dashboard $dashboard,
        array $values = [],
        bool $allowAdminPreview = false,
    ): array {
        if (!$this->canViewPublicDashboard($dashboard, $allowAdminPreview)) {
            ExceptionResponse::throwDanger('Ce dashboard est réservé à un rôle.');
        }

        $config = $this->validateConfig($dashboard->config, $dashboard->spaceId, true);
        $rendered = $this->renderDashboard($config, $dashboard->spaceId, $values, true);

        return [
            'dashboard' => [
                'id' => $dashboard->id,
                'title' => $dashboard->title,
                'description' => $dashboard->description,
            ],
            ...$rendered,
        ];
    }

    /**
     * Point d’entrée du rafraîchissement public par paramètres.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public function getPublicDataById(int $id, array $values = []): array
    {
        $dashboard = $this->datavizDashboardRepository->findPublishedById($id);

        if ($dashboard === null) {
            ExceptionResponse::throwWarning('Dashboard introuvable.');
        }

        return $this->getPublicDataForDashboard($dashboard, $values, false);
    }

    private function currentSpaceId(): int
    {
        return (int) $this->coreServices->spaces()->getCurrentSpace()->id;
    }

    private function assertView(int $spaceId): void
    {
        if (!$this->coreServices->acl()->hasGlobalPermission(Permissions::VIEW, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour consulter Dataviz.');
        }
    }

    private function assertEdit(int $spaceId): void
    {
        if (!$this->coreServices->acl()->hasGlobalPermission(Permissions::EDIT, $spaceId)) {
            ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour modifier un dashboard.');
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
     * @return array{title: string, description: string, required_role_id: ?int, status: ?int, config: array<string, mixed>}
     */
    private function normalizePayload(object $data): array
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

        if (!is_array($raw['config'] ?? null)) {
            ExceptionResponse::throwWarning('La configuration du dashboard est invalide.');
        }

        $roleId = null;
        if (($raw['required_role_id'] ?? null) !== null && $raw['required_role_id'] !== '') {
            $roleId = (int) $raw['required_role_id'];
        }

        // Absent ou vide : le workflow conserve le statut courant (ou applique
        // le statut non publié à la création).
        $status = null;
        if (($raw['status'] ?? null) !== null && $raw['status'] !== '') {
            $status = filter_var($raw['status'], FILTER_VALIDATE_INT);

            if ($status === false || !in_array($status, Dashboard::STATUSES, true)) {
                ExceptionResponse::throwWarning('Statut de dashboard invalide.');
            }
        }

        return [
            'title' => $title,
            'description' => $description,
            'required_role_id' => $roleId,
            'status' => $status,
            'config' => $raw['config'],
        ];
    }

    private function assertRoleAllowed(?int $roleId, int $spaceId): void
    {
        if ($roleId === null) {
            return;
        }

        if ($roleId <= 0) {
            ExceptionResponse::throwWarning('Rôle requis invalide.');
        }

        $spaceIds = $this->coreServices->spaces()->getSpaceIdsWithParents($spaceId);
        $role = $this->coreServices->acl()->getRoles()[$roleId] ?? null;

        if ($role === null || !in_array((int) $role->space_id, $spaceIds, true)) {
            ExceptionResponse::throwWarning('Le rôle requis n’appartient pas à ce Space.');
        }
    }

    /** @param array<string, mixed> $configRaw */
    private function validateConfig(array $configRaw, int $spaceId, bool $authorizedForPage = false): DashboardConfig
    {
        $charts = $this->resolveCharts($configRaw, $spaceId, $authorizedForPage);

        try {
            return DashboardConfig::fromArray($configRaw, $charts);
        } catch (InvalidArgumentException $exception) {
            ExceptionResponse::throwWarning($exception->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $configRaw
     * @return array<int, array{title: string, parameters: list<array<string, mixed>>}>
     */
    private function resolveCharts(array $configRaw, int $spaceId, bool $authorizedForPage = false): array
    {
        $widgets = is_array($configRaw['widgets'] ?? null) ? $configRaw['widgets'] : [];
        $charts = [];

        foreach ($widgets as $widget) {
            if (!is_array($widget)) {
                continue;
            }

            $chartId = (int) ($widget['chart_id'] ?? 0);

            if ($chartId <= 0 || isset($charts[$chartId])) {
                continue;
            }

            $chart = $this->datavizChartRepository->find($chartId, $spaceId);

            if ($chart === null) {
                ExceptionResponse::throwWarning('Chart de widget introuvable : ' . $chartId);
            }

            $parameters = is_array($chart->config['parameters'] ?? null) ? $chart->config['parameters'] : [];

            try {
                $compiled = $this->datavizEngine->compile($chart->datasetRef, $spaceId, $parameters, $authorizedForPage);
            } catch (AccessDeniedException) {
                ExceptionResponse::throwDanger('Vous ne disposez pas des droits pour un dataset du dashboard.');
            } catch (InvalidArgumentException $exception) {
                ExceptionResponse::throwWarning($exception->getMessage());
            }

            $charts[$chartId] = [
                'title' => $chart->title,
                'parameters' => $compiled['parameters'],
            ];
        }

        return $charts;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function renderDashboard(DashboardConfig $config, int $spaceId, array $values, bool $authorizedForPage = false): array
    {
        $data = $config->toArray();
        $parameterValues = $this->resolveParameterValues($data['parameters'], $values);
        $widgets = [];

        foreach ($data['widgets'] as $widget) {
            $widgets[] = $this->renderWidget($widget, $parameterValues, $spaceId, $authorizedForPage);
        }

        return [
            'config' => $data,
            'values' => $parameterValues,
            'widgets' => $widgets,
        ];
    }

    /**
     * @param list<array<string, mixed>> $parameters
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function resolveParameterValues(array $parameters, array $values): array
    {
        $resolved = [];

        foreach ($parameters as $parameterData) {
            $parameter = DatasetParameter::fromArray($parameterData);

            if (array_key_exists($parameter->name, $values)) {
                $raw = $values[$parameter->name];

                // Une valeur vide est un effacement explicite : elle ne doit
                // pas retomber sur la valeur par défaut du paramètre.
                if ($raw === null || $raw === '' || (is_array($raw) && $raw === [])) {
                    continue;
                }

                try {
                    $normalized = $parameter->normalize($raw);
                } catch (InvalidArgumentException $exception) {
                    ExceptionResponse::throwWarning($exception->getMessage());
                }

                if ($normalized !== null) {
                    $resolved[$parameter->name] = $normalized;
                }

                continue;
            }

            if ($parameter->default !== null) {
                $normalized = $parameter->normalize($parameter->default);
                if ($normalized !== null) {
                    $resolved[$parameter->name] = $normalized;
                }
            }
        }

        return $resolved;
    }

    /**
     * @param array<string, mixed> $widget
     * @param array<string, mixed> $parameterValues
     * @return array<string, mixed>
     */
    private function renderWidget(array $widget, array $parameterValues, int $spaceId, bool $authorizedForPage = false): array
    {
        $base = [
            'id' => $widget['id'],
            'chart_id' => $widget['chart_id'],
            'tab_id' => $widget['tab_id'],
            'title' => $widget['title'],
            'width' => $widget['width'],
            'type' => 'table',
            'options' => [],
            'columns' => [],
            'rows' => [],
            'truncated' => false,
            'error' => null,
        ];

        $chart = $this->datavizChartRepository->find((int) $widget['chart_id'], $spaceId);

        if ($chart === null) {
            $base['error'] = 'Chart introuvable.';
            return $base;
        }

        $base['type'] = (string) ($chart->config['type'] ?? 'table');
        $base['options'] = is_array($chart->config['options'] ?? null) ? $chart->config['options'] : [];

        $config = $chart->config;
        $config['parameters'] = is_array($chart->config['parameters'] ?? null)
            ? $chart->config['parameters']
            : [];

        foreach ($widget['bindings'] as $target => $source) {
            if (array_key_exists($source, $parameterValues)) {
                $config['parameters'][$target] = $parameterValues[$source];
            }
        }

        try {
            $result = $this->datavizChartEngine->preview($chart->datasetRef, $config, $spaceId, $authorizedForPage);
            $base['columns'] = $result['columns'];
            $base['rows'] = $result['rows'];
            $base['truncated'] = $result['truncated'];
        } catch (AccessDeniedException) {
            $base['error'] = 'Dataset non autorisé.';
        } catch (Throwable $exception) {
            $this->logException($exception);
            $base['error'] = 'Le graphique n’a pas pu être exécuté.';
        }

        return $base;
    }

    private function assertCanViewDashboard(Dashboard $dashboard, int $spaceId): void
    {
        if ($dashboard->requiredRoleId === null) {
            return;
        }

        if ($this->coreServices->acl()->isRoot()) {
            return;
        }

        // Les éditeurs peuvent prévisualiser un dashboard hors rôle.
        if ($this->coreServices->acl()->hasGlobalPermission(Permissions::EDIT, $spaceId)) {
            return;
        }

        if ($this->coreServices->acl()->hasGlobalRole($dashboard->requiredRoleId, $spaceId)) {
            return;
        }

        ExceptionResponse::throwDanger('Ce dashboard est réservé à un rôle.');
    }

    /** @return array<string, mixed> */
    private function presentDashboard(Dashboard $dashboard, bool $full): array
    {
        $data = [
            'id' => $dashboard->id,
            'title' => $dashboard->title,
            'description' => $dashboard->description,
            'required_role_id' => $dashboard->requiredRoleId,
            'status' => $dashboard->status,
            'is_public' => $dashboard->isPublic(),
            'updated' => $dashboard->updated,
            'tabs_count' => is_array($dashboard->config['tabs'] ?? null) ? count($dashboard->config['tabs']) : 0,
            'widgets_count' => is_array($dashboard->config['widgets'] ?? null) ? count($dashboard->config['widgets']) : 0,
        ];

        if ($full) {
            $data['config'] = $dashboard->config;
        }

        return $data;
    }

    private function requireDashboard(int $id, int $spaceId): Dashboard
    {
        $dashboard = $this->datavizDashboardRepository->find($id, $spaceId);

        if ($dashboard === null) {
            ExceptionResponse::throwWarning('Dashboard introuvable.');
        }

        return $dashboard;
    }
}
