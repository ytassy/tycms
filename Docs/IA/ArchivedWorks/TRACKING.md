# Chantier Suivi d’audience — `plg_tracking`

> **Document archivé.** Le chantier est terminé. Ce document conserve les
> décisions et les lots livrés ; les contrats actifs sont dans les guides et les
> limites restantes dans [Travaux restants](../TRAVAUX_RESTANTS.md).

## Statut et mode d’emploi

Ce document fixe la conception de l’extension Core `plg_tracking`. Il sert de
contrat d’implémentation et de repère pour ses lots : collecte serveur, score,
GeoLite2, événements navigateur et futurs datasets. Le contrat d’usage du code
livré est dans le [guide technique](../../TRACKING.md).

Le socle livré couvre l’extension, la migration des trois tables, la permission
de lecture, le formulaire de configuration par Space, la collecte des pages
vues, le score paramétrable, la purge horaire, le cookie visiteur optionnel, le
composant de page de non-suivi, la mise à jour du fichier GeoLite2 depuis les
paramètres ou le CRON, sa lecture locale, la résolution de l’IP client
(`remote`, Cloudflare ou X-Forwarded-For avec proxys de confiance), le tag de
page fourni par `IPageScriptProvider` et le beacon des événements navigateur.

Ne pas transformer ce document en journal de livraison : Git conserve
l’historique. Mettre à jour les décisions, les limites et les lots restants
lorsqu’un contrat change.

Consignes de reprise : lire `AGENTS.md`, `Docs/ARCHITECTURE.md`,
`Docs/FRONTEND.md`, `Docs/PAGE_COMPONENTS.md`, ce document, puis vérifier les
méthodes réellement disponibles dans le code. Les chemins `Core/…` sont
relatifs à `src/releases/vdev/core_extensions/`.

---

## 1. Objectif et périmètre

### 1.1 Objectif

Mesurer l’audience des sites TyCMS sans service externe et sans dépendre d’une
interface de visualisation propre à l’extension :

- enregistrer les sessions et les pages vues publiques ;
- distinguer les visites utiles des rebonds et du trafic automatisé ;
- conserver les sources, les campagnes, les appareils et les pays ;
- fournir des datasets propres à une future extension de visualisation
  générique ;
- laisser le visiteur refuser la mesure ;
- maintenir localement le fichier MaxMind GeoLite2.

Le suivi ne doit jamais bloquer ni modifier une réponse publique. Une erreur de
stockage est journalisée puis ignorée.

### 1.2 Ce que l’extension ne fait pas

- Pas de tableau de bord, de graphiques, de filtres de visualisation ni de
  route HTML d’administration. La future extension de visualisation possède
  cette couche.
- Pas de définition de Dataset dans ce lot : elle est reportée. Les tables et
  le score sont stabilisés pour que la future couche puisse s’y brancher.
- Pas de contournement du cookie de refus. DNT et Global Privacy Control sont
  respectés par défaut avant toute écriture ; deux options par Space permettent
  de les ignorer explicitement, sans jamais désactiver le cookie de refus.
- Pas de géolocalisation SQL : MaxMind est utilisé uniquement par fichier
  `.mmdb`.
- Pas de redirection `/ciN` ni de suivi des en-têtes/meta de statut utilisateur
  de l’ancien plugin : ces fonctions ne relèvent pas de la mesure d’audience.

### 1.3 Décisions actées

| Sujet | Décision |
| --- | --- |
| Nom | `plg_tracking`, dossier `Tracking`, namespace `YTassy\Tycms\CoreExts\Tracking`, libellé « Suivi d’audience ». |
| Chargement | Extension Core chargée par défaut, collecte désactivée dans chaque Space. |
| Périmètre | `space_id` réel, jamais un segment numérique choisi à la main. |
| Partitions | Aucune. Index `(space_id, date)` et clés étrangères. |
| Visiteur | Cookie first-party de 13 mois, optionnel et désactivé par défaut. Sans cookie, identifiant aléatoire par session CMS. |
| Robots | Stockage configurable, activé par défaut pour conserver le trafic IA/SEO ; `is_bot`, `bot_group`. |
| Score | 0–100, plus bas = plus suspect, base + bonus + pénalités + règles JSON optionnelles. |
| Rétention | Purge horaire par Space, par lots, cascade SQL. |
| Geo | Fichier `var/geoip/GeoLite2-City.mmdb`, compte et clé dans la configuration du Space racine, clé chiffrée. Lecture locale pays/région/ville/coordonnées selon `geo_detail`. |
| IP client | `ip_source` : `remote` par défaut, `cloudflare` (`CF-Connecting-IP`) ou `x_forwarded_for` avec une liste de proxys de confiance. Le préfixe 0 est refusé. |
| Signaux de refus | DNT et Global Privacy Control sont respectés par défaut. Deux options par Space permettent de les ignorer ; le cookie d’opt-out reste toujours prioritaire. |
| Événements navigateur | Tag fourni par `V1\Page\IPageScriptProvider` et injecté par MainTemplate ; asset Core `ASSETS_CORE_PATH . '/plg_tracking/client.js'` ; endpoint `/tracking/api/event` sans CSRF, avec clé de session, page, origine, bornes et limite de débit. |
| UI | Aucune visualisation. Seule la vue de configuration de l’extension est autorisée. |
| Datasets | Reportés à un lot séparé, après stabilisation du stockage. |
| Non-suivi | Composant de page serveur, routes techniques `optout`/`optin`, cookie HttpOnly. |

---

## 2. Modèle de données

### 2.1 `tracking_sessions`

Une ligne par session de mesure.

- `id`, `space_id`, `visitor_id` (32 hex), `session_key` (64 hex, unique).
- compteur de beacons : `beacon_count`, `beacon_window_start` (migration `1.0.1`).
- `started_at`, `started_date` (colonne générée), `last_seen_at`.
- `page_count`, `duration_sec`.
- `score` (0–100) et `score_details` JSON.
- `is_bot`, `bot_name`, `bot_type`, `bot_group`.
- Navigateur, version, OS, version, type et marque d’appareil.
- `user_status`, `has_been_logged`, `user_id` facultatif.
- `ip` anonymisée ou complète selon le réglage.
- `country_code`, `country_name`, `region`, `city`, `latitude`, `longitude`.
- Langue du navigateur, taille d’écran (remplie plus tard par le navigateur).
- Source, réseau social, moteur de recherche, UTM, `referrer_host`.
- `fbclid` et `gclid` uniquement si le réglage l’autorise.

Index : `(space_id, started_at)`, `(space_id, started_date)`,
`(space_id, is_bot, started_at)`, `(space_id, score, started_at)`,
`(space_id, visitor_id)`, `session_key` unique.

### 2.2 `tracking_pageviews`

Une ligne par page vue.

- `id`, `space_id`, `session_id`, `page_index`, `visited_at`, `visited_date`.
- `route_name`, `path`, `language`.
- `time_on_page_sec` et `scroll_max_pct` (remplis par le lot navigateur).

Index : `(space_id, visited_at)`, `(space_id, visited_date)`,
`(session_id, page_index)`, `(space_id, path(191))`.

### 2.3 `tracking_events`

Une ligne par événement navigateur du lot suivant : clic, téléchargement,
lecture vidéo.

- `id`, `space_id`, `session_id`, `pageview_id` nullable, `occurred_at`,
  `occurred_date`.
- `event_type`, `event_label`, `event_value`, `path`.

Index : `(space_id, occurred_at)`, `(space_id, occurred_date)`,
`(session_id, occurred_at)`, `(space_id, event_type, occurred_at)`.

### 2.4 Pourquoi aucune partition

L’ancien schéma partitionnait par `segment_id`. Les tables partitionnées InnoDB
ne peuvent pas porter de clés étrangères, ce qui obligeait à purger les pages et
les événements à la main, avec un risque d’orphelins. Le nombre de segments était
figé et une valeur absente des partitions faisait échouer l’insertion.

TyCMS utilise `space_id` et des index classiques. La purge supprime une session
et la cascade enlève ses pages et événements. Une partition par date pourra être
étudiée si un volume réel la justifie, sans changer le contrat applicatif.

---

## 3. Collecte serveur

### 3.1 Hook et conditions

`Plugin::onAfterResolveRoute()` appelle `TrackingCollector::collect()`. Le
collecteur ignore :

- les routes API ;
- `/administrator` et `/tracking` ;
- les méthodes autres que GET et POST ;
- les requêtes dont le navigateur n’attend pas de HTML ;
- les chemins de la liste `ignore_paths` ;
- les requêtes DNT ou `Sec-GPC: 1` lorsque l’option correspondante est active,
  ou portant le cookie `ty_tracking_optout` ;
- les robots si `store_bots` est faux.

### 3.2 Session

La session de mesure est portée par la session CMS :

`plg_tracking.session_id`, `session_key`, `space_id`, `page_count`,
`visitor_id` (sans cookie) et `has_been_logged`.

Une session est recréée si le Space change ou si la dernière activité date de
plus de 30 minutes. La ligne existante est relue, le compteur de pages est
incrémenté et le score est recalculé dans la même écriture.

### 3.3 Identité visiteur

- Cookie `ty_vid_<spaceId>`, 32 hex, `HttpOnly`, `SameSite=Lax`, `Secure` si
  HTTPS, 390 jours environ.
- Option désactivée par défaut. Sans cookie, un identifiant aléatoire est
  conservé dans la session CMS : le visiteur est alors confondu avec la session.
- Aucun repli sur une empreinte IP/User-Agent.

### 3.4 Données de requête

- `ip_source` détermine l’IP utilisée pour la géolocalisation :
  - `remote` (défaut) : `REMOTE_ADDR` seul, sûr ;
  - `cloudflare` : `CF-Connecting-IP`, à réserver à un site réellement derrière
    Cloudflare et dont l’origine est restreinte aux adresses Cloudflare ;
  - `x_forwarded_for` : `X-Forwarded-For` uniquement si `REMOTE_ADDR` figure
    dans `trusted_proxies`. La chaîne est lue de droite à gauche et les proxys
    connus sont sautés ; une adresse préfixée par le client ne suffit pas.
- L’IP complète sert au lookup géographique pendant la requête, puis seule la
  valeur anonymisée est écrite en base.
- Anonymisation par défaut : dernier octet IPv4 à zéro, 80 derniers bits IPv6 à
  zéro. L’IP complète n’est conservée que si le réglage la demande.
- Le référent est réduit à son hôte.
- L’URL complète et la query string brute ne sont pas stockées : seuls le
  chemin, la route et les paramètres de campagne reconnus le sont.
- Les UTM sont bornés à 100 caractères ; `fbclid`/`gclid` à 255 et uniquement
  avec l’option dédiée.
- L’identifiant de compte n’est stocké que si `store_user_id` est actif.

### 3.5 Sources

`TrafficSource` classe en `direct`, `organic`, `social`, `paid`, `email`,
`referral`, `internal` ou `unknown`. Il compare les hôtes de façon exacte ou par
sous-domaine, sans `str_contains` qui pourrait classer `evil-example.com` comme
interne. Les moteurs et réseaux connus sont reconnus par leur domaine.

### 3.6 Robots

`UserAgentParser` conserve les familles de l’ancien système : IA, recherche,
aperçu social, SEO, archive, autre. `bot_group` vaut `ai`, `search`, `social`,
`seo`, `archive` ou `other`. Les robots sont enregistrés si `store_bots` est
actif ; le score des robots est `score_bot`, indépendant des règles éditoriales.

---

### 3.7 Tag de page et beacon

Le tag est fourni par `plg_tracking` à travers le contrat Core
[`IPageScriptProvider`](../../EXTENSIONS.md#scripts-globaux-de-page) :
MainTemplate parcourt les extensions chargées et insère les balises avant
`</body>`. La template ne connaît donc pas `plg_tracking`.

Le tag est un script externe `ASSETS_CORE_PATH . '/plg_tracking/client.js'`,
sans inline, avec des attributs `data-*` échappés : clé de session, identifiant
de page, seuils de scroll, options téléchargements/liens sortants/vidéo. Le
fichier est un asset Core versionné, pas une route PHP. Il n’est émis que pour une
page publique réellement suivie, jamais pour un robot, une page ignorée ou un
visiteur en opt-out. Le script est mis en cache par le navigateur.

Le script client respecte DNT et Global Privacy Control selon les options du Space ; le cookie d’opt-out reste toujours prioritaire. Il envoie :

- l’écran une fois par session de navigation ;
- chaque seuil de scroll atteint, une fois par page ;
- le temps visible cumulé sur `visibilitychange` et `pagehide` ;
- les clics marqués `data-track-cta`, les téléchargements et, si activé, les
  liens sortants ;
- la lecture vidéo Bunny uniquement depuis l’origine et l’iframe attendues.

L’endpoint `POST /tracking/api/event` est public et sans CSRF. La capacité est
la clé de session aléatoire ; la page doit appartenir à cette session. Le
récepteur vérifie l’origine quand elle est fournie, borne le corps à 4 Ko, les
types, le temps et le scroll, puis :

- met à jour l’écran de la session s’il est encore vide ;
- met à jour le temps de page au maximum connu et le scroll maximum ;
- ajoute à la durée de session uniquement le delta de temps, ce qui rend un
  beacon rejoué sans effet ;
- recalcule le score avec la nouvelle durée ;
- limite tous les beacons à 240 par minute et par session ;
- insère un `tracking_events` pour un clic, un téléchargement ou une vidéo,
  limité à 120 événements par minute et par session.

Les réglages sont dans la section **Événements navigateur** : activation,
seuils de scroll, téléchargements, liens sortants et vidéo Bunny. Le temps et le
scroll ne créent pas de ligne d’événement : ils alimentent la page et la
session.

## 4. Score de pertinence

### 4.1 Principe

Le score est calculé en PHP par `Scoring\ScoreCalculator`, à partir de la
configuration normalisée et des signaux de session. Il est recalculé :

- à la création de la session ;
- à chaque page vue ;
- au beacon de temps du script navigateur.

Il est borné entre 0 et 100. Plus bas signifie plus suspect. Ce n’est pas un
contrôle de sécurité et il ne doit jamais autoriser ou refuser une requête.

### 4.2 Formule

```text
score = score_base
      + bonus de durée
      + bonus de pages (deux paliers)
      + points de la source
      + points du pays
      - pénalité page unique courte ou sans temps
      - pénalité sans référent
      - règles de rafale anti-robot
      + points des règles conditionnelles
```

Les robots reçoivent directement `score_bot`.

Les règles de rafale sont techniques et fixes dans ce lot :

- plus de 3 pages en moins de 10 s : -30 ;
- plus de 9 pages en moins de 15 s : -50 ;
- plus de 9 pages en moins de 2 s par page : -20 ;
- plus de 200 pages en moins de 15 s par page : -70 ;
- plus de 400 pages en moins de 60 s par page : -70 ;
- plus de 200 pages avec un temps mesuré inférieur à 5 s par page : -70.

### 4.3 Paramètres

Tous les poids et seuils courants sont dans le formulaire de configuration :
base, durée, pages, pénalités de page unique, absence de référent, score des
robots, cartes `source:points` et `pays:points`, et purge éventuelle par score.

Les règles conditionnelles sont un tableau JSON optionnel, limité à 50 règles.
Chaque règle contient `if`, `points` (-100 à 100) et un `label` facultatif.
Champs autorisés : `country_code`, `page_count`, `duration_sec`, `elapsed_sec`,
`traffic_source`, `referrer_host`, `is_bot`, `device_type`, `bot_group`.
Opérateurs : `eq`, `neq`, `in`, `not_in`, `gt`, `gte`, `lt`, `lte`, `empty`,
`not_empty`. Aucun SQL libre.

Exemple :

```json
[
  {
    "if": {
      "country_code": { "in": ["BE"] },
      "page_count": { "lte": 1 },
      "duration_sec": { "lt": 15 }
    },
    "points": -15,
    "label": "Belgique, rebond très court"
  }
]
```

### 4.4 Détail et purge

`score_details` conserve la contribution de chaque composant dans un JSON
technique. Il n’est pas destiné à être affiché tel quel.

`score_purge_below` vaut 0 par défaut. Une valeur différente de 0 supprime les
sessions dont le score est strictement inférieur, après
`score_purge_after_days`. Cette purge est destructive et volontairement
optionnelle : un score bas reste une hypothèse.

---

## 5. Rétention

`TrackingRetention::run()` est appelé par `onCronHour()`.

- Vérifie d’abord la présence de `tracking_sessions` ; une migration non jouée
  ne produit pas d’erreur horaire.
- Lit la configuration de chaque Space dans `config`.
- Applique, dans l’ordre : purge par score, purge des robots, purge principale.
- Supprime par lots de 1 000, au maximum 10 lots par règle et par Space.
- Laisse la cascade SQL supprimer pages et événements.
- Journalise `TRACKING_RETENTION_PURGE` avec le Space et les compteurs.
- Signale un retard dans le résultat du CRON ; le lot suivant reprend.

Une configuration illisible ou invalide est ignorée avec
`TRACKING_CONFIG_INVALID` : elle ne déclenche jamais une purge avec des valeurs
de repli dangereuses.

---

## 6. GeoLite2

### 6.1 Fichier et identifiants

- Fichier : `APP_ROOT . '/var/geoip/GeoLite2-City.mmdb'`, hors racine HTTP.
- État : `var/geoip/state.json`.
- Compte et clé dans la configuration du Space racine, clé chiffrée avec
  `CryptHelper` et l’usage `tracking:maxmind:license:v1`.
- La clé n’est jamais renvoyée à l’interface. Un champ vide conserve la valeur
  enregistrée.
- Le compte, la clé, l’intervalle et l’activation automatique sont réservés à
  ROOT sur le Space 1 ; les autres Spaces ne les voient pas.

### 6.2 Mise à jour

`MaxMind\MaxMindUpdater` :

1. prend un verrou `CriticalSection('tracking_maxmind_update')` non bloquant ;
2. télécharge en HTTPS avec authentification Basic, sans suivre autre chose
   que HTTPS, avec une limite de 250 Mio ;
3. vérifie que la connexion finale est publique et que le fichier est gzip ;
4. contrôle l’archive avant extraction : chemins relatifs, pas de `..`, pas de
   lien, 350 Mio décompressés maximum, un seul `.mmdb` ;
5. vérifie la taille et le marqueur MaxMind du fichier extrait ;
6. remplace le fichier par un `rename` atomique, avec sauvegarde courte ;
7. écrit l’état et journalise `TRACKING_MAXMIND_UPDATE_OK` ou
   `TRACKING_MAXMIND_UPDATE_FAILED`.

Déclencheurs :

- `onCronHour()`, si `maxmind_auto_update` est actif, que le fichier est absent
  ou plus vieux que l’intervalle, et qu’aucun échec récent ne demande d’attendre
  24 h ;
- bouton ROOT dans les paramètres de l’extension, via
  `POST administrator/api/tracking/maxmind/update`.

Le bouton enregistre d’abord le formulaire, puis lance la mise à jour. Une
requête interrompue par l’hébergeur laisse le CRON reprendre. Le fichier
téléchargé n’est jamais exécuté.

### 6.3 Lecture géographique

`GeoIp\GeoIpLookup` ouvre le fichier une seule fois par requête avec
`geoip2/geoip2`. Il remplit `country_code`/`country_name`, puis `region`, `city`,
`latitude`, `longitude` selon `geo_detail`. Le pays est transmis au calculateur
de score dès la création de la session ; les pages suivantes relisent le pays
stocké.

Le lookup utilise l’IP brute résolue par `ClientIpResolver`, jamais l’IP
déjà anonymisée. Un fichier absent, une IP introuvable ou une base corrompue
produisent une session sans pays, sans erreur visible et sans log à chaque
page. Le statut MaxMind de l’administration indique l’absence ou l’ancienneté
du fichier.

---

## 7. Non-suivi

Le composant de page `tracking.optout` (« Bouton de non-suivi ») est enregistré
par le plugin. Il rend :

- un texte d’accompagnement localisé ;
- un lien vers `GET /tracking/optout?redirect=<chemin interne>` ;
- si le cookie de refus est déjà posé, un état et un formulaire
  `POST /tracking/optin` protégé par le jeton CSRF de session.

Les routes :

- posent ou retirent `ty_tracking_optout` (HttpOnly, SameSite=Lax, 390 jours) ;
- refusent la réactivation sans jeton CSRF valide, car retirer un refus est
  une action de confidentialité ;
- suppriment les cookies `ty_vid_*` du domaine lors du refus ;
- ne suivent que des redirections internes, sans schéma, hôte, `//`, `..` ni
  caractère de contrôle ;
- sont sous `/tracking`, donc ignorées par le collecteur.

Le rendu public ne montre rien si le suivi est désactivé pour le Space. En
aperçu d’éditeur, le bouton est inerte.

---

## 8. Configuration

Le formulaire déclaratif `plugin.tracking.config` est rendu par l’écran
générique des extensions. Sections :

- **Général** : activation, rétention, robots, rétention des robots, chemins
  ignorés ;
- **Confidentialité** : cookie visiteur, anonymisation IP, respect de DNT et de
  Global Privacy Control, source de l’IP (`remote`, Cloudflare ou
  X-Forwarded-For), proxys de confiance, identifiant de compte,
  `fbclid`/`gclid`, géolocalisation et niveau de détail ;
- **Événements navigateur** : activation, seuils de scroll, téléchargements,
  liens sortants et vidéos Bunny ;
- **Score de pertinence** : tous les poids, seuils, cartes, règles JSON et purge
  par score ;
- **GeoLite2 (MaxMind)** : compte, clé, mise à jour automatique et intervalle.

La vue Vue `tracking/config` ajoute le panneau de statut et le bouton de mise à
jour. Elle est enregistrée par le bundle Core et ne contient aucune
visualisation de données.

---

## 9. Sécurité et confidentialité

- Aucune IP complète par défaut, aucun User-Agent brut, aucune URL complète,
  aucun contenu de formulaire.
- L’IP client ne vient d’un en-tête que dans un mode explicite : Cloudflare
  demande un site réellement derrière Cloudflare, et X-Forwarded-For exige une
  liste de proxys de confiance. Le préfixe 0 est refusé pour éviter de faire
  confiance à toutes les adresses.
- DNT, GPC et cookie de refus vérifiés avant toute écriture. DNT et GPC sont
  désactivables par Space, mais le cookie de refus reste toujours prioritaire.
- Cookie visiteur optionnel et documenté ; sans lui, aucune identité persistante
  supplémentaire.
- `session_key` généré par `random_bytes`. Il est exposé uniquement dans la
  page suivie, comme capacité du beacon ; l’endpoint vérifie que la page
  appartient à la session, contrôle l’origine et limite les événements.
- Le collecteur attrape ses erreurs et journalise un code stable, sans données
  personnelles.
- Le fichier MaxMind est hors racine HTTP ; la clé est chiffrée ; aucun secret
  n’est journalisé ni renvoyé.
- La mise à jour refuse les archives piégées, les liens, les remontées de
  dossier, les tailles excessives et les adresses internes.
- La purge ne touche qu’un Space à la fois.
- Les routes d’administration MaxMind sont réservées à ROOT et passent par le
  CSRF commun.

---

## 10. Lots et état

| Lot | Contenu | État |
| --- | --- | --- |
| 1. Socle | Extension, migration, permissions, configuration, activation. | Livré. |
| 2. Collecte serveur | Sessions, pages, UA/robots, sources, IP, chemins ignorés, score, rétention. | Livré. |
| 3. Configuration MaxMind | Panneau, statut, téléchargement, archive, cron, API ROOT. | Livré. |
| 4. Non-suivi | Composant de page, routes `optout`/`optin`. | Livré. |
| 5. Géolocalisation | `geoip2/geoip2`, `GeoIpLookup`, remplissage selon `geo_detail`, pays dans le score, résolution IP `remote`/Cloudflare/X-Forwarded-For avec proxys de confiance. | Livré. |
| 6. Événements navigateur | Tag via `IPageScriptProvider`, script client, scroll, temps, clics, téléchargements, vidéo, endpoint borné, recalcul du score. | Livré. |
| 7. Datasets | Contrat `IDatasetProvider`, registre, moteur lecture seule et datasets `pageviews`, `sessions`, `events` dans `plg_dataviz`. | Livré. |
| 8. Visualisation | Écrans, charts et dashboards dans `plg_dataviz`. | Chantier distinct. |

---

## 11. Limites et points ouverts

- **Datasets** : le format est défini par le [chantier Dataviz](DATAVIZ.md).
  `plg_tracking` expose trois datasets en mode détail ; le moteur impose
  `space_id`. Les écrans appartiennent à `plg_dataviz`.
- **Événements navigateur** : si le visiteur bloque le JavaScript, `duration_sec`
  reste 0 et une page unique est pénalisée par
  `score_single_page_zero_penalty`. C’est attendu ; le serveur ne peut pas
  mesurer un temps qu’il ne reçoit pas. Tous les beacons sont limités à
  240/min/session, en plus du plafond de 120 événements stockés ; le temps
  reste idempotent et borné.
- **Géolocalisation** : elle dépend du fichier `.mmdb` et du mode IP. Sans
  fichier, les colonnes restent nulles. En mode Cloudflare, l’origine doit être
  restreinte aux adresses Cloudflare ; en mode X-Forwarded-For, la liste des
  proxys de confiance doit contenir toute la chaîne, sinon le client retenu
  peut être un proxy intermédiaire.
- **Bouton MaxMind** : le téléchargement est synchrone. Un hébergeur qui coupe
  la requête à 30 ou 60 s peut interrompre l’opération ; le CRON reprend.
- **Règles de rafale** : elles sont fixes dans ce lot. Les exposer demandera un
  contrat de configuration et des tests dédiés.
- **Score historique** : après un changement de configuration, les anciennes
  sessions gardent leur ancien score jusqu’à leur prochaine activité ou leur
  purge. Aucun recalcul global n’est proposé.
- **Jour civil** : les dates sont stockées en UTC. Dataviz devra décider s’il
  regroupe par jour UTC ou par fuseau du Space.
- **Champs personnalisés** : l’ancien mapping de paramètres GET vers
  `custom_int_*`, `custom_vc_*` et `custom_t_*` n’est pas repris. Il pourra être
  ajouté par migration si un besoin de campagne est confirmé.
- **Consentement** : le cookie visiteur est désactivé par défaut, mais son
  activation reste à accompagner d’une mention de confidentialité adaptée au
  site. Aucun gestionnaire de consentement n’est fourni.
- **Multispace** : les données sont séparées par `space_id`. Aucune agrégation
  inter-Spaces n’est prévue dans `plg_tracking` ; elle appartiendra à la couche
  de visualisation.

---

## 12. Vérifications

- `php -l` sur tous les fichiers de l’extension.
- Tests du tag de page, de l’asset client et du beacon : temps cumulé sans
  double comptage, scroll, clic, origine étrangère, clé inconnue, type inconnu,
  GPC respecté par défaut, GPC désactivable par Space et compteur global de
  beacons.
- Tests unitaires du parseur d’UA, de la source de trafic, de l’anonymisation
  IP, de la résolution `remote`/Cloudflare/X-Forwarded-For et des CIDR, de la
  projection GeoIP2, de la normalisation de configuration et du calculateur de
  score.
- Validation de l’archive MaxMind avec une archive de test : chemin sûr, lien
  refusé, taille bornée, fichier `.mmdb` unique.
- Build Vue du Core après ajout de la vue de configuration.
- Essai manuel simple avec le mainteneur : activer le suivi sur un Space, visiter une
  page publique, vérifier une ligne `tracking_sessions` et une ligne
  `tracking_pageviews` ; cliquer sur le composant de non-suivi et vérifier
  qu’aucune nouvelle session n’est créée.
- Essai réel de géolocalisation avec un fichier GeoLite2 téléchargé et une IP
  publique, puis vérification du pays et du score.
