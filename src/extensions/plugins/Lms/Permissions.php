<?php

declare(strict_types=1);

namespace YTassy\Tycms\Plugins\Lms;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\BasePermissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\PermDef;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\RequiresPermissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\RoleCrudManageable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\UiGroup;

/** Permissions globales du LMS, dans le Space réel de chaque ressource. */
final class Permissions extends BasePermissions
{
    #[PermDef('Voir le LMS', 'Consulter les catégories, cours, topics et leçons du Space.')]
    #[UiGroup('LMS', 'Consultation')]
    #[RoleCrudManageable]
    public const VIEW = 'plg_lms__VIEW';

    #[PermDef('Modifier le LMS', 'Créer et modifier catégories, cours, topics et leçons.')]
    #[UiGroup('LMS', 'Gestion')]
    #[RoleCrudManageable]
    #[RequiresPermissions(self::VIEW)]
    public const EDIT = 'plg_lms__EDIT';

    #[PermDef('Gérer les commandes LMS', 'Consulter et modifier les commandes du Space.')]
    #[UiGroup('LMS', 'Commandes')]
    #[RoleCrudManageable]
    #[RequiresPermissions(self::VIEW)]
    public const ORDERS = 'plg_lms__ORDERS';

    /**
     * Les acceptations portent l'identité et l'adresse du compte : ce droit
     * reste distinct de VIEW pour ne pas exposer ces données personnelles à
     * un profil qui consulte seulement le catalogue.
     */
    #[PermDef('Consulter les acceptations LMS', 'Consulter les preuves d’acceptation des leçons : compte, leçon et empreinte du contenu.')]
    #[UiGroup('LMS', 'Suivi')]
    #[RoleCrudManageable]
    #[RequiresPermissions(self::VIEW)]
    public const ACCEPTANCES = 'plg_lms__ACCEPTANCES';

    #[PermDef('Administrer le LMS', 'Modifier les réglages et les opérations sensibles du LMS.')]
    #[UiGroup('LMS', 'Administration')]
    #[RoleCrudManageable]
    #[RequiresPermissions(self::EDIT)]
    public const ADMIN = 'plg_lms__ADMIN';
}
