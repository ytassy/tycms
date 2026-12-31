<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\BasePermissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\PermDef;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\RoleCrudManageable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\UiGroup;

/**
 * Permissions du suivi d'audience.
 *
 * La lecture des jeux de données est globale au Space dans ce lot. La mise à
 * jour du fichier GeoLite2 est réservée à ROOT par le workflow, car la clé
 * MaxMind appartient à l'installation et non à un Space.
 */
final class Permissions extends BasePermissions
{
    #[PermDef('Consulter le suivi d’audience', 'Lire les statistiques de visites du Space.')]
    #[UiGroup('Suivi d’audience', 'Consultation')]
    #[RoleCrudManageable]
    public const VIEW = 'plg_tracking__VIEW';
}
