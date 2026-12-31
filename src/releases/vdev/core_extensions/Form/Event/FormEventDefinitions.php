<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Event;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\Event;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventDefinition;

/**
 * Catalogue des événements métier de `plg_form`.
 *
 * Les charges utiles ne contiennent que des identifiants et le titre
 * d'administration. Aucune réponse, adresse ou valeur utilisateur n'est
 * transportée par un événement ou une notification.
 */
final class FormEventDefinitions
{
    /**
     * @param callable(int, ?string): ?string $formPath
     *        Chemin interne du formulaire pour une vue `edit` ou `responses`.
     * @return list<EventDefinition>
     */
    public static function all(callable $formPath): array
    {
        $editLink = static function (Event $event) use ($formPath): ?string {
            $formId = (int) ($event->data['form']['id'] ?? 0);

            return $formId > 0 ? $formPath($formId, 'edit') : null;
        };
        $responsesLink = static function (Event $event) use ($formPath): ?string {
            $formId = (int) ($event->data['form']['id'] ?? 0);

            return $formId > 0 ? $formPath($formId, 'responses') : null;
        };
        $listLink = static function (Event $event) use ($formPath): ?string {
            $formId = (int) ($event->data['form']['id'] ?? 0);

            return $formId > 0 ? $formPath($formId, null) : null;
        };

        return [
            new EventDefinition(
                id: 'form.definition.created',
                label: 'Formulaire créé',
                description: 'Un formulaire utilisateur a été créé.',
                uiPreferencesGroup: 'Formulaires',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_INFO,
                notifiable: true,
                notifyActor: false,
                title: 'Formulaire créé',
                bodySelf: 'Le formulaire {form.title} a été créé.',
                bodyOthers: 'Le formulaire {form.title} a été créé.',
                link: $editLink,
            ),
            new EventDefinition(
                id: 'form.definition.published',
                label: 'Formulaire publié',
                description: 'Une version d’un formulaire utilisateur a été publiée.',
                uiPreferencesGroup: 'Formulaires',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_INFO,
                notifiable: true,
                notifyActor: false,
                title: 'Formulaire publié',
                bodySelf: 'Le formulaire {form.title} a été publié dans sa version {version.number}.',
                bodyOthers: 'Le formulaire {form.title} a été publié dans sa version {version.number}.',
                link: $editLink,
            ),
            new EventDefinition(
                id: 'form.definition.archived',
                label: 'Formulaire archivé',
                description: 'Un formulaire utilisateur a été archivé.',
                uiPreferencesGroup: 'Formulaires',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_WARNING,
                notifiable: true,
                notifyActor: false,
                title: 'Formulaire archivé',
                bodySelf: 'Le formulaire {form.title} a été archivé.',
                bodyOthers: 'Le formulaire {form.title} a été archivé.',
                link: $listLink,
            ),
            new EventDefinition(
                id: 'form.response.submitted',
                label: 'Réponse reçue',
                description: 'Une réponse a été soumise à un formulaire utilisateur.',
                uiPreferencesGroup: 'Formulaires',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_INFO,
                notifiable: true,
                notifyActor: false,
                title: 'Nouvelle réponse',
                bodySelf: 'Nouvelle réponse au formulaire {form.title} (#{response.id}).',
                bodyOthers: 'Nouvelle réponse au formulaire {form.title} (#{response.id}).',
                link: $responsesLink,
            ),
            new EventDefinition(
                id: 'form.response.updated',
                label: 'Réponse modifiée',
                description: 'Une réponse à un formulaire utilisateur a été modifiée.',
                uiPreferencesGroup: 'Formulaires',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_INFO,
                notifiable: true,
                notifyActor: false,
                title: 'Réponse modifiée',
                bodySelf: 'La réponse #{response.id} du formulaire {form.title} a été modifiée.',
                bodyOthers: 'La réponse #{response.id} du formulaire {form.title} a été modifiée.',
                link: $responsesLink,
            ),
            new EventDefinition(
                id: 'form.response.deleted',
                label: 'Réponse supprimée',
                description: 'Une réponse à un formulaire utilisateur a été supprimée.',
                uiPreferencesGroup: 'Formulaires',
                category: EventDefinition::CATEGORY_USER,
                severity: EventDefinition::SEVERITY_WARNING,
                notifiable: true,
                notifyActor: false,
                title: 'Réponse supprimée',
                bodySelf: 'La réponse #{response.id} du formulaire {form.title} a été supprimée.',
                bodyOthers: 'La réponse #{response.id} du formulaire {form.title} a été supprimée.',
                link: $responsesLink,
            ),
        ];
    }
}
