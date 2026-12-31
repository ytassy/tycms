<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event;

/** Enregistrement public d'un écouteur d'événements. */
interface EventListenerCatalog
{
    public function register(EventListenerDefinition $definition): void;
}
