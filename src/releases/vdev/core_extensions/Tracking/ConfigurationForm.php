<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking;

use YTassy\Tycms\BaseApplicationItem;
use YTassy\Tycms\Lib\Forms\Form;

/**
 * Formulaire de configuration du suivi d'audience.
 *
 * Il est rendu par l'écran générique des extensions. La vue propre à
 * l'extension ajoute seulement le panneau de mise à jour GeoLite2 ; les
 * champs de ce formulaire restent la source de vérité de la configuration.
 */
final class ConfigurationForm
{
    public static function build(BaseApplicationItem $owner): Form
    {
        $defaults = Configuration::formDefaults();

        return new Form($owner, [
            'id' => 'plugin.tracking.config',
            'version' => 1,
            'sections' => [
                [
                    'id' => 'general',
                    'label' => 'Général',
                    'fields' => [
                        [
                            'type' => 'core.note',
                            'description' => 'La collecte est désactivée par défaut. Elle ne démarre qu’après activation pour le Space choisi. '
                                . 'Le stockage se fait dans les tables tracking_* et aucune donnée n’est envoyée à un service externe.',
                        ],
                        [
                            'name' => 'enabled',
                            'type' => 'core.switch',
                            'label' => 'Activer le suivi pour ce Space',
                            'default' => $defaults['enabled'],
                            'description' => 'Enregistre les pages vues et les sessions selon les réglages ci-dessous. '
                                . 'Une fois désactivé, les données existantes sont conservées jusqu’à leur purge.',
                        ],
                        [
                            'name' => 'retention_days',
                            'type' => 'core.number',
                            'label' => 'Rétention des sessions (jours)',
                            'default' => $defaults['retention_days'],
                            'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3650],
                            'description' => '0 = aucune suppression automatique. La purge supprime la session et, par cascade, ses pages et événements.',
                        ],
                        [
                            'name' => 'store_bots',
                            'type' => 'core.switch',
                            'label' => 'Enregistrer les robots',
                            'default' => $defaults['store_bots'],
                            'description' => 'Conserve les visites des robots détectés, notamment les robots IA et les moteurs de recherche. '
                                . 'Le champ is_bot permet ensuite de les distinguer. Désactivez ce réglage pour réduire le volume.',
                        ],
                        [
                            'name' => 'bot_retention_days',
                            'type' => 'core.number',
                            'label' => 'Rétention des robots (jours)',
                            'default' => $defaults['bot_retention_days'],
                            'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3650],
                            'description' => '0 = même durée que la rétention principale. Une durée plus courte limite le volume tout en gardant une vision du trafic automatisé.',
                        ],
                        [
                            'name' => 'ignore_paths',
                            'type' => 'core.textarea',
                            'label' => 'Chemins ignorés',
                            'default' => $defaults['ignore_paths'],
                            'validation' => ['maxLength' => 10000],
                            'ui' => ['rows' => 7],
                            'description' => 'Un préfixe par ligne, commençant par /. Aucune page dont le chemin commence par un de ces préfixes n’est enregistrée. '
                                . 'Conservez les routes d’administration, de réinitialisation de mot de passe, de SSO et de suivi.',
                        ],
                    ],
                ],
                [
                    'id' => 'privacy',
                    'label' => 'Confidentialité',
                    'fields' => [
                        [
                            'type' => 'core.note',
                            'description' => 'L’IP complète n’est jamais nécessaire au stockage. La géolocalisation utilise l’IP au moment de la requête, puis seule la valeur configurée est conservée.',
                        ],
                        [
                            'name' => 'visitor_cookie_enabled',
                            'type' => 'core.switch',
                            'label' => 'Cookie visiteur de 13 mois',
                            'default' => $defaults['visitor_cookie_enabled'],
                            'description' => 'Désactivé par défaut. Activé, un cookie first-party propre à ce Space permet de regrouper les sessions d’un même navigateur. '
                                . 'Il nécessite une mention de confidentialité et ne doit pas être activé sans base légale adaptée.',
                        ],
                        [
                            'name' => 'anonymize_ip',
                            'type' => 'core.switch',
                            'label' => 'Anonymiser l’IP',
                            'default' => $defaults['anonymize_ip'],
                            'description' => 'IPv4 : dernier octet remis à zéro. IPv6 : 80 derniers bits remis à zéro. '
                                . 'Désactivez uniquement si vous devez conserver l’IP complète pour une finalité documentée.',
                        ],
                        [
                            'name' => 'respect_dnt',
                            'type' => 'core.switch',
                            'label' => 'Respecter l’en-tête DNT',
                            'default' => $defaults['respect_dnt'],
                            'description' => 'Lorsqu’il est actif, un navigateur qui envoie DNT: 1 n’est pas suivi et ne reçoit pas le tag. '
                                . 'Le cookie de refus reste toujours respecté, même si cette option est désactivée.',
                        ],
                        [
                            'name' => 'respect_gpc',
                            'type' => 'core.switch',
                            'label' => 'Respecter Global Privacy Control',
                            'default' => $defaults['respect_gpc'],
                            'description' => 'Brave envoie Sec-GPC: 1 par défaut. Désactiver cette option permet de mesurer ces navigateurs, '
                                . 'mais affaiblit le signal de refus : à réserver à un test ou à une base légale adaptée. '
                                . 'Le cookie de refus reste toujours respecté.',
                        ],
                        [
                            'name' => 'ip_source',
                            'type' => 'core.select',
                            'label' => 'Adresse IP du client',
                            'default' => $defaults['ip_source'],
                            'options' => [
                                ['value' => 'remote', 'label' => 'Adresse directe (REMOTE_ADDR)'],
                                ['value' => 'cloudflare', 'label' => 'Cloudflare (CF-Connecting-IP)'],
                                ['value' => 'x_forwarded_for', 'label' => 'X-Forwarded-For avec proxys de confiance'],
                            ],
                            'description' => 'Adresse utilisée pour la géolocalisation et le stockage. '
                                . '« Adresse directe » est le choix sûr par défaut. '
                                . '« Cloudflare » n’est valide que si le site est réellement derrière Cloudflare ; l’origine doit aussi être restreinte aux adresses Cloudflare. '
                                . '« X-Forwarded-For » n’est utilisé que si l’adresse directe figure dans la liste des proxys de confiance.',
                        ],
                        [
                            'name' => 'trusted_proxies',
                            'type' => 'core.textarea',
                            'label' => 'Proxys de confiance',
                            'default' => $defaults['trusted_proxies'],
                            'validation' => ['maxLength' => 10000],
                            'ui' => ['rows' => 4],
                            'description' => 'Une adresse IP ou un CIDR par ligne, par exemple 10.0.0.0/8 ou 2001:db8::/32. '
                                . 'Utilisé uniquement avec X-Forwarded-For : le client est cherché de droite à gauche en sautant ces adresses. '
                                . 'Le préfixe 0 est refusé.',
                        ],
                        [
                            'name' => 'store_user_id',
                            'type' => 'core.switch',
                            'label' => 'Conserver l’identifiant du compte connecté',
                            'default' => $defaults['store_user_id'],
                            'description' => 'Désactivé par défaut. Le statut invité/connecté reste enregistré même sans identifiant.',
                        ],
                        [
                            'name' => 'store_social_ids',
                            'type' => 'core.switch',
                            'label' => 'Conserver fbclid et gclid',
                            'default' => $defaults['store_social_ids'],
                            'description' => 'Identifiants publicitaires Facebook et Google. Désactivé par défaut ; à réserver aux campagnes suivies avec consentement.',
                        ],
                        [
                            'name' => 'geo_enabled',
                            'type' => 'core.switch',
                            'label' => 'Géolocaliser les nouvelles sessions',
                            'default' => $defaults['geo_enabled'],
                            'description' => 'Utilise le fichier GeoLite2-City.mmdb local. Sans fichier ou sans mise à jour, la collecte continue sans pays.',
                        ],
                        [
                            'name' => 'geo_detail',
                            'type' => 'core.select',
                            'label' => 'Niveau de détail géographique',
                            'default' => $defaults['geo_detail'],
                            'options' => [
                                ['value' => 'country', 'label' => 'Pays uniquement'],
                                ['value' => 'region', 'label' => 'Pays et région'],
                                ['value' => 'city', 'label' => 'Pays, région, ville et coordonnées'],
                            ],
                            'description' => 'Le niveau le plus détaillé augmente la précision et la quantité de données personnelles conservées.',
                        ],
                    ],
                ],
                [
                    'id' => 'events',
                    'label' => 'Événements navigateur',
                    'fields' => [
                        [
                            'type' => 'core.note',
                            'description' => 'Le script est chargé uniquement sur les pages publiques suivies, sans cookie supplémentaire. '
                                . 'Il envoie le temps passé, la profondeur de scroll, les clics marqués, les téléchargements et, si activé, la lecture vidéo Bunny. '
                                . 'Il respecte DNT et Global Privacy Control.',
                        ],
                        [
                            'name' => 'js_events_enabled',
                            'type' => 'core.switch',
                            'label' => 'Activer les événements navigateur',
                            'default' => $defaults['js_events_enabled'],
                            'description' => 'Ajoute le tag et l’endpoint de beacon aux pages suivies. Sans ce réglage, seules les pages vues sont enregistrées.',
                        ],
                        [
                            'name' => 'scroll_thresholds',
                            'type' => 'core.text',
                            'label' => 'Seuils de scroll (%)',
                            'default' => $defaults['scroll_thresholds'],
                            'validation' => ['maxLength' => 100],
                            'description' => 'Valeurs séparées par des virgules, entre 1 et 100. Exemple : 25,50,75,100. '
                                . 'Chaque seuil est envoyé une fois par page. Vide = aucun suivi du scroll.',
                        ],
                        [
                            'name' => 'track_downloads',
                            'type' => 'core.switch',
                            'label' => 'Suivre les téléchargements',
                            'default' => $defaults['track_downloads'],
                            'description' => 'Détecte les liens de fichiers courants (PDF, documents, archives, médias) et les éléments data-track-download.',
                        ],
                        [
                            'name' => 'track_outbound',
                            'type' => 'core.switch',
                            'label' => 'Suivre les liens sortants',
                            'default' => $defaults['track_outbound'],
                            'description' => 'Enregistre un clic vers un autre domaine. Désactivé par défaut pour éviter le bruit.',
                        ],
                        [
                            'name' => 'track_video',
                            'type' => 'core.switch',
                            'label' => 'Suivre les vidéos Bunny',
                            'default' => $defaults['track_video'],
                            'description' => 'Écoute uniquement les messages de l’iframe Bunny attendue. Désactivé par défaut.',
                        ],
                    ],
                ],
                [
                    'id' => 'score',
                    'label' => 'Score de pertinence',
                    'fields' => [
                        [
                            'type' => 'core.note',
                            'description' => 'Score de 0 à 100, plus bas = plus suspect. Base + bonus de durée, de pages, de source et de pays, '
                                . 'moins les pénalités de page unique et les règles de rafale anti-robot. Les robots reçoivent score_bot. '
                                . 'Le score est recalculé à la création de la session, à chaque page vue et à chaque temps reçu. Il n’est jamais un contrôle de sécurité.',
                        ],
                        [
                            'name' => 'score_base',
                            'type' => 'core.number',
                            'label' => 'Score de base',
                            'default' => $defaults['score_base'],
                            'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                        ],
                        [
                            'name' => 'score_duration_good_sec',
                            'type' => 'core.number',
                            'label' => 'Durée considérée comme pertinente (secondes)',
                            'default' => $defaults['score_duration_good_sec'],
                            'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 86400],
                        ],
                        [
                            'name' => 'score_duration_bonus',
                            'type' => 'core.number',
                            'label' => 'Bonus de durée',
                            'default' => $defaults['score_duration_bonus'],
                            'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                        ],
                        [
                            'name' => 'score_pages_good',
                            'type' => 'core.number',
                            'label' => 'Nombre de pages pour le premier bonus',
                            'default' => $defaults['score_pages_good'],
                            'validation' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100000],
                        ],
                        [
                            'name' => 'score_pages_bonus',
                            'type' => 'core.number',
                            'label' => 'Premier bonus de pages',
                            'default' => $defaults['score_pages_bonus'],
                            'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                        ],
                        [
                            'name' => 'score_pages_very_good',
                            'type' => 'core.number',
                            'label' => 'Nombre de pages pour le second bonus',
                            'default' => $defaults['score_pages_very_good'],
                            'validation' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100000],
                        ],
                        [
                            'name' => 'score_pages_very_good_bonus',
                            'type' => 'core.number',
                            'label' => 'Second bonus de pages',
                            'default' => $defaults['score_pages_very_good_bonus'],
                            'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                        ],
                        [
                            'name' => 'score_source_points',
                            'type' => 'core.textarea',
                            'label' => 'Points par source de trafic',
                            'default' => $defaults['score_source_points'],
                            'validation' => ['maxLength' => 2000],
                            'ui' => ['rows' => 8],
                            'description' => 'Une ligne source:points. Sources acceptées : direct, organic, social, paid, email, referral, internal, unknown. '
                                . 'Une source absente vaut 0. Valeurs entre -100 et 100.',
                        ],
                        [
                            'name' => 'score_country_points',
                            'type' => 'core.textarea',
                            'label' => 'Points par pays',
                            'default' => $defaults['score_country_points'],
                            'validation' => ['maxLength' => 10000],
                            'ui' => ['rows' => 10],
                            'description' => 'Une ligne CODE:points, par exemple FR:15 ou US:-20. Codes pays à deux lettres, valeurs entre -100 et 100. '
                                . 'Un pays absent vaut 0. Le pays vient de GeoLite2 quand la géolocalisation est active.',
                        ],
                        [
                            'name' => 'score_single_page_short_sec',
                            'type' => 'core.number',
                            'label' => 'Seuil de page unique courte (secondes)',
                            'default' => $defaults['score_single_page_short_sec'],
                            'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 86400],
                        ],
                        [
                            'name' => 'score_single_page_short_penalty',
                            'type' => 'core.number',
                            'label' => 'Pénalité page unique courte',
                            'default' => $defaults['score_single_page_short_penalty'],
                            'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                        ],
                        [
                            'name' => 'score_single_page_zero_penalty',
                            'type' => 'core.number',
                            'label' => 'Pénalité page unique sans temps mesuré',
                            'default' => $defaults['score_single_page_zero_penalty'],
                            'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                        ],
                        [
                            'name' => 'score_no_referrer_penalty',
                            'type' => 'core.number',
                            'label' => 'Pénalité sans référent',
                            'default' => $defaults['score_no_referrer_penalty'],
                            'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                            'description' => 'S’applique à une session d’une page sans référent, sauf si le pays figure dans la liste exemptée.',
                        ],
                        [
                            'name' => 'score_no_referrer_exempt',
                            'type' => 'core.textarea',
                            'label' => 'Pays exemptés de la pénalité sans référent',
                            'default' => $defaults['score_no_referrer_exempt'],
                            'validation' => ['maxLength' => 1000],
                            'ui' => ['rows' => 4],
                            'description' => 'Codes pays à deux lettres, un par ligne.',
                        ],
                        [
                            'name' => 'score_bot',
                            'type' => 'core.number',
                            'label' => 'Score des robots',
                            'default' => $defaults['score_bot'],
                            'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                            'description' => 'Score attribué aux sessions marquées is_bot. Il est indépendant des autres règles.',
                        ],
                        [
                            'name' => 'score_rules',
                            'type' => 'core.textarea',
                            'label' => 'Règles conditionnelles (JSON)',
                            'default' => $defaults['score_rules'],
                            'validation' => ['maxLength' => 20000],
                            'ui' => ['rows' => 10],
                            'description' => 'Tableau JSON optionnel, 50 règles maximum. Une règle contient if, points et un label facultatif. '
                                . 'Champs : country_code, page_count, duration_sec, elapsed_sec, traffic_source, referrer_host, is_bot, device_type, bot_group. '
                                . 'Opérateurs : eq, neq, in, not_in, gt, gte, lt, lte, empty, not_empty. Les règles sont évaluées en PHP, jamais en SQL.',
                        ],
                        [
                            'name' => 'score_purge_below',
                            'type' => 'core.number',
                            'label' => 'Purger les sessions sous ce score',
                            'default' => $defaults['score_purge_below'],
                            'validation' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                            'description' => '0 = désactivé. Une valeur différente de 0 supprime les sessions dont le score est strictement inférieur, après le délai ci-dessous.',
                        ],
                        [
                            'name' => 'score_purge_after_days',
                            'type' => 'core.number',
                            'label' => 'Délai avant la purge par score (jours)',
                            'default' => $defaults['score_purge_after_days'],
                            'validation' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 3650],
                        ],
                    ],
                ],
                [
                    'id' => 'maxmind',
                    'label' => 'GeoLite2 (MaxMind)',
                    'fields' => [
                        [
                            'type' => 'core.note',
                            'description' => 'Le fichier est stocké dans var/geoip/GeoLite2-City.mmdb, hors racine HTTP. '
                                . 'Le compte et la clé servent uniquement au téléchargement. La clé est chiffrée avec le secret de l’installation et n’est jamais renvoyée au navigateur. '
                                . 'La mise à jour automatique est vérifiée par le CRON horaire et exécutée quand le fichier dépasse l’intervalle configuré.',
                        ],
                        [
                            'name' => 'maxmind_account_id',
                            'type' => 'core.text',
                            'label' => 'Identifiant de compte MaxMind',
                            'default' => $defaults['maxmind_account_id'],
                            'validation' => ['maxLength' => 32],
                            'description' => 'Numérique. Requis uniquement pour télécharger le fichier depuis MaxMind. Laissez vide si vous déposez le fichier manuellement : sa lecture n’en a pas besoin.',
                        ],
                        [
                            'name' => 'maxmind_license_key',
                            'type' => 'core.text',
                            'label' => 'Clé de licence MaxMind',
                            'default' => '',
                            'validation' => ['maxLength' => 512],
                            'ui' => ['inputType' => 'password'],
                            'description' => 'Requise avec l’identifiant de compte pour télécharger le fichier. Laisser vide conserve la clé enregistrée ; elle n’est jamais réaffichée en clair.',
                        ],
                        [
                            'name' => 'maxmind_auto_update',
                            'type' => 'core.switch',
                            'label' => 'Mise à jour automatique',
                            'default' => $defaults['maxmind_auto_update'],
                            'description' => 'Le CRON horaire vérifie si le fichier doit être remplacé. Un échec est retenté au plus une fois par jour.',
                        ],
                        [
                            'name' => 'maxmind_update_interval_days',
                            'type' => 'core.number',
                            'label' => 'Intervalle de mise à jour (jours)',
                            'default' => $defaults['maxmind_update_interval_days'],
                            'validation' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365],
                        ],
                    ],
                ],
            ],
        ]);
    }
}
