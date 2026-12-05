<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Dashboard;

/**
 * Dashboard enregistré dans un Space.
 */
final class Dashboard
{
    /** @param array<string, mixed> $config */
    public function __construct(
        public readonly int $id,
        public readonly int $spaceId,
        public readonly string $title,
        public readonly string $description,
        public readonly array $config,
        public readonly ?int $requiredRoleId,
        public readonly ?string $updated = null,
    ) {
    }
}
