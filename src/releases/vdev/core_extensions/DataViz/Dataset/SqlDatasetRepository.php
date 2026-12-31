<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Dataset;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;

/**
 * Lecture des datasets SQL d’un Space.
 *
 * La création et la modification passent par un workflow qui vérifie la
 * permission `plg_dataviz__SQL` et le token serveur ; ce dépôt ne fait que
 * relire des lignes déjà autorisées.
 */
final class SqlDatasetRepository extends BaseHelper
{
    /** @return list<SqlDataset> */
    public function listForSpace(int $spaceId): array
    {
        $rows = $this->db->select(
            'SELECT id, space_id, title, description, sql_text, mode, columns_json, parameters_json, max_rows '
            . 'FROM dataviz_datasets WHERE space_id = % ORDER BY title ASC, id ASC',
            [$spaceId],
        );

        return array_map(fn (object $row): SqlDataset => $this->hydrate($row), $rows);
    }

    public function find(int $id, int $spaceId): ?SqlDataset
    {
        $row = $this->db->selectOneOrNull(
            'SELECT id, space_id, title, description, sql_text, mode, columns_json, parameters_json, max_rows '
            . 'FROM dataviz_datasets WHERE id = % AND space_id = %',
            [$id, $spaceId],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    private function hydrate(object $row): SqlDataset
    {
        $columns = $row->columns_json ?? [];
        if (is_string($columns)) {
            $decoded = json_decode($columns, true);
            $columns = is_array($decoded) ? $decoded : [];
        }

        $normalized = [];
        if (is_array($columns)) {
            foreach ($columns as $column) {
                if (!is_array($column) || !isset($column['name'], $column['type'])) {
                    continue;
                }

                $normalized[] = [
                    'name' => (string) $column['name'],
                    'label' => (string) ($column['label'] ?? $column['name']),
                    'type' => (string) $column['type'],
                ];
            }
        }

        return new SqlDataset(
            id: (int) $row->id,
            spaceId: (int) $row->space_id,
            title: (string) $row->title,
            description: (string) ($row->description ?? ''),
            sql: (string) $row->sql_text,
            mode: $row->mode === 'aggregate' ? 'aggregate' : 'detail',
            columns: $normalized,
            parameters: $this->hydrateParameters($row->parameters_json ?? null),
            maxRows: max(1, (int) $row->max_rows),
        );
    }

    /** @return list<DatasetParameter> */
    private function hydrateParameters(mixed $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($raw)) {
            return [];
        }

        $parameters = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }

            $parameters[] = DatasetParameter::fromArray($item);
        }

        return $parameters;
    }
}
