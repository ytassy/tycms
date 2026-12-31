<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event;


/**
 * Fournisseur d'écouteurs d'événements d'une extension.
 *
 * Les types écoutés sont vérifiés après l'enregistrement de toutes les
 * définitions : un écouteur ne peut pas viser un type qui n'existe pas.
 */
interface IEventListenerProvider
{
    public function coreOnRegisterEventListeners(EventListenerCatalog $registry): void;
}
