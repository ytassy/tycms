<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Dataset;

/**
 * Dataset SQL stocké pour un Space.
 *
 * Il est toujours créé par un compte qui détient `plg_dataviz__SQL` et le token
 * serveur. Sa requête peut lire hors du Space : c’est une capacité assumée,
 * rappelée dans la description de la permission.
 */
final class SqlDataset
{
    /**
     * @param list<array{name: string, type: string}> $columns
     * @param list<DatasetParameter> $parameters
     */
    public function __construct(
        public readonly int $id,
        public readonly int $spaceId,
        public readonly string $title,
        public readonly string $description,
        public readonly string $sql,
        public readonly string $mode,
        public readonly array $columns,
        public readonly array $parameters,
        public readonly int $maxRows = 5000,
    ) {
    }
}
