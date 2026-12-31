<?php

namespace YTassy\Tycms\CoreExts\Core\Mail;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Mail\EmailTemplateDefinition;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Mail\EmailTemplateVariable;

/** Modèles métier livrés par Core ; leurs textes peuvent être surchargés par Space. */
final class CoreEmailTemplates
{
    /** @return list<EmailTemplateDefinition> */
    public static function all(): array
    {
        return [
            new EmailTemplateDefinition(
                id: 'password_reset',
                label: 'Mot de passe oublié',
                description: 'Lien permettant de choisir un nouveau mot de passe.',
                customizable: true,
                // Le lien donne accès à un compte global : son contenu ne doit
                // pas être modifiable par un administrateur de Space délégué.
                rootOnly: true,
                renderMode: 'default',
                variants: [
                    'fr' => [
                        'subject' => 'Réinitialiser votre mot de passe',
                        'bodyHtml' => '<p>Bonjour,</p><p>Pour choisir un nouveau mot de passe, '
                            . 'cliquez ici: <a href="%reset_url%">%reset_url%</a>.</p>',
                    ],
                    'en' => [
                        'subject' => 'Reset your password',
                        'bodyHtml' => '<p>Hello,</p><p>To choose a new password, '
                            . 'Click here: <a href="%reset_url%">%reset_url%</a>.</p>',
                    ],
                ],
                variables: [new EmailTemplateVariable(
                    'reset_url', 'url', true, 'https://example.test/reset/example',
                )],
            ),
            new EmailTemplateDefinition(
                id: 'mfa_code',
                label: 'Code de double authentification',
                description: 'Code temporaire envoyé par e-mail pour la double authentification.',
                customizable: true,
                rootOnly: true,
                renderMode: 'default',
                variants: [
                    'fr' => [
                        'subject' => 'Votre code de connexion',
                        'bodyHtml' => '<p>Bonjour,</p><p>Votre code de connexion est : '
                            . '<strong>%code%</strong></p><p>Il expire dans %expiry_minutes% minutes.</p>'
                            . '<p>Si vous n’êtes pas à l’origine de cette demande, ignorez ce message.</p>',
                    ],
                    'en' => [
                        'subject' => 'Your sign-in code',
                        'bodyHtml' => '<p>Hello,</p><p>Your sign-in code is: '
                            . '<strong>%code%</strong></p><p>It expires in %expiry_minutes% minutes.</p>'
                            . '<p>If you did not request it, ignore this message.</p>',
                    ],
                ],
                variables: [
                    new EmailTemplateVariable('code', 'text', true, '123456'),
                    new EmailTemplateVariable('expiry_minutes', 'text', true, '10'),
                    new EmailTemplateVariable('space_title', 'text', true, 'Exemple de site'),
                ],
            ),
            new EmailTemplateDefinition(
                id: 'email_verification',
                label: 'Validation d’adresse e-mail',
                description: 'Lien d’activation envoyé après une inscription.',
                customizable: true,
                rootOnly: true,
                renderMode: 'default',
                variants: [
                    'fr' => [
                        'subject' => 'Validez votre adresse e-mail',
                        'bodyHtml' => '<p>Bonjour,</p><p>Pour valider votre adresse, cliquez ici : '
                            . '<a href="%verify_url%">%verify_url%</a>.</p><p>Ce lien expire dans 24 heures.</p>',
                    ],
                    'en' => [
                        'subject' => 'Verify your email address',
                        'bodyHtml' => '<p>Hello,</p><p>To verify your address, click here: '
                            . '<a href="%verify_url%">%verify_url%</a>.</p><p>This link expires in 24 hours.</p>',
                    ],
                ],
                variables: [
                    new EmailTemplateVariable('verify_url', 'url', true, 'https://example.test/verify-email/example'),
                    new EmailTemplateVariable('space_title', 'text', true, 'Exemple de site'),
                ],
            ),
            new EmailTemplateDefinition(
                id: 'email_change_confirm',
                label: 'Confirmation de changement d’adresse',
                description: 'Lien envoyé à la nouvelle adresse pour confirmer le changement.',
                customizable: true,
                rootOnly: true,
                renderMode: 'default',
                variants: [
                    'fr' => [
                        'subject' => 'Confirmez votre nouvelle adresse e-mail',
                        'bodyHtml' => '<p>Bonjour,</p><p>Pour confirmer votre nouvelle adresse, cliquez ici : '
                            . '<a href="%confirm_url%">%confirm_url%</a>.</p><p>Ce lien expire dans une heure.</p>',
                    ],
                    'en' => [
                        'subject' => 'Confirm your new email address',
                        'bodyHtml' => '<p>Hello,</p><p>To confirm your new address, click here: '
                            . '<a href="%confirm_url%">%confirm_url%</a>.</p><p>This link expires in one hour.</p>',
                    ],
                ],
                variables: [
                    new EmailTemplateVariable('confirm_url', 'url', true, 'https://example.test/confirm-email/example'),
                    new EmailTemplateVariable('space_title', 'text', true, 'Exemple de site'),
                ],
            ),
            new EmailTemplateDefinition(
                id: 'security_notice',
                label: 'Avis de sécurité',
                description: 'Information envoyée après un changement d’adresse ou une réinitialisation MFA.',
                customizable: true,
                rootOnly: true,
                renderMode: 'default',
                variants: [
                    'fr' => [
                        'subject' => '%title%',
                        'bodyHtml' => '<p>Bonjour,</p><p><strong>%title%</strong></p><p>%body%</p>'
                            . '<p>%space_title%</p>',
                    ],
                    'en' => [
                        'subject' => '%title%',
                        'bodyHtml' => '<p>Hello,</p><p><strong>%title%</strong></p><p>%body%</p>'
                            . '<p>%space_title%</p>',
                    ],
                ],
                variables: [
                    new EmailTemplateVariable('title', 'text', true, 'Adresse e-mail modifiée'),
                    new EmailTemplateVariable('body', 'text', true, 'Le changement a été effectué.'),
                    new EmailTemplateVariable('space_title', 'text', true, 'Exemple de site'),
                ],
            ),
            new EmailTemplateDefinition(
                id: 'notification',
                label: 'Notification',
                description: 'Message envoyé lorsqu’un compte a activé le canal e-mail pour un événement.',
                customizable: true,
                renderMode: 'default',
                variants: [
                    'fr' => [
                        'subject' => '%space_title% : %title%',
                        'bodyHtml' => '<p>Bonjour,</p><p>%body%</p>'
                            . '<p><a href="%url%">Ouvrir la notification</a></p>'
                            . '<p>%space_title%</p>',
                    ],
                    'en' => [
                        'subject' => '%space_title%: %title%',
                        'bodyHtml' => '<p>Hello,</p><p>%body%</p>'
                            . '<p><a href="%url%">Open the notification</a></p>'
                            . '<p>%space_title%</p>',
                    ],
                ],
                variables: [
                    new EmailTemplateVariable('space_title', 'text', true, 'Exemple de site'),
                    new EmailTemplateVariable('title', 'text', true, 'Rôle attribué'),
                    new EmailTemplateVariable('body', 'text', true, 'Un rôle vous a été attribué.'),
                    new EmailTemplateVariable('url', 'url', true, 'https://example.test/administrator'),
                ],
            ),
            new EmailTemplateDefinition(
                id: 'registration_welcome',
                label: 'Bienvenue après inscription',
                description: 'Message de bienvenue pour un nouveau compte.',
                customizable: true,
                renderMode: 'default',
                variants: [
                    'fr' => [
                        'subject' => 'Bienvenue sur %space_title%',
                        'bodyHtml' => '<p>Bonjour %first_name%,</p><p>Votre inscription est enregistrée.</p>',
                    ],
                    'en' => [
                        'subject' => 'Welcome to %space_title%',
                        'bodyHtml' => '<p>Hello %first_name%,</p><p>Your registration is complete.</p>',
                    ],
                ],
                variables: [
                    new EmailTemplateVariable('space_title', 'text', true, 'Exemple de site'),
                    new EmailTemplateVariable('first_name', 'text', true, 'Alice'),
                ],
            ),
            new EmailTemplateDefinition(
                id: 'registration_sso_welcome',
                label: 'Bienvenue après inscription SSO',
                description: 'Message de bienvenue pour un compte créé avec un fournisseur SSO.',
                customizable: true,
                renderMode: 'default',
                variants: [
                    'fr' => [
                        'subject' => 'Bienvenue sur %space_title%',
                        'bodyHtml' => '<p>Bonjour,</p><p>Votre compte sur %space_title% a été créé avec votre fournisseur de connexion.</p>',
                    ],
                    'en' => [
                        'subject' => 'Welcome to %space_title%',
                        'bodyHtml' => '<p>Hello,</p><p>Your account on %space_title% was created with your sign-in provider.</p>',
                    ],
                ],
                variables: [new EmailTemplateVariable('space_title', 'text', true, 'Exemple de site')],
            ),
            new EmailTemplateDefinition(
                id: 'admin_account_welcome',
                label: 'Compte créé par un administrateur',
                description: 'Bienvenue avec le mot de passe initial du compte.',
                customizable: true,
                renderMode: 'default',
                variants: [
                    'fr' => [
                        'subject' => 'Votre compte sur %space_title%',
                        'bodyHtml' => '<p>Bonjour %first_name%,</p><p>Votre compte a été créé sur %space_title%.</p>'
                            . '<p>Votre mot de passe initial : <strong>%initial_password%</strong></p>'
                            . '<p>Connectez-vous et changez ce mot de passe dès que possible.</p>',
                    ],
                    'en' => [
                        'subject' => 'Your account on %space_title%',
                        'bodyHtml' => '<p>Hello %first_name%,</p><p>Your account has been created on %space_title%.</p>'
                            . '<p>Your initial password: <strong>%initial_password%</strong></p>'
                            . '<p>Sign in and change this password as soon as possible.</p>',
                    ],
                ],
                variables: [
                    new EmailTemplateVariable('space_title', 'text', true, 'Exemple de site'),
                    new EmailTemplateVariable('first_name', 'text', true, 'Alice'),
                    new EmailTemplateVariable(
                        'initial_password', 'text', true, 'ExempleSeulement123!',
                        allowedInSubject: false, requiredInBody: true,
                    ),
                ],
            ),
        ];
    }
}
