<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Chart;

/**
 * Graphique enregistré dans un Space.
 */
final class Chart
{
    /** @param array<string, mixed> $config */
    public function __construct(
        public readonly int $id,
        public readonly int $spaceId,
        public readonly string $title,
        public readonly string $description,
        public readonly string $datasetRef,
        public readonly array $config,
        public readonly ?string $updated = null,
    ) {
    }
}
