<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event;

/** Enregistrement public d'un type d'événement. */
interface EventRegistry
{
    public function register(EventDefinition $definition): void;
}
