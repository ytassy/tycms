<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\Event;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventActorType;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventAudience;

/** Émission des événements métier déclarés. */
interface Events
{
    /** @param array<string, mixed> $data */
    public function emit(
        string $type,
        int $spaceId,
        array $data = [],
        ?EventAudience $audience = null,
        ?int $actorId = null,
        EventActorType $actorType = EventActorType::USER,
        ?string $subjectType = null,
        ?int $subjectId = null,
    ): Event;

    public function maxRecipients(): int;
}
