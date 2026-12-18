<?php

namespace YTassy\Tycms\CoreExts\Core\Helper\Config;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\BaseHelper;
use YTassy\Tycms\Lib\Forms\Form;

class FormsHelper extends BaseHelper
{
    public function getConfigForm(): Form
    {
        $select = static fn (string $name, string $label, string $default, array $values): array => [
            'name' => $name, 'type' => 'core.select', 'label' => $label, 'default' => $default,
            'options' => array_map(static fn (string $value): array => ['value' => $value, 'label' => $value], $values),
        ];

        // Centraliser ici les sections du formulaire du plugin Core.
        // Version 9 : jeton du bot Telegram dédié à la MFA, réservé à ROOT.
        // Version 8 : le canal de sécurité porte aussi les codes MFA et la validation d'adresse.
        // qui restent dans le modèle d'e-mail de l'espace principal. Une valeur
        // absente reprend le défaut du champ ; pour les rétentions, ce défaut est
        // `0`, qui ne supprime rien : une installation existante ne perd aucun
        // historique. Un dossier de scripts vide désactive l'ajout.
        return new Form($this, ['id' => 'plugin.core.config', 'version' => 9, 'sections' => [
            ['id' => 'mermaid', 'label' => 'Shortcodes', 'fields' => [
                ['type' => 'core.note', 'description' => 'Syntaxe : [[DIAGRAM,width=600px,theme=forest]] puis le code Mermaid, puis [[/DIAGRAM]]. Les options du diagramme remplacent les valeurs par défaut.'],
                ['name' => 'mermaid_default_width', 'type' => 'core.text', 'label' => 'Largeur', 'default' => '95%', 'validation' => ['pattern' => '^((?:10000|[1-9][0-9]{0,3})px|100%|[1-9][0-9]?%)$']],
                $select('mermaid_default_align', 'Alignement', 'center', ['left', 'center', 'right']),
                $select('mermaid_default_look', 'Rendu natif', 'auto', ['auto', 'classic', 'handDrawn', 'neo']),
                $select('mermaid_default_theme', 'Thème', 'auto', ['auto', 'default', 'base', 'dark', 'forest', 'neutral', 'neo', 'neo-dark', 'redux', 'redux-dark', 'redux-color', 'redux-dark-color']),
                $select('mermaid_default_sketch', 'Effet croquis (distinct du rendu handDrawn)', '1', ['0', '1']),
                ['name' => 'mermaid_default_wrapwidth', 'type' => 'core.number', 'label' => 'Retour à la ligne flowchart (px)', 'default' => 120, 'validation' => ['type' => 'integer', 'minimum' => 40, 'maximum' => 1000]],
            ]],
            ['id' => 'captcha', 'label' => 'Captcha', 'fields' => [
                ['type' => 'core.note', 'description' => 'La difficulté est exprimée en bits de tête à zéro. Chaque bit supplémentaire double le travail moyen : 18 bits demandent environ 262 000 essais, 20 bits environ un million. 18 bits est la valeur recommandée ; en dessous de 16, la preuve est très rapide mais peu dissuasive. Au-delà de 20, le calcul peut devenir pénible sur un téléphone et consommer la batterie.'],
                ['name' => 'captcha_pow_difficulty', 'type' => 'core.number', 'label' => 'Difficulté (bits)', 'default' => 18,
                    'validation' => ['type' => 'integer', 'minimum' => 12, 'maximum' => 24],
                    'description' => 'Bornée entre 12 et 24 bits. Réglage unique pour le site, visible seulement dans la configuration du Space racine ; une valeur absente utilise 18 bits.'],
            ]],
            ['id' => 'hls', 'label' => 'Vidéos HLS', 'fields' => [
                ['type' => 'core.note', 'description' => 'Sans mot de passe, video.key reste en clair. Dans les médias publics, toute personne connaissant son URL peut la télécharger. Changer le mot de passe rend les fichiers .crypt existants illisibles avant rechiffrement.'],
                ['name' => 'video_hls_libraries', 'type' => 'core.code', 'syntax' => 'json', 'label' => 'Bibliothèques HLS (JSON)', 'default' => '{}', 'validation' => ['maxLength' => 120000],
                    'description' => 'Objet {"alias":"/chemin/absolu"}. Racines lisibles par PHP, y compris hors du site.'],
                ['name' => 'video_hls_password', 'type' => 'core.text', 'label' => 'Mot de passe des clés vidéo (facultatif)', 'default' => '', 'ui' => ['inputType' => 'password'], 'validation' => ['maxLength' => 512],
                    'description' => 'Vide : clés en clair acceptées. Renseignez-le pour lire les fichiers VKEY1 et chiffrer les clés claires au premier accès. Conservez-le pour pouvoir relire les vidéos. Ce mot de passe est stocké en clair dans la configuration du Space.'],
            ]],
            ['id' => 'bunny', 'label' => 'Bunny', 'fields' => [
                ['type' => 'core.note', 'description' => 'Syntaxe : [[VIDEO, bunny:ID_BIBLIOTHEQUE/ID_VIDEO]]. USER_name, USER_email et USER_id utilisent le visiteur connecté ; sans connexion, ils affichent vide.'],
                ['name' => 'video_bunny_height', 'type' => 'core.text', 'label' => 'Hauteur du lecteur', 'default' => '500px', 'validation' => ['pattern' => '^[1-9][0-9]{0,3}(px|vh|%)$']],
                ['name' => 'video_bunny_expire', 'type' => 'core.number', 'label' => 'Validité des liens signés (secondes)', 'default' => 7200, 'validation' => ['type' => 'integer', 'minimum' => 900, 'maximum' => 604800]],
                ['name' => 'video_bunny_tokens', 'type' => 'core.code', 'syntax' => 'json', 'label' => 'Clés Bunny (JSON)', 'default' => '', 'validation' => ['maxLength' => 120000],
                    'description' => 'Objet {"bibliothèque":"clé"}. Vide conserve les clés enregistrées ; {} les supprime. Les clés sont stockées en clair en base et réaffichées uniquement dans cette configuration autorisée.'],
            ]],
            ['id' => 'notifications_telegram', 'label' => 'Notifications', 'fields' => [
                ['type' => 'core.note', 'description' => 'Jeton du bot utilisé par le mode « site » des connexions Telegram. Il n’est rendu que dans la configuration du Space racine, chiffré avec le secret de l’installation, et n’est jamais renvoyé en clair. Un changement de secret rend le jeton illisible : il faut le ressaisir.'],
                ['name' => 'notification_telegram_bot_token', 'type' => 'core.text', 'label' => 'Jeton du bot Telegram', 'default' => '', 'ui' => ['inputType' => 'password'], 'validation' => ['maxLength' => 512],
                    'description' => 'Vide conserve le jeton enregistré. Un jeton personnel fourni par un utilisateur reste dans sa connexion, jamais ici.'],
            ]],
            ['id' => 'notifications', 'label' => 'Journaux', 'fields' => [
                ['type' => 'core.note', 'description' => 'Durées de conservation appliquées par la purge horaire du CRON, par Space. `0` conserve tout ; les lignes sont supprimées par lots bornés.'],
                ['name' => 'event_log_retention_days', 'type' => 'core.number', 'label' => 'Conservation du journal d’événements (jours)', 'default' => 0, 'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3650],
                    'description' => 'Historique métier durable des actions. 0 = aucune limite.'],
                ['name' => 'notification_retention_days', 'type' => 'core.number', 'label' => 'Conservation des notifications (jours)', 'default' => 0, 'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3650],
                    'description' => 'Notifications de la boîte de réception. 0 = aucune limite.'],
                ['name' => 'notification_delivery_retention_days', 'type' => 'core.number', 'label' => 'Conservation des livraisons de notification (jours)', 'default' => 0, 'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3650],
                    'description' => 'Historique des envois externes (email, Telegram, Slack, Discord). 0 = aucune limite.'],
            ]],
            ['id' => 'custom_scripts', 'label' => 'Scripts personnalisés', 'fields' => [
                ['type' => 'core.note', 'description' => 'Le dossier doit déjà exister dans la racine publique du site, par exemple « scripts » pour /scripts/. Seuls les fichiers .js qu’il contient directement sont ajoutés, dans l’ordre alphabétique naturel, avant la fermeture du body. Les suffixes .module.js et .defer.js ajoutent type="module" ou defer. Le dossier ne peut pas être un dossier de médias et doit rester hors de tout lien symbolique. Laissez vide pour ne rien ajouter.'],
                ['name' => 'custom_js_directory', 'type' => 'core.text', 'label' => 'Dossier des scripts', 'default' => '', 'validation' => ['maxLength' => 200],
                    'description' => 'Chemin relatif à la racine publique, sans « .. ». La modification est réservée au super administrateur.'],
            ]],
            ['id' => 'password_reset_mail', 'label' => 'Sécurité des comptes', 'fields' => [
                ['name' => 'password_reset_mail_enabled', 'type' => 'core.switch', 'label' => 'Activer le canal de sécurité des comptes', 'default' => false,
                    'description' => 'Sert à la récupération du mot de passe, aux codes MFA par e-mail, à la validation d’adresse et aux avis de sécurité. S’applique aux comptes dont ce Space est l’espace principal.'],
                ['name' => 'password_reset_mail_domain', 'type' => 'core.text', 'label' => 'Domaine du lien', 'default' => '', 'validation' => ['maxLength' => 253],
                    'description' => 'Domaine utilisé dans les liens de sécurité. Il est distinct du domaine principal du Space. En développement : localhost:8088 (Configuration.dev doit être actif).'],
                ['name' => 'password_reset_mail_from', 'type' => 'core.text', 'label' => 'Adresse de l’expéditeur', 'default' => '', 'validation' => ['maxLength' => 254]],
                ['name' => 'password_reset_mail_name', 'type' => 'core.text', 'label' => 'Nom de l’expéditeur', 'default' => '', 'validation' => ['maxLength' => 100]],
                ['name' => 'password_reset_mail_host', 'type' => 'core.text', 'label' => 'Serveur SMTP', 'default' => '', 'validation' => ['maxLength' => 253]],
                ['name' => 'password_reset_mail_port', 'type' => 'core.number', 'label' => 'Port SMTP', 'default' => 465,
                    'validation' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 65535]],
                ['name' => 'password_reset_mail_tls', 'type' => 'core.select', 'label' => 'Sécurité SMTP', 'default' => 'ssl', 'options' => [
                    ['value' => 'ssl', 'label' => 'SMTPS'],
                    ['value' => 'tls', 'label' => 'STARTTLS'],
                    ['value' => '', 'label' => 'Sans chiffrement'],
                ]],
                ['name' => 'password_reset_mail_auth', 'type' => 'core.switch', 'label' => 'Authentification SMTP', 'default' => true],
                ['name' => 'password_reset_mail_user', 'type' => 'core.text', 'label' => 'Compte SMTP', 'default' => '', 'validation' => ['maxLength' => 254]],
                ['name' => 'password_reset_mail_password', 'type' => 'core.text', 'label' => 'Mot de passe SMTP', 'default' => '',
                    'ui' => ['inputType' => 'password'], 'validation' => ['maxLength' => 512],
                    'description' => 'Vide conserve le mot de passe déjà enregistré pour la même connexion.'],
                ['name' => 'mfa_email_enabled', 'type' => 'core.switch', 'label' => 'Autoriser le code MFA par e-mail', 'default' => false,
                    'description' => 'Nécessite le canal de sécurité activé ci-dessus. Le code est envoyé à l’adresse du compte et vaut aussi preuve de cette adresse.'],
                ['name' => 'mfa_sms_enabled', 'type' => 'core.switch', 'label' => 'Autoriser le code MFA par SMS', 'default' => false],
                ['name' => 'mfa_sms_provider', 'type' => 'core.select', 'label' => 'Fournisseur SMS', 'default' => 'smsfactor',
                    'options' => [
                        ['value' => 'smsfactor', 'label' => 'SMS Factor'],
                        ['value' => 'ovh', 'label' => 'OVH SMS'],
                    ]],
                ['name' => 'mfa_sms_sender', 'type' => 'core.text', 'label' => 'Expéditeur SMS', 'default' => '',
                    'validation' => ['maxLength' => 11],
                    'description' => '11 caractères alphanumériques maximum, selon le fournisseur.'],
                ['name' => 'mfa_sms_factor_token', 'type' => 'core.text', 'label' => 'Jeton API SMS Factor', 'default' => '',
                    'ui' => ['inputType' => 'password'], 'validation' => ['maxLength' => 512],
                    'description' => 'Vide conserve le jeton enregistré.'],
                ['name' => 'mfa_sms_ovh_endpoint', 'type' => 'core.select', 'label' => 'Région API OVH', 'default' => 'eu',
                    'options' => [
                        ['value' => 'eu', 'label' => 'Europe'],
                        ['value' => 'ca', 'label' => 'Canada'],
                        ['value' => 'us', 'label' => 'États-Unis'],
                    ]],
                ['name' => 'mfa_sms_ovh_application_key', 'type' => 'core.text', 'label' => 'Clé d’application OVH', 'default' => '',
                    'validation' => ['maxLength' => 255]],
                ['name' => 'mfa_sms_ovh_application_secret', 'type' => 'core.text', 'label' => 'Secret d’application OVH', 'default' => '',
                    'ui' => ['inputType' => 'password'], 'validation' => ['maxLength' => 512],
                    'description' => 'Vide conserve le secret enregistré.'],
                ['name' => 'mfa_sms_ovh_consumer_key', 'type' => 'core.text', 'label' => 'Consumer key OVH', 'default' => '',
                    'ui' => ['inputType' => 'password'], 'validation' => ['maxLength' => 512],
                    'description' => 'Vide conserve la consumer key enregistrée.'],
                ['name' => 'mfa_sms_ovh_service', 'type' => 'core.text', 'label' => 'Service SMS OVH', 'default' => '',
                    'validation' => ['maxLength' => 255]],
                ['type' => 'core.note', 'description' => 'Le canal porte aussi le lien de validation d’adresse et les avis de sécurité. Le message de récupération utilise le modèle « Mot de passe oublié » ; les codes MFA et les liens utilisent leurs propres modèles, réservés à ROOT.'],
            ]],
            ['id' => 'mfa_telegram', 'label' => 'Double authentification Telegram', 'fields' => [
                ['type' => 'core.note', 'description' => 'Bot dédié à la double authentification, distinct du bot de notifications. Le jeton est chiffré avec le secret de l’installation et n’est jamais réaffiché. Un bot déjà utilisé pour les notifications est refusé. À l’enregistrement d’un nouveau jeton, l’application vérifie le bot et supprime un éventuel webhook pour activer la relève périodique.'],
                ['name' => 'mfa_telegram_enabled', 'type' => 'core.switch', 'label' => 'Activer la MFA par Telegram', 'default' => false],
                ['name' => 'mfa_telegram_bot_token', 'type' => 'core.text', 'label' => 'Jeton du bot Telegram', 'default' => '',
                    'ui' => ['inputType' => 'password'], 'validation' => ['maxLength' => 512],
                    'description' => 'Vide conserve le jeton enregistré. Changer de bot oblige les comptes à réassocier leur chat.'],
            ]],
        ]]);
    }
}
