<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Tracking\Datasets;

use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetColumn;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetDefinition;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetParameter;

/**
 * Datasets d’audience exposés à Dataviz.
 *
 * Les colonnes sensibles (`session_key`, `ip`, `user_id`, `visitor_id`) ne
 * sortent jamais. Chaque SQL commence par son filtre `space_id`, injecté par
 * le moteur ; l’enveloppe du dataset de détail reste une seconde barrière.
 *
 * Les filtres sont des variables typées et facultatives. Un bloc `[[ ... ]]`
 * disparaît quand sa variable n’a pas de valeur ; le dataset reste utilisable
 * sans aucun filtre. Un paramètre placé hors d’un bloc serait requis, sauf
 * s’il possède une valeur par défaut.
 */
final class TrackingDatasets
{
    /** @return list<DatasetDefinition> */
    public static function definitions(): array
    {
        return [
            self::pageviews(),
            self::sessions(),
            self::events(),
        ];
    }

    private static function pageviews(): DatasetDefinition
    {
        return new DatasetDefinition(
            id: 'pageviews',
            label: 'Pages vues',
            description: 'Pages vues avec session, appareil, source et pays.',
            sql: <<<'SQL'
                SELECT
                    pv.space_id,
                    pv.id AS pageview_id,
                    pv.session_id,
                    pv.visited_at,
                    pv.visited_date,
                    pv.route_name,
                    pv.path,
                    pv.language,
                    pv.time_on_page_sec,
                    pv.scroll_max_pct,
                    s.is_bot,
                    s.bot_type,
                    s.device_type,
                    s.browser,
                    s.os,
                    s.country_code,
                    s.country_name,
                    s.region,
                    s.city,
                    s.traffic_source,
                    s.social_network,
                    s.search_engine,
                    s.referrer_host
                FROM tracking_pageviews pv
                INNER JOIN tracking_sessions s ON s.id = pv.session_id AND s.space_id = pv.space_id
                WHERE pv.space_id = {{space_id}}
                    [[ AND pv.visited_at >= {{date_begin}} ]]
                    [[ AND pv.visited_at < DATE_ADD({{date_end}}, INTERVAL 1 DAY) ]]
                    [[ AND s.is_bot = {{is_bot}} ]]
                    [[ AND s.country_code = {{country_code}} ]]
                    [[ AND pv.path = {{path}} ]]
                SQL,
            columns: [
                new DatasetColumn('space_id', 'Space', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('pageview_id', 'Page vue', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('session_id', 'Session', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('visited_at', 'Visite le', DatasetColumn::TYPE_DATETIME),
                new DatasetColumn('visited_date', 'Jour de visite', DatasetColumn::TYPE_DATE),
                new DatasetColumn('route_name', 'Route', DatasetColumn::TYPE_STRING),
                new DatasetColumn('path', 'Chemin', DatasetColumn::TYPE_STRING),
                new DatasetColumn('language', 'Langue', DatasetColumn::TYPE_STRING),
                new DatasetColumn('time_on_page_sec', 'Temps sur la page', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('scroll_max_pct', 'Scroll maximal', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('is_bot', 'Robot', DatasetColumn::TYPE_BOOLEAN),
                new DatasetColumn('bot_type', 'Type de robot', DatasetColumn::TYPE_STRING),
                new DatasetColumn('device_type', 'Appareil', DatasetColumn::TYPE_STRING),
                new DatasetColumn('browser', 'Navigateur', DatasetColumn::TYPE_STRING),
                new DatasetColumn('os', 'Système', DatasetColumn::TYPE_STRING),
                new DatasetColumn('country_code', 'Code pays', DatasetColumn::TYPE_STRING),
                new DatasetColumn('country_name', 'Pays', DatasetColumn::TYPE_STRING),
                new DatasetColumn('region', 'Région', DatasetColumn::TYPE_STRING),
                new DatasetColumn('city', 'Ville', DatasetColumn::TYPE_STRING),
                new DatasetColumn('traffic_source', 'Source', DatasetColumn::TYPE_STRING),
                new DatasetColumn('social_network', 'Réseau social', DatasetColumn::TYPE_STRING),
                new DatasetColumn('search_engine', 'Moteur', DatasetColumn::TYPE_STRING),
                new DatasetColumn('referrer_host', 'Référent', DatasetColumn::TYPE_STRING),
            ],
            parameters: [
                new DatasetParameter('date_begin', 'Du', DatasetParameter::TYPE_DATE),
                new DatasetParameter('date_end', 'Au', DatasetParameter::TYPE_DATE),
                new DatasetParameter('is_bot', 'Robots', DatasetParameter::TYPE_BOOLEAN),
                new DatasetParameter('country_code', 'Code pays'),
                new DatasetParameter('path', 'Chemin exact'),
            ],
            requiredPermission: 'plg_tracking__VIEW',
        );
    }

    private static function sessions(): DatasetDefinition
    {
        return new DatasetDefinition(
            id: 'sessions',
            label: 'Sessions',
            description: 'Sessions de mesure avec score, source, appareil et pays.',
            sql: <<<'SQL'
                SELECT
                    s.space_id,
                    s.id AS session_id,
                    s.started_at,
                    s.started_date,
                    s.last_seen_at,
                    s.page_count,
                    s.duration_sec,
                    s.score,
                    s.is_bot,
                    s.bot_type,
                    s.bot_group,
                    s.browser,
                    s.os,
                    s.device_type,
                    s.device_brand,
                    s.user_status,
                    s.has_been_logged,
                    s.country_code,
                    s.country_name,
                    s.region,
                    s.city,
                    s.latitude,
                    s.longitude,
                    s.browser_language,
                    s.screen_width,
                    s.screen_height,
                    s.traffic_source,
                    s.social_network,
                    s.search_engine,
                    s.utm_source,
                    s.utm_medium,
                    s.utm_campaign,
                    s.referrer_host
                FROM tracking_sessions s
                WHERE s.space_id = {{space_id}}
                    [[ AND s.started_at >= {{date_begin}} ]]
                    [[ AND s.started_at < DATE_ADD({{date_end}}, INTERVAL 1 DAY) ]]
                    [[ AND s.is_bot = {{is_bot}} ]]
                    [[ AND s.traffic_source = {{traffic_source}} ]]
                    [[ AND s.score >= {{score}} ]]
                SQL,
            columns: [
                new DatasetColumn('space_id', 'Space', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('session_id', 'Session', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('started_at', 'Début', DatasetColumn::TYPE_DATETIME),
                new DatasetColumn('started_date', 'Jour de début', DatasetColumn::TYPE_DATE),
                new DatasetColumn('last_seen_at', 'Dernière activité', DatasetColumn::TYPE_DATETIME),
                new DatasetColumn('page_count', 'Pages vues', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('duration_sec', 'Durée', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('score', 'Score', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('is_bot', 'Robot', DatasetColumn::TYPE_BOOLEAN),
                new DatasetColumn('bot_type', 'Type de robot', DatasetColumn::TYPE_STRING),
                new DatasetColumn('bot_group', 'Groupe de robot', DatasetColumn::TYPE_STRING),
                new DatasetColumn('browser', 'Navigateur', DatasetColumn::TYPE_STRING),
                new DatasetColumn('os', 'Système', DatasetColumn::TYPE_STRING),
                new DatasetColumn('device_type', 'Appareil', DatasetColumn::TYPE_STRING),
                new DatasetColumn('device_brand', 'Marque', DatasetColumn::TYPE_STRING),
                new DatasetColumn('user_status', 'Statut du compte', DatasetColumn::TYPE_STRING),
                new DatasetColumn('has_been_logged', 'Compte connecté', DatasetColumn::TYPE_BOOLEAN),
                new DatasetColumn('country_code', 'Code pays', DatasetColumn::TYPE_STRING),
                new DatasetColumn('country_name', 'Pays', DatasetColumn::TYPE_STRING),
                new DatasetColumn('region', 'Région', DatasetColumn::TYPE_STRING),
                new DatasetColumn('city', 'Ville', DatasetColumn::TYPE_STRING),
                new DatasetColumn('latitude', 'Latitude', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('longitude', 'Longitude', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('browser_language', 'Langue du navigateur', DatasetColumn::TYPE_STRING),
                new DatasetColumn('screen_width', 'Largeur d’écran', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('screen_height', 'Hauteur d’écran', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('traffic_source', 'Source', DatasetColumn::TYPE_STRING),
                new DatasetColumn('social_network', 'Réseau social', DatasetColumn::TYPE_STRING),
                new DatasetColumn('search_engine', 'Moteur', DatasetColumn::TYPE_STRING),
                new DatasetColumn('utm_source', 'UTM source', DatasetColumn::TYPE_STRING),
                new DatasetColumn('utm_medium', 'UTM medium', DatasetColumn::TYPE_STRING),
                new DatasetColumn('utm_campaign', 'UTM campagne', DatasetColumn::TYPE_STRING),
                new DatasetColumn('referrer_host', 'Référent', DatasetColumn::TYPE_STRING),
            ],
            parameters: [
                new DatasetParameter('date_begin', 'Du', DatasetParameter::TYPE_DATE),
                new DatasetParameter('date_end', 'Au', DatasetParameter::TYPE_DATE),
                new DatasetParameter('is_bot', 'Robots', DatasetParameter::TYPE_BOOLEAN),
                new DatasetParameter(
                    'traffic_source',
                    'Source de trafic',
                    DatasetParameter::TYPE_SELECT,
                    choices: [
                        ['value' => 'direct', 'label' => 'Direct'],
                        ['value' => 'organic', 'label' => 'Recherche naturelle'],
                        ['value' => 'social', 'label' => 'Réseaux sociaux'],
                        ['value' => 'paid', 'label' => 'Payant'],
                        ['value' => 'email', 'label' => 'E-mail'],
                        ['value' => 'referral', 'label' => 'Référent'],
                        ['value' => 'internal', 'label' => 'Interne'],
                        ['value' => 'unknown', 'label' => 'Inconnu'],
                    ],
                ),
                new DatasetParameter('score', 'Score minimum', DatasetParameter::TYPE_NUMBER),
            ],
            requiredPermission: 'plg_tracking__VIEW',
        );
    }

    private static function events(): DatasetDefinition
    {
        return new DatasetDefinition(
            id: 'events',
            label: 'Événements',
            description: 'Clics, téléchargements et lectures vidéo avec session et pays.',
            sql: <<<'SQL'
                SELECT
                    e.space_id,
                    e.id AS event_id,
                    e.session_id,
                    e.occurred_at,
                    e.occurred_date,
                    e.event_type,
                    e.event_label,
                    e.event_value,
                    e.path,
                    s.is_bot,
                    s.device_type,
                    s.country_code,
                    s.country_name,
                    s.traffic_source
                FROM tracking_events e
                INNER JOIN tracking_sessions s ON s.id = e.session_id AND s.space_id = e.space_id
                WHERE e.space_id = {{space_id}}
                    [[ AND e.occurred_at >= {{date_begin}} ]]
                    [[ AND e.occurred_at < DATE_ADD({{date_end}}, INTERVAL 1 DAY) ]]
                    [[ AND e.event_type = {{event_type}} ]]
                    [[ AND s.is_bot = {{is_bot}} ]]
                SQL,
            columns: [
                new DatasetColumn('space_id', 'Space', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('event_id', 'Événement', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('session_id', 'Session', DatasetColumn::TYPE_NUMBER),
                new DatasetColumn('occurred_at', 'Survenu le', DatasetColumn::TYPE_DATETIME),
                new DatasetColumn('occurred_date', 'Jour', DatasetColumn::TYPE_DATE),
                new DatasetColumn('event_type', 'Type', DatasetColumn::TYPE_STRING),
                new DatasetColumn('event_label', 'Libellé', DatasetColumn::TYPE_STRING),
                new DatasetColumn('event_value', 'Valeur', DatasetColumn::TYPE_STRING),
                new DatasetColumn('path', 'Chemin', DatasetColumn::TYPE_STRING),
                new DatasetColumn('is_bot', 'Robot', DatasetColumn::TYPE_BOOLEAN),
                new DatasetColumn('device_type', 'Appareil', DatasetColumn::TYPE_STRING),
                new DatasetColumn('country_code', 'Code pays', DatasetColumn::TYPE_STRING),
                new DatasetColumn('country_name', 'Pays', DatasetColumn::TYPE_STRING),
                new DatasetColumn('traffic_source', 'Source', DatasetColumn::TYPE_STRING),
            ],
            parameters: [
                new DatasetParameter('date_begin', 'Du', DatasetParameter::TYPE_DATE),
                new DatasetParameter('date_end', 'Au', DatasetParameter::TYPE_DATE),
                new DatasetParameter(
                    'event_type',
                    'Type d’événement',
                    DatasetParameter::TYPE_SELECT,
                    choices: [
                        ['value' => 'click', 'label' => 'Clic'],
                        ['value' => 'download', 'label' => 'Téléchargement'],
                        ['value' => 'video', 'label' => 'Vidéo'],
                    ],
                ),
                new DatasetParameter('is_bot', 'Robots', DatasetParameter::TYPE_BOOLEAN),
            ],
            requiredPermission: 'plg_tracking__VIEW',
        );
    }
}
