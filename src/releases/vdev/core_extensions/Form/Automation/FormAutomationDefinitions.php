<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Automation;

use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationActionDefinition;
use YTassy\Tycms\CoreExts\Automation\Language\Action\AutomationParameterDefinition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationPayloadFieldDefinition;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationPrincipalMode;
use YTassy\Tycms\CoreExts\Automation\ExtensionApi\V1\AutomationTriggerDefinition;
use YTassy\Tycms\CoreExts\Automation\Language\Registry\FunctionEffect;
use YTassy\Tycms\CoreExts\Form\Automation\Actions\FormGetAnswerAction;
use YTassy\Tycms\CoreExts\Form\Automation\Actions\FormGetAnswersAction;
use YTassy\Tycms\CoreExts\Form\Permissions;

/**
 * Catalogue Automation fourni par `plg_form`.
 *
 * Les lectures restent bornées par `RESPONSE_READ` et par le Space réel de la
 * réponse. Le déclencheur public porte un principal anonyme ; un scénario qui
 * doit lire les réponses choisit le mode Auteur dans son propre éditeur.
 */
final class FormAutomationDefinitions
{
    /** @return list<AutomationActionDefinition> */
    public static function actions(): array
    {
        return [
            new AutomationActionDefinition(
                id: 'form::getAnswer',
                label: 'Lire une réponse de formulaire',
                handlerClass: FormGetAnswerAction::class,
                description: 'Lit une valeur précise, par UUID ou nom technique, d’une réponse du Space du scénario.',
                parameters: [
                    new AutomationParameterDefinition('responseId', 'int', true, label: 'Réponse'),
                    new AutomationParameterDefinition(
                        'questionId',
                        'string',
                        true,
                        label: 'Question (UUID ou nom technique)',
                    ),
                ],
                returnType: 'mixed',
                returnSchema: ['type' => 'mixed'],
                effect: FunctionEffect::READ,
                requiredPermissions: [Permissions::RESPONSE_READ],
                timeoutSeconds: 5,
                maxOutputBytes: 65536,
            ),
            new AutomationActionDefinition(
                id: 'form::getAnswers',
                label: 'Lire plusieurs réponses de formulaire',
                handlerClass: FormGetAnswersAction::class,
                description: 'Lit au plus 50 valeurs par UUID ou nom technique d’une réponse du Space du scénario.',
                parameters: [
                    new AutomationParameterDefinition('responseId', 'int', true, label: 'Réponse'),
                    new AutomationParameterDefinition(
                        'questionIds',
                        'list',
                        true,
                        label: 'Questions (UUID ou noms techniques)',
                    ),
                ],
                returnType: 'map',
                returnSchema: ['type' => 'map', 'values' => ['type' => 'mixed']],
                effect: FunctionEffect::READ,
                requiredPermissions: [Permissions::RESPONSE_READ],
                timeoutSeconds: 5,
                maxOutputBytes: 65536,
            ),
        ];
    }

    public static function displayTrigger(): AutomationTriggerDefinition
    {
        return new AutomationTriggerDefinition(
            id: 'form.display.prepare',
            label: 'Préparation de l’affichage d’un formulaire',
            description: 'Prépare les options, textes et libellés avant l’affichage public.',
            defaultPrincipalMode: AutomationPrincipalMode::AUTHOR,
            payloadFields: [
                new AutomationPayloadFieldDefinition('space_id', 'int', true, 'Space réel du formulaire.'),
                new AutomationPayloadFieldDefinition('form_id', 'int', true, 'Définition du formulaire.'),
                new AutomationPayloadFieldDefinition('version_id', 'int', true, 'Version publiée affichée.'),
                new AutomationPayloadFieldDefinition('locale', 'string', true, 'Langue demandée.'),
                new AutomationPayloadFieldDefinition('owner_extension', 'string', false, 'Extension propriétaire du contexte.'),
                new AutomationPayloadFieldDefinition('owner_type', 'string', false, 'Type de contexte hôte.'),
                new AutomationPayloadFieldDefinition('owner_id', 'string', false, 'Identifiant du contexte hôte.'),
                new AutomationPayloadFieldDefinition(
                    'visitor_user_id',
                    'int',
                    false,
                    'Compte connecté, ou absent pour un visiteur anonyme.',
                ),
            ],
            payloadExample: [
                'space_id' => 2,
                'form_id' => 14,
                'version_id' => 37,
                'locale' => 'fr',
                'owner_extension' => 'plg_form',
                'owner_type' => 'page-component',
                'owner_id' => 'page:28;node:uuid',
                'visitor_user_id' => null,
            ],
        );
    }

    public static function trigger(): AutomationTriggerDefinition
    {
        return new AutomationTriggerDefinition(
            id: 'form.response.submitted',
            label: 'Réponse à un formulaire',
            description: 'Déclenché après une soumission de formulaire du même Space.',
            defaultPrincipalMode: AutomationPrincipalMode::AUTHOR,
            payloadFields: [
                new AutomationPayloadFieldDefinition('space_id', 'int', true, 'Space réel du formulaire.'),
                new AutomationPayloadFieldDefinition('form_id', 'int', true, 'Définition du formulaire.'),
                new AutomationPayloadFieldDefinition('version_id', 'int', true, 'Version publiée utilisée.'),
                new AutomationPayloadFieldDefinition(
                    'response_id',
                    'int',
                    false,
                    'Réponse enregistrée, absente lorsque le formulaire ne stocke pas les réponses.',
                ),
                new AutomationPayloadFieldDefinition('locale', 'string', true, 'Langue de la soumission.'),
                new AutomationPayloadFieldDefinition('owner_extension', 'string', false, 'Extension propriétaire du contexte.'),
                new AutomationPayloadFieldDefinition('owner_type', 'string', false, 'Type de contexte hôte.'),
                new AutomationPayloadFieldDefinition('owner_id', 'string', false, 'Identifiant du contexte hôte.'),
                new AutomationPayloadFieldDefinition(
                    'answers',
                    'object',
                    false,
                    'Valeurs indexées par nom technique, toujours transmises au scénario.',
                ),
            ],
            payloadExample: [
                'space_id' => 2,
                'form_id' => 14,
                'version_id' => 37,
                'response_id' => 1024,
                'locale' => 'fr',
                'owner_extension' => 'plg_form',
                'owner_type' => 'page-component',
                'owner_id' => 'page:28;node:uuid',
            ],
        );
    }
}
