<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz\Dashboard;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Roles;

/**
 * Dashboard enregistré dans un Space.
 *
 * Le statut reprend les valeurs communes de publication. L'accès public cumule
 * la publication et le rôle requis : sans rôle, ou avec le rôle Invité, le
 * dashboard est visible de tous dès qu'il est publié.
 */
final class Dashboard
{
    public const STATUS_PUBLISHED = 1;
    public const STATUS_UNPUBLISHED = 0;
    public const STATUS_ARCHIVED = -1;
    public const STATUS_TRASHED = -2;

    /** @var list<int> */
    public const STATUSES = [
        self::STATUS_PUBLISHED,
        self::STATUS_UNPUBLISHED,
        self::STATUS_ARCHIVED,
        self::STATUS_TRASHED,
    ];

    /** @param array<string, mixed> $config */
    public function __construct(
        public readonly int $id,
        public readonly int $spaceId,
        public readonly string $title,
        public readonly string $description,
        public readonly array $config,
        public readonly ?int $requiredRoleId,
        public readonly int $status,
        public readonly ?string $updated = null,
    ) {
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    /**
     * Un dashboard sans rôle, ou réservé au rôle Invité, s'adresse au public.
     */
    public function isPublic(): bool
    {
        return $this->requiredRoleId === null || $this->requiredRoleId === Roles::ROLE_GEST;
    }
}
