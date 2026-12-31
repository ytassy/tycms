<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\Automation;

use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationActionDefinition;
use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationParameterDefinition;
use YTassy\Tycms\CoreExts\Automation\Language\Registry\FunctionEffect;
use YTassy\Tycms\CoreExts\Automation\Permissions as AutomationPermissions;
use YTassy\Tycms\CoreExts\Core\Automation\Actions\IcalListEventsAction;

/** Action iCal exposée au langage de scénarios. */
final class IcalAutomationActions
{
    /** @return list<AutomationActionDefinition> */
    public static function definitions(): array
    {
        return [
            new AutomationActionDefinition(
                id: 'ical::listEvents',
                label: 'Lire un calendrier iCal',
                handlerClass: IcalListEventsAction::class,
                description: 'Liste les événements d’un flux iCal public (Google Agenda, Outlook, etc.) sur une période.',
                parameters: [
                    new AutomationParameterDefinition(
                        'url',
                        'string',
                        true,
                        label: 'URL du flux',
                        description: 'Adresse HTTPS ou HTTP d’un flux iCal public, ou alias webcal://.',
                    ),
                    new AutomationParameterDefinition(
                        'days_max',
                        'int',
                        false,
                        30,
                        'Jours après',
                        'Nombre de jours à parcourir après maintenant. 0 s’arrête à l’instant présent.',
                    ),
                    new AutomationParameterDefinition(
                        'days_min',
                        'int',
                        false,
                        0,
                        'Jours avant',
                        'Nombre de jours à parcourir avant maintenant. 0 part de l’instant présent.',
                    ),
                    new AutomationParameterDefinition(
                        'filter_keyword',
                        'string',
                        false,
                        '',
                        'Titre contenant',
                        'Ne garde que les événements dont le titre contient ce texte, sans tenir compte de la casse.',
                    ),
                    new AutomationParameterDefinition(
                        'filter_keyword_no',
                        'string',
                        false,
                        '',
                        'Titre excluant',
                        'Exclut les événements dont le titre contient ce texte, sans tenir compte de la casse.',
                    ),
                    new AutomationParameterDefinition(
                        'time_zone',
                        'string',
                        false,
                        null,
                        'Fuseau',
                        'Fuseau IANA d’affichage, par exemple Europe/Paris. Par défaut, celui du Space.',
                    ),
                    new AutomationParameterDefinition(
                        'max_results',
                        'int',
                        false,
                        100,
                        'Limite',
                        'Nombre maximal d’événements, de 1 à 500.',
                    ),
                ],
                returnType: 'array',
                effect: FunctionEffect::READ,
                requiredPermissions: [AutomationPermissions::PUBLISH],
                timeoutSeconds: 15,
            ),
        ];
    }

    private function __construct()
    {
    }
}
