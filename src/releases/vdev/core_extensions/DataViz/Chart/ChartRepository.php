<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Chart;

use JsonException;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;

/**
 * Lecture et écriture des graphiques d’un Space.
 */
final class ChartRepository extends BaseHelper
{
    /** @return list<Chart> */
    public function listForSpace(int $spaceId): array
    {
        $rows = $this->db->select(
            'SELECT id, space_id, title, description, dataset_ref, config_json, updated '
            . 'FROM dataviz_charts WHERE space_id = % ORDER BY title ASC, id ASC',
            [$spaceId],
        );

        return array_map(fn (object $row): Chart => $this->hydrate($row), $rows);
    }

    public function find(int $id, int $spaceId): ?Chart
    {
        $row = $this->db->selectOneOrNull(
            'SELECT id, space_id, title, description, dataset_ref, config_json, updated '
            . 'FROM dataviz_charts WHERE id = % AND space_id = %',
            [$id, $spaceId],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @param array<string, mixed> $config */
    public function insert(
        int $spaceId,
        string $title,
        string $description,
        string $datasetRef,
        array $config,
        int $userId,
    ): int {
        $this->db->execute(
            'INSERT INTO dataviz_charts
                (space_id, title, description, dataset_ref, config_json, created_by, created)
             VALUES (%, %, %, %, %, %, NOW())',
            [
                $spaceId,
                $title,
                $description,
                $datasetRef,
                json_encode($config, JSON_THROW_ON_ERROR),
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
        string $datasetRef,
        array $config,
        int $userId,
    ): void {
        $this->db->execute(
            'UPDATE dataviz_charts
                SET title = %, description = %, dataset_ref = %, config_json = %,
                    updated_by = %, updated = NOW()
              WHERE id = % AND space_id = %',
            [
                $title,
                $description,
                $datasetRef,
                json_encode($config, JSON_THROW_ON_ERROR),
                $userId,
                $id,
                $spaceId,
            ],
        );
    }

    public function delete(int $id, int $spaceId): void
    {
        $this->db->execute(
            'DELETE FROM dataviz_charts WHERE id = % AND space_id = %',
            [$id, $spaceId],
        );
    }

    private function hydrate(object $row): Chart
    {
        try {
            $config = json_decode((string) $row->config_json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $config = [];
        }

        return new Chart(
            id: (int) $row->id,
            spaceId: (int) $row->space_id,
            title: (string) $row->title,
            description: (string) ($row->description ?? ''),
            datasetRef: (string) $row->dataset_ref,
            config: is_array($config) ? $config : [],
            updated: $row->updated === null ? null : (string) $row->updated,
        );
    }
}
