# Suivi d’audience (`plg_tracking`)

Ce guide décrit le contrat du code livré pour l’extension Core **Suivi
d’audience**. La conception, les décisions et les lots restants sont dans le
[chantier Suivi d’audience](IA/ArchivedWorks/TRACKING.md). Les datasets destinés
à la future extension de visualisation ne sont pas encore livrés : leur
définition est volontairement séparée de ce contrat.

## Périmètre

`plg_tracking` collecte les pages vues et les événements d’une page publique,
calcule un score de pertinence et maintient le fichier local GeoLite2. Il ne
fournit **aucun écran de visualisation** : ni tableau de bord, ni graphiques,
ni filtres. La configuration utilise le formulaire déclaratif des extensions et
la vue `tracking/config` pour le panneau MaxMind. Les datasets d’audience sont
exposés à l’extension [Dataviz](DATAVIZ.md), qui porte les écrans.

L’extension est chargée par défaut. La collecte reste **désactivée dans chaque
Space** jusqu’à l’activation du réglage `enabled`. Une erreur de collecte ou de
beacon ne doit jamais bloquer une page publique.

## Activation et migrations

- Identifiant : `plg_tracking`, dossier
  `src/releases/vdev/core_extensions/Tracking`, namespace
  `YTassy\Tycms\CoreExts\Tracking`.
- Clé d’activation :
  `Configuration.core_extensions_enabled['plg_tracking']`, `true` par défaut.
- Migration `1.0.0` : `tracking_sessions`, `tracking_pageviews`,
  `tracking_events`, permission `plg_tracking__VIEW` accordée à ROOT.
- Migration `1.0.1` : ajout de `beacon_count` et `beacon_window_start` à
  `tracking_sessions` pour la limite globale des beacons.
- Une collecte ne peut pas être activée avant la migration : le formulaire
  refuse l’enregistrement si les tables manquent.
- La permission `plg_tracking__VIEW` est réservée aux futurs datasets ; aucun
  écran de visualisation ne l’utilise encore.

## Modèle de données

Aucune table n’est partitionnée. Le périmètre est `space_id`, avec des clés
étrangères et une suppression en cascade. Les tables sont décrites dans le
chantier ; les points utiles au code sont les suivants.

### `tracking_sessions`

Une ligne par session de mesure.

- identité : `id`, `space_id`, `visitor_id` (32 hex), `session_key` (64 hex,
  unique) ;
- temps : `started_at`, `started_date` générée, `last_seen_at`, `page_count`,
  `duration_sec`, compteur de beacons `beacon_count` et `beacon_window_start` ;
- qualité : `score` (0–100), `score_details` JSON ;
- robot : `is_bot`, `bot_name`, `bot_type`, `bot_group` ;
- client : navigateur, OS, appareil, langue, écran ;
- compte : `user_status`, `has_been_logged`, `user_id` facultatif ;
- réseau : `ip` anonymisée ou complète selon le réglage, pays/région/ville et
  coordonnées ;
- acquisition : source, réseau social, moteur, UTM, `referrer_host`,
  `fbclid`/`gclid` selon les options.

Le `session_key` est une capacité : il n’est jamais exposé par un dataset ou
par une route de lecture. Seul le tag de la page suivie le contient.

### `tracking_pageviews`

Une ligne par page vue : `session_id`, `page_index`, `visited_at`,
`visited_date` générée, `route_name`, `path`, `language`, `time_on_page_sec`,
`scroll_max_pct`. Les FK suivent la session et le Space.

### `tracking_events`

Une ligne par clic, téléchargement ou lecture vidéo : `session_id`,
`pageview_id` facultatif, `occurred_at`, `occurred_date` générée,
`event_type`, `event_label`, `event_value`, `path`. Le temps et le scroll ne
créent pas de ligne d’événement : ils alimentent la page et la session.

## Collecte serveur

`Plugin::onAfterResolveRoute()` appelle `TrackingCollector::collect()`. Le
collecteur s’arrête sans écrire dans les cas suivants :

- route API, administration (`/administrator`) ou technique (`/tracking`) ;
- méthode autre que GET/POST ;
- requête dont le navigateur n’attend pas de HTML ;
- chemin de `ignore_paths` (préfixes, sans joker) ;
- `DNT: 1` si `respect_dnt` est actif ;
- `Sec-GPC: 1` si `respect_gpc` est actif ;
- cookie `ty_tracking_optout=1` (toujours respecté) ;
- robot si `store_bots` est faux.

`js_events_enabled` ne bloque pas la page vue : il ne fait qu’omettre le
tag et le beacon.

### Session

La session de mesure est portée par la session CMS :
`plg_tracking.session_id`, `session_key`, `space_id`, `page_count`,
`visitor_id` sans cookie, `has_been_logged`. Elle est recréée si le Space change
ou si `last_seen_at` date de plus de 30 minutes. La ligne existante est relue,
`page_count` est incrémenté et le score est recalculé dans la même écriture.

### Visiteur

- Cookie `ty_vid_<spaceId>`, 32 hex, `HttpOnly`, `SameSite=Lax`, `Secure` si
  HTTPS, environ 390 jours.
- Option `visitor_cookie_enabled`, désactivée par défaut. Sans cookie, un
  identifiant aléatoire reste dans la session CMS : un visiteur est alors
  confondu avec la session.
- Aucune empreinte IP/User-Agent.

### IP, proxy et géolocalisation

`ip_source` détermine l’IP utilisée pour le lookup et le stockage :

| Valeur | Comportement |
| --- | --- |
| `remote` (défaut) | `REMOTE_ADDR` seul. |
| `cloudflare` | `CF-Connecting-IP` s’il est valide, sinon `REMOTE_ADDR`. À réserver à un site réellement derrière Cloudflare. |
| `x_forwarded_for` | `X-Forwarded-For` uniquement si `REMOTE_ADDR` figure dans `trusted_proxies`. La chaîne est lue de droite à gauche, les proxys connus sont sautés. |

`trusted_proxies` accepte des IP et des CIDR IPv4/IPv6, une valeur par ligne.
Le préfixe `0` est refusé. Le lookup GeoLite2 utilise l’IP brute ; seule la
valeur anonymisée est écrite. `anonymize_ip` remet à zéro le dernier octet
IPv4 et les 80 derniers bits IPv6. Sans fichier `.mmdb`, la session est
conservée sans pays.

### Sources et robots

`TrafficSource` classe `direct`, `organic`, `social`, `paid`, `email`,
`referral`, `internal` ou `unknown`. Le référent est réduit à son hôte, comparé
de façon exacte ou par sous-domaine. `UserAgentParser` fournit le navigateur,
l’OS, l’appareil et les groupes de robots `ai`, `search`, `social`, `seo`,
`archive` ou `other`.

## Score de pertinence

Le score est calculé par `Scoring\ScoreCalculator` en PHP, borné entre 0 et 100.
Plus bas signifie plus suspect. Ce n’est **pas** un contrôle de sécurité et il
ne doit jamais autoriser ou refuser une requête.

Il est recalculé à la création de la session, à chaque page vue, et à chaque
beacon de temps. La formule est :

```text
score = score_base
      + bonus durée + bonus pages (deux paliers)
      + points source + points pays
      - pénalité page unique courte ou sans temps
      - pénalité sans référent
      - règles de rafale anti-robot
      + points des règles conditionnelles
      → borné 0..100
```

Les robots reçoivent `score_bot` et ne passent pas par les autres règles. Les
règles de rafale techniques sont fixes : plus de 3 pages en 10 s, plus de
9 pages en 15 s, plus de 9 pages en 2 s/page, plus de 200 pages en 15 s/page,
plus de 400 pages en 60 s/page, plus de 200 pages avec un temps mesuré
inférieur à 5 s/page.

Les règles conditionnelles JSON sont limitées à 50. Champs :
`country_code`, `page_count`, `duration_sec`, `elapsed_sec`,
`traffic_source`, `referrer_host`, `is_bot`, `device_type`, `bot_group`.
Opérateurs : `eq`, `neq`, `in`, `not_in`, `gt`, `gte`, `lt`, `lte`, `empty`,
`not_empty`. Chaque règle contient `if`, `points` (-100 à 100) et un `label`
facultatif. Aucun SQL libre n’est accepté.

`score_details` conserve la contribution de chaque composant. `score` et
`score_details` sont recalculés à chaque activité ; les anciennes sessions
gardent leur score jusqu’à leur prochaine activité ou leur purge.

## Rétention

`onCronHour()` exécute `TrackingRetention::run()` :

1. vérifie la présence des trois tables ; sinon, le traitement est ignoré ;
2. lit la configuration de chaque Space dans `config` ;
3. applique la purge par score (`score_purge_below` > 0), puis la purge des
   robots (`bot_retention_days` > 0), puis la rétention principale
   (`retention_days` > 0) ;
4. supprime par lots de 1 000, au plus 10 lots par règle et par Space ;
5. laisse les FK supprimer pages et événements ;
6. journalise `TRACKING_RETENTION_PURGE` avec le Space et les compteurs.

Une configuration de Space illisible ou invalide est ignorée avec
`TRACKING_CONFIG_INVALID` : aucune purge avec des valeurs de repli.

## Tag de page et script client

Le tag est fourni par `Plugin::corePageScriptTags()` à travers le contrat Core
[`IPageScriptProvider`](EXTENSIONS.md#scripts-globaux-de-page). MainTemplate
parcourt les extensions chargées et insère les balises avant `</body>` ; la
template ne connaît pas `plg_tracking`.

Conditions d’émission : page publique réellement suivie, collecte active,
`js_events_enabled` actif, page non robot, pas d’opt-out. Le tag est :

```html
<script src="/assets_core_vdev/plg_tracking/client.js?v=dev-<mtime>"
        data-endpoint="/tracking/api/event"
        data-session="<clé 64 hex>"
        data-page="<id>"
        data-scroll="25,50,75,100"
        data-downloads="1"
        data-outbound="0"
        data-video="0"
        data-respect-dnt="1"
        data-respect-gpc="1"
        defer></script>
```

Le script est un **asset Core statique**, pas une route PHP. En production,
`ASSETS_CORE_PATH` vaut `/assets_core_v<version>` ; le build inclut
`plg_tracking/client.js` et vérifie sa présence dans le ZIP. La clé `v` contient
la version et la date du fichier pour éviter un ancien script en DEV.

Le script client :

- ne fait rien sans clé de session ou identifiant de page ;
- respecte DNT/GPC selon les attributs `data-respect-*` ;
- envoie l’écran une fois par session de navigation ;
- envoie chaque seuil de scroll atteint, une fois par page ;
- envoie le temps visible cumulé sur `visibilitychange` et `pagehide` ;
- envoie les clics `data-track-cta`, les téléchargements et, si activé, les
  liens sortants ;
- écoute la lecture vidéo Bunny uniquement depuis
  `https://iframe.mediadelivery.net` et l’iframe émettrice, y compris plusieurs
  vidéos sur une même page.

## Endpoint de beacon

`POST /tracking/api/event`, déclaré sans CSRF. Le corps JSON est limité à 4 Ko.
La capacité est la clé de session ; la page doit appartenir à cette session.

Champs acceptés : `session`, `page`, `type`, `value`, `scroll`, `w`, `h`,
`label`. Types : `screen`, `time`, `scroll`, `click`, `download`, `video`.

Le récepteur :

- vérifie l’origine lorsqu’elle est fournie ; une origine étrangère renvoie
  204 ;
- refuse les sessions inconnues, les robots et les configurations désactivées ;
- borne `time` à 86400 s et `scroll` à 100 ;
- met à jour l’écran si la session n’en a pas ;
- met à jour le temps de page et le scroll au maximum connu ;
- ajoute à la durée de session uniquement le delta de temps, ce qui rend un
  beacon rejoué sans effet ;
- met à jour `last_seen_at` à chaque beacon autorisé ;
- recalcule le score avec la nouvelle durée ;
- limite tous les beacons à 240 par minute et par session ;
- insère un `tracking_events` pour un clic, un téléchargement ou une vidéo,
  limité à 120 événements par minute et par session ;
- renvoie 204 pour un événement inconnu ou une session inconnue, sans révéler
  d’information.

Les erreurs de base de données remontent au runner ; le script client ignore
les échecs. Le temps et le scroll ne créent pas de ligne d’événement.

## MaxMind

- fichier : `APP_ROOT . '/var/geoip/GeoLite2-City.mmdb'`, hors racine HTTP ;
- état : `var/geoip/state.json` ;
- compte et clé dans la configuration du Space racine, clé chiffrée avec
  `CryptHelper` et l’usage `tracking:maxmind:license:v1` ;
- compte et clé ne servent qu’au **téléchargement** ; le fichier déjà présent
  est lu sans identifiants ;
- bouton ROOT dans la section **GeoLite2 (MaxMind)** de la vue de
  configuration, via `POST administrator/api/tracking/maxmind/update` ;
- `GET administrator/api/tracking/maxmind/status` expose l’état sans la clé ;
- `onCronHour()` télécharge si `maxmind_auto_update` est actif, que le fichier
  est absent ou plus vieux que l’intervalle, et qu’aucun échec récent ne
  demande d’attendre 24 h ;
- le téléchargement est HTTPS, borné, vérifie l’adresse finale et l’archive
  (chemins, liens, taille, unique `.mmdb`, marqueur MaxMind) avant un
  remplacement atomique.

`GeoIp\GeoIpLookup` ouvre le fichier une fois par requête et remplit les champs
selon `geo_detail` (`country`, `region`, `city`). Un fichier absent, une IP
introuvable ou une base corrompue produisent une session sans pays, sans log à
chaque page.

## Non-suivi

Le composant de page `tracking.optout` (« Bouton de non-suivi ») est enregistré
par le plugin. Il rend un lien vers `GET /tracking/optout` et, si le cookie de
refus est déjà posé, un formulaire `POST /tracking/optin` protégé par le CSRF
de session.

- `GET /tracking/optout` pose `ty_tracking_optout=1` (HttpOnly,
  `SameSite=Lax`, environ 390 jours) et supprime les cookies `ty_vid_*` du
  domaine.
- `POST /tracking/optin` retire le cookie après vérification du CSRF.
- Les redirections sont limitées à des chemins internes, sans schéma, hôte,
  `//`, `..` ni caractère de contrôle.
- Le cookie d’opt-out est toujours prioritaire sur les options DNT/GPC.
- Les routes sont sous `/tracking`, donc ignorées par le collecteur.

## Confidentialité et options

| Réglage | Défaut | Effet |
| --- | --- | --- |
| `visitor_cookie_enabled` | `false` | Cookie visiteur de 13 mois ; sans lui, identité par session CMS. |
| `anonymize_ip` | `true` | Tronque IPv4/IPv6 avant stockage. |
| `respect_dnt` | `true` | Ignore les requêtes `DNT: 1` et retire le tag. |
| `respect_gpc` | `true` | Ignore `Sec-GPC: 1` et retire le tag. Brave l’envoie par défaut. |
| `store_user_id` | `false` | Conserve l’identifiant du compte connecté. |
| `store_social_ids` | `false` | Conserve `fbclid`/`gclid`. |
| `geo_enabled` | `true` | Active le lookup si le fichier est présent. |
| `geo_detail` | `country` | Niveau géographique stocké. |

Désactiver DNT ou GPC est un choix explicite : le formulaire le rappelle et le
cookie d’opt-out reste toujours respecté. Aucun gestionnaire de consentement
n’est fourni ; le cookie visiteur optionnel doit être accompagné d’une mention
de confidentialité adaptée.

Le suivi ne stocke ni User-Agent brut, ni URL complète, ni query string brute,
ni contenu de formulaire. Le référent est réduit à son hôte, les UTM sont
bornés, et `session_key`/`ip`/`user_id` ne doivent pas apparaître dans les
futurs datasets.

## Formulaires de configuration

Le formulaire `plugin.tracking.config` est rendu par l’écran générique. Sections :

- **Général** : activation, rétention, robots, chemins ignorés ;
- **Confidentialité** : cookie visiteur, anonymisation, DNT, GPC, source IP,
  proxys de confiance, identifiant de compte, géolocalisation ;
- **Événements navigateur** : activation, seuils de scroll, téléchargements,
  liens sortants, vidéo Bunny ;
- **Score de pertinence** : poids, seuils, cartes, règles JSON, purge ;
- **GeoLite2 (MaxMind)** : compte, clé, mise à jour automatique et intervalle,
  réservés à ROOT sur le Space racine.

La vue `tracking/config` ajoute le panneau de statut et le bouton de mise à
jour MaxMind dans le pied de la section, via le slot `section-footer`. Elle ne
contient aucune visualisation de données.

## Datasets et visualisation

Trois datasets sont exposés à `plg_dataviz` :

- `plg_tracking.pageviews` : pages vues, session, appareil, source et pays ;
- `plg_tracking.sessions` : sessions, score, source, appareil et pays ;
- `plg_tracking.events` : clics, téléchargements et vidéos avec session.

Le contrat `IDatasetProvider`, le registre et le moteur en lecture seule sont
décrits dans [Dataviz](DATAVIZ.md). Les datasets sont en mode `detail` et
`spaceScoped` : le moteur impose `space_id`. Les colonnes `session_key`, `ip`,
`user_id` et `visitor_id` ne sont jamais exposées ; la permission
`plg_tracking__VIEW` est vérifiée avant chaque exécution.

Les écrans de graphiques et de tableaux de bord appartiennent à Dataviz, pas à
ce guide. L’agrégation inter-Spaces reste du ressort d’un dataset SQL explicite
et de la permission `plg_dataviz__SQL`, réservée à ROOT.

## Limites connues

- Si le visiteur bloque JavaScript, `duration_sec` reste à 0 et une page unique
  est pénalisée par le score ; c’est attendu.
- Tous les beacons sont limités à 240 par minute et par session ; la limite
  de 120 événements stockés reste séparée. Sans la migration `1.0.1`, le
  beacon fonctionne sans plafond global mais met quand même à jour
  `last_seen_at`.
- Le bouton MaxMind est synchrone ; un hébergeur qui coupe la requête laisse le
  CRON reprendre, avec un délai de 24 h après échec.
- Le score n’est pas recalculé globalement après un changement de
  configuration.
- Les dates sont en UTC ; Dataviz choisira le regroupement par jour.
- L’ancien mapping de champs `custom_*` par paramètres GET n’est pas repris.
- Une template qui n’appelle pas `pageScriptTags()` ne reçoit pas le tag
  global ; MainTemplate est la référence.
- Les agrégations inter-Spaces appartiennent à la couche de visualisation, via
  un dataset SQL explicitement autorisé.

## Vérifications

```bash
php src/releases/vdev/vendor/bin/phpunit \
  --configuration src/releases/vdev/phpunit.xml --testsuite unit

./docker/dev/php.sh releases/vdev/vendor/bin/phpunit \
  --configuration releases/vdev/phpunit.xml --testsuite integration
```

Contrôles ciblés utiles :

- `node --check src/public/assets_core_vdev/plg_tracking/client.js` ;
- `GET /assets_core_vdev/plg_tracking/client.js` doit répondre 200 en DEV ;
- avec `Sec-GPC: 1`, aucune session ni tag si `respect_gpc` est actif ;
- avec `respect_gpc=false`, le tag contient `data-respect-gpc="0"` ;
- deux temps et un clic doivent laisser `beacon_count = 3` sur la session ;
- le bouton MaxMind ROOT et le statut ne doivent jamais renvoyer la clé ;
- une page publique suivie contient le tag, une page d’administration non.

## Fichiers de référence

- `src/releases/vdev/core_extensions/Tracking/` : extension ;
- `src/releases/vdev/core_extensions/Core/ExtensionApi/V1/Page/IPageScriptProvider.php` :
  contrat du tag global ;
- `src/releases/vdev/core_extensions/MainTemplate/Template.php` et `base.php` :
  insertion des tags ;
- `src/public/assets_core_vdev/plg_tracking/client.js` : script client ;
- `Docs/EXTENSIONS.md#scripts-globaux-de-page` : contrat `IPageScriptProvider` ;
- `Docs/IA/ArchivedWorks/TRACKING.md` : conception, décisions et lots restants.
