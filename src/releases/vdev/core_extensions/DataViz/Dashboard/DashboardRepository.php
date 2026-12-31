<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Dashboard;

use JsonException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;

/**
 * Lecture et écriture des dashboards d’un Space.
 */
final class DashboardRepository extends BaseHelper
{
    /**
     * @param bool $publishedOnly Limiter aux dashboards publiés d’une page.
     * @return list<Dashboard>
     */
    public function listForSpace(int $spaceId, bool $publishedOnly = false): array
    {
        $rows = $this->db->select(
            'SELECT id, space_id, title, description, config_json, required_role_id, status, updated '
            . 'FROM dataviz_dashboards WHERE space_id = %'
            . ($publishedOnly ? ' AND status = ' . Dashboard::STATUS_PUBLISHED : '')
            . ' ORDER BY title ASC, id ASC',
            [$spaceId],
        );

        return array_map(fn (object $row): Dashboard => $this->hydrate($row), $rows);
    }

    public function findById(int $id): ?Dashboard
    {
        $row = $this->db->selectOneOrNull(
            'SELECT id, space_id, title, description, config_json, required_role_id, status, updated '
            . 'FROM dataviz_dashboards WHERE id = %',
            [$id],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /**
     * Dashboard publié, seul point d’entrée de la consultation publique.
     */
    public function findPublishedById(int $id): ?Dashboard
    {
        $row = $this->db->selectOneOrNull(
            'SELECT id, space_id, title, description, config_json, required_role_id, status, updated '
            . 'FROM dataviz_dashboards WHERE id = % AND status = ' . Dashboard::STATUS_PUBLISHED,
            [$id],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    public function find(int $id, int $spaceId): ?Dashboard
    {
        $row = $this->db->selectOneOrNull(
            'SELECT id, space_id, title, description, config_json, required_role_id, status, updated '
            . 'FROM dataviz_dashboards WHERE id = % AND space_id = %',
            [$id, $spaceId],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @param array<string, mixed> $config */
    public function insert(
        int $spaceId,
        string $title,
        string $description,
        array $config,
        ?int $requiredRoleId,
        int $status,
        int $userId,
    ): int {
        $this->db->execute(
            'INSERT INTO dataviz_dashboards
                (space_id, title, description, config_json, required_role_id, status, created_by, created)
             VALUES (%, %, %, %, %, %, %, NOW())',
            [
                $spaceId,
                $title,
                $description,
                json_encode($config, JSON_THROW_ON_ERROR),
                $requiredRoleId,
                $status,
                $userId,
            ],
        );

        return $this->db->getLastInsertId();
    }

    /** @param array<string, mixed> $config */
    public function update(
        int $id,
        int $spaceId,
        string $title,
        string $description,
        array $config,
        ?int $requiredRoleId,
        int $status,
        int $userId,
    ): void {
        $this->db->execute(
            'UPDATE dataviz_dashboards
                SET title = %, description = %, config_json = %, required_role_id = %,
                    status = %, updated_by = %, updated = NOW()
              WHERE id = % AND space_id = %',
            [
                $title,
                $description,
                json_encode($config, JSON_THROW_ON_ERROR),
                $requiredRoleId,
                $status,
                $userId,
                $id,
                $spaceId,
            ],
        );
    }

    public function updateStatus(int $id, int $spaceId, int $status): void
    {
        $this->db->execute(
            'UPDATE dataviz_dashboards
                SET status = %, updated = NOW()
              WHERE id = % AND space_id = %',
            [$status, $id, $spaceId],
        );
    }

    public function delete(int $id, int $spaceId): void
    {
        $this->db->execute(
            'DELETE FROM dataviz_dashboards WHERE id = % AND space_id = %',
            [$id, $spaceId],
        );
    }

    private function hydrate(object $row): Dashboard
    {
        try {
            $config = json_decode((string) $row->config_json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $config = [];
        }

        return new Dashboard(
            id: (int) $row->id,
            spaceId: (int) $row->space_id,
            title: (string) $row->title,
            description: (string) ($row->description ?? ''),
            config: is_array($config) ? $config : [],
            requiredRoleId: $row->required_role_id === null ? null : (int) $row->required_role_id,
            status: (int) $row->status,
            updated: $row->updated === null ? null : (string) $row->updated,
        );
    }
}
