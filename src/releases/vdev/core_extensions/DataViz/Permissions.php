<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\DataViz;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\BasePermissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\PermDef;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\RoleCrudManageable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\RequiresPermissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\UiGroup;

/**
 * Permissions de Dataviz.
 *
 * SQL n'est volontairement pas `RoleCrudManageable` : `WFRole` réserve alors
 * son attribution à ROOT. Cette permission permet de lire toute la base ; elle
 * ne doit pas être accordée par un administrateur de Space.
 */
final class Permissions extends BasePermissions
{
    #[PermDef('Voir les tableaux de bord', 'Consulter les datasets autorisés, les graphiques et les tableaux de bord du Space.')]
    #[UiGroup('Dataviz', 'Consultation')]
    #[RoleCrudManageable]
    public const VIEW = 'plg_dataviz__VIEW';

    #[PermDef('Modifier les tableaux de bord', 'Créer et modifier les graphiques et les tableaux de bord du Space.')]
    #[UiGroup('Dataviz', 'Édition')]
    #[RoleCrudManageable]
    #[RequiresPermissions(self::VIEW)]
    public const EDIT = 'plg_dataviz__EDIT';

    #[PermDef(
        'Exécuter du SQL libre',
        'Permet de créer des datasets SQL en lecture sur toute la base. '
        . 'Un compte qui la détient peut lire les données des autres Spaces. '
        . 'Ne l’accorder qu’à des comptes de confiance.',
    )]
    #[UiGroup('Dataviz', 'Sources de données')]
    #[RequiresPermissions(self::EDIT)]
    public const SQL = 'plg_dataviz__SQL';
}
