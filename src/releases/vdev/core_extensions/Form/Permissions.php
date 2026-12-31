<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\BasePermissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\PermDef;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\RoleCrudManageable;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\RequiresPermissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\UiGroup;

/**
 * Permissions des formulaires utilisateur.
 *
 * Elles restent globales au Space dans les premiers lots : il n'existe pas de
 * seconde ACL propre à un formulaire. Les permissions de réponse sont séparées
 * de celles de définition, car lire les réponses n'implique pas de pouvoir
 * modifier un formulaire, et inversement.
 */
final class Permissions extends BasePermissions
{
    #[PermDef('Voir les formulaires', 'Consulter les formulaires et leurs versions dans le Space.')]
    #[UiGroup('Formulaires', 'Définition')]
    #[RoleCrudManageable]
    public const VIEW = 'plg_form__VIEW';

    #[PermDef('Modifier les formulaires', 'Créer un formulaire et modifier son brouillon.')]
    #[UiGroup('Formulaires', 'Définition')]
    #[RoleCrudManageable]
    #[RequiresPermissions(self::VIEW)]
    public const EDIT = 'plg_form__EDIT';

    #[PermDef('Publier les formulaires', 'Publier, archiver et choisir la migration des réponses.')]
    #[UiGroup('Formulaires', 'Définition')]
    #[RoleCrudManageable]
    #[RequiresPermissions(self::EDIT)]
    public const PUBLISH = 'plg_form__PUBLISH';

    #[PermDef('Lire les réponses', 'Consulter les réponses des formulaires du Space.')]
    #[UiGroup('Formulaires', 'Réponses')]
    #[RoleCrudManageable]
    public const RESPONSE_READ = 'plg_form__RESPONSE_READ';

    #[PermDef('Modifier les réponses', 'Modifier une réponse autorisée et recalculer son évaluation.')]
    #[UiGroup('Formulaires', 'Réponses')]
    #[RoleCrudManageable]
    #[RequiresPermissions(self::RESPONSE_READ)]
    public const RESPONSE_EDIT = 'plg_form__RESPONSE_EDIT';

    #[PermDef('Supprimer les réponses', 'Supprimer une réponse selon le périmètre autorisé.')]
    #[UiGroup('Formulaires', 'Réponses')]
    #[RoleCrudManageable]
    #[RequiresPermissions(self::RESPONSE_READ)]
    public const RESPONSE_DELETE = 'plg_form__RESPONSE_DELETE';
}
