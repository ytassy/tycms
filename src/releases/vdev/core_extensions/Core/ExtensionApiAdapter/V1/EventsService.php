<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApiAdapter\V1;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\Event;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventActorType;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventAudience;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Services\Events;
use YTassy\Tycms\CoreExts\Core\Event\EventEmitter;

final class EventsService extends BaseApplicationItem implements Events
{
    public function emit(
        string $type,
        int $spaceId,
        array $data = [],
        ?EventAudience $audience = null,
        ?int $actorId = null,
        EventActorType $actorType = EventActorType::USER,
        ?string $subjectType = null,
        ?int $subjectId = null,
    ): Event {
        return $this->getSharedExtensionsClass(EventEmitter::class)->emit(
            $type,
            $spaceId,
            $data,
            $audience,
            $actorId,
            $actorType,
            $subjectType,
            $subjectId,
        );
    }

    public function maxRecipients(): int
    {
        return $this->getSharedExtensionsClass(EventEmitter::class)->maxRecipients();
    }
}
