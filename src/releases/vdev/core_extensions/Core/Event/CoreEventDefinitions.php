<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Event;

/**
 * Catalogue des types d’événements émis par le Core.
 *
 * Les définitions vivent dans le code, comme les types de jobs ou les
 * composants de page. Cette classe isole le catalogue du plugin : `Plugin` ne
 * fait que l’enregistrer, et les prochains événements du Core s’ajoutent ici.
 *
 * Les textes ne portent aucune audience : le workflow émetteur décrit
 * l’audience dans `EventAudience` et l’émetteur la résout. Le lien est figé à
 * l’émission, car un job n’a pas de routes ; un run d’automatisation, sans
 * routes, obtient un chemin nul.
 */
final class CoreEventDefinitions
{
    /**
     * Définitions du Core.
     *
     * @param callable(string): ?string $administratorPage
     *        Chemin interne vers une page de l’administration, ou null lorsque
     *        l’application n’a pas de routes.
     * @return list<EventDefinition>
     */
    public static function all(callable $administratorPage): array
    {
        $assignmentsLink = static fn (Event $event): ?string => $administratorPage('user_assignments');
        $usersLink = static fn (Event $event): ?string => $administratorPage('users');

        return [
            new EventDefinition(
                id: 'core.user.role.assigned',
                label: 'Rôle attribué',
                description: 'Un rôle est attribué à un compte sur un Space.',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_INFO,
                notifiable: true,
                title: 'Rôle attribué',
                bodySelf: 'Vous avez attribué le rôle {role.name} à {user.name}.',
                bodyOthers: '{actor.name} a attribué le rôle {role.name} à {user.name}.',
                link: $assignmentsLink,
            ),
            new EventDefinition(
                id: 'core.user.role.removed',
                label: 'Rôle retiré',
                description: 'Un rôle est retiré à un compte sur un Space.',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_INFO,
                notifiable: true,
                title: 'Rôle retiré',
                bodySelf: 'Vous avez retiré le rôle {role.name} à {user.name}.',
                bodyOthers: '{actor.name} a retiré le rôle {role.name} à {user.name}.',
                link: $assignmentsLink,
            ),
            new EventDefinition(
                id: 'core.user.created',
                label: 'Compte créé',
                description: 'Un compte utilisateur a été créé.',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_INFO,
                notifiable: true,
                title: 'Compte créé',
                bodySelf: 'Vous avez créé le compte {user.name}.',
                bodyOthers: 'Le compte {user.name} a été créé.',
                link: $usersLink,
            ),
            new EventDefinition(
                id: 'core.user.updated',
                label: 'Compte modifié',
                description: 'Les informations d’un compte utilisateur ont été modifiées.',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_INFO,
                notifiable: true,
                title: 'Compte modifié',
                bodySelf: 'Vous avez modifié le compte {user.name}.',
                bodyOthers: 'Le compte {user.name} a été modifié.',
                link: $usersLink,
            ),
            new EventDefinition(
                id: 'core.user.blocked',
                label: 'Compte bloqué',
                description: 'Un compte utilisateur a été bloqué.',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_WARNING,
                notifiable: true,
                title: 'Compte bloqué',
                bodySelf: 'Vous avez bloqué le compte {user.name}.',
                bodyOthers: 'Le compte {user.name} a été bloqué.',
                link: $usersLink,
            ),
            new EventDefinition(
                id: 'core.user.unblocked',
                label: 'Compte débloqué',
                description: 'Un compte utilisateur bloqué a été réactivé.',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_INFO,
                notifiable: true,
                title: 'Compte débloqué',
                bodySelf: 'Vous avez débloqué le compte {user.name}.',
                bodyOthers: 'Le compte {user.name} a été débloqué.',
                link: $usersLink,
            ),
            new EventDefinition(
                id: 'core.user.deleted',
                label: 'Compte supprimé',
                description: 'Un compte utilisateur a été supprimé.',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_WARNING,
                notifiable: true,
                title: 'Compte supprimé',
                bodySelf: 'Vous avez supprimé le compte {user.name}.',
                bodyOthers: 'Le compte {user.name} a été supprimé.',
                link: $usersLink,
            ),
            new EventDefinition(
                id: 'core.user.password.updated',
                label: 'Mot de passe modifié',
                description: 'Le mot de passe d’un compte a été modifié.',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_WARNING,
                notifiable: true,
                title: 'Mot de passe modifié',
                bodySelf: 'Vous avez modifié votre mot de passe.',
                bodyOthers: 'Votre mot de passe a été modifié.',
                // Pas d'écran dédié : la cloche n'ouvre rien et l'e-mail
                // retombe sur l'URL du site.
                link: null,
            ),
            new EventDefinition(
                id: 'core.user.password.reset',
                label: 'Mot de passe réinitialisé',
                description: 'Le mot de passe d’un compte a été réinitialisé par le lien de récupération.',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_WARNING,
                notifiable: true,
                title: 'Mot de passe réinitialisé',
                bodySelf: 'Votre mot de passe a été réinitialisé.',
                bodyOthers: 'Votre mot de passe a été réinitialisé.',
                link: null,
            ),
            new EventDefinition(
                id: 'core.user.sso.linked',
                label: 'Connexion SSO associée',
                description: 'Une connexion SSO a été associée à un compte.',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_INFO,
                notifiable: true,
                title: 'Connexion SSO associée',
                bodySelf: 'Vous avez associé une connexion SSO à votre compte.',
                bodyOthers: 'Une connexion SSO a été associée à votre compte.',
                link: null,
            ),
            new EventDefinition(
                id: 'core.user.sso.unlinked',
                label: 'Connexion SSO retirée',
                description: 'Une connexion SSO a été retirée d’un compte.',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_WARNING,
                notifiable: true,
                title: 'Connexion SSO retirée',
                bodySelf: 'Vous avez retiré une connexion SSO de votre compte.',
                bodyOthers: 'Une connexion SSO a été retirée de votre compte.',
                link: null,
            ),
            new EventDefinition(
                id: 'core.user.space.joined',
                label: 'Espace rejoint',
                description: 'Un compte a rejoint un espace.',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_INFO,
                notifiable: true,
                title: 'Espace rejoint',
                bodySelf: 'Vous avez rejoint l’espace {space.name}.',
                bodyOthers: 'Le compte {user.name} a rejoint l’espace {space.name}.',
                link: $usersLink,
            ),
            new EventDefinition(
                id: 'core.user.group.assigned',
                label: 'Groupe attribué',
                description: 'Un groupe a été attribué à un compte.',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_INFO,
            ),
            new EventDefinition(
                id: 'core.user.group.removed',
                label: 'Groupe retiré',
                description: 'Un groupe a été retiré d’un compte.',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_INFO,
            ),
        ];
    }
}
