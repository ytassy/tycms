# Cadrage sécurité de Tracking et DataViz

Révision des sources `0d83f07eff4e926986361b552fc06dc37f4e454b`. Les sous-lots
`13-tracking` et `13-dataviz` sont cadrés. Leur analyse de détection (D) reste
à lancer. Les inventaires donnent le SHA-256 des fichiers versionnés relevés,
y compris les intégrations directes et les tests existants.
[Tracking](../Inventories/TRACKING.csv) · [DataViz](../Inventories/DATAVIZ.csv)

Les deux extensions Core sont chargées par défaut en `vdev` et peuvent être
désactivées. La collecte Tracking demande en plus une activation par Space.
DataViz découvre les fournisseurs `IDatasetProvider` parmi les extensions
chargées. Tracking fournit `pageviews`, `sessions` et `events` en mode détail.
[Guide Tracking](../../../TRACKING.md) · [Guide DataViz](../../../DATAVIZ.md)

## Tracking

| Méthode et route déclarée | Entrée et contrôle à suivre |
| --- | --- |
| `GET /tracking/optout` | Visiteur, pose le cookie de refus et retire les cookies de visiteur. |
| `POST /tracking/optin` | Visiteur, contrôle CSRF explicite et redirection éventuelle. |
| `POST /tracking/api/event` | Collecte navigateur, exemption CSRF déclarée, capacité de session et identifiant de page selon le type d'événement. |
| `GET /administrator/api/tracking/maxmind/status` | État du référentiel GeoLite2, ACL ROOT sur le Space 1. |
| `POST /administrator/api/tracking/maxmind/update` | Mise à jour GeoLite2, ACL ROOT sur le Space 1 et CSRF de l'API. |

La configuration passe par les routes Core de gestion des extensions.
`onAfterResolveRoute` collecte les visites. `IPageScriptProvider` et le
template principal rendent la capacité de collecte dans la page qui charge
`client.js`. Le composant `OptOutButton` expose le retrait. Le CRON horaire
déclenche la purge et la maintenance GeoLite2.

| Reprise de détection | Contrat à suivre | Lots liés |
| --- | --- | --- |
| Collecte et opt-out | Rapprocher le plafond de réception de SEC-049. Examiner la portée des capacités par Space, session et page, leur durée de vie, les changements de consentement et les limites de volume. Suivre la capacité dans le HTML et les caches. | 03, 04, 08, 09 |
| Données et rétention | Suivre cookies, liens au compte, chemins, campagnes, IP et géolocalisation jusqu'aux tables `tracking_sessions`, `tracking_pageviews`, `tracking_events`, aux journaux et à la purge par Space. Vérifier les réglages effectifs, DNT/GPC et la minimisation des données. | 04, 12, 13, 16 |
| Adresse cliente et MaxMind | Suivre la confiance donnée aux proxies, la portée ROOT des réglages et de la licence, le téléchargement, la validation et la publication du fichier GeoLite2. Reprendre le relevé GeoLite2 du lot réseau, les dépendances Composer et la livraison de `client.js`. | 02, 11, 12, 14, 16 |

## DataViz

Les chemins d'administration de ce tableau sont relatifs à
`/administrator/api/dataviz`. Les 18 routes administratives délèguent leurs
contrôles métier aux workflows de datasets, graphiques et tableaux de bord.

| Famille | Méthodes et chemins déclarés |
| --- | --- |
| Datasets | `GET /`, `POST /datasets`, `POST /datasets/{id}/update`, `POST /datasets/{id}/delete`, `POST /test` |
| Graphiques | `GET /charts`, `GET /charts/{id}`, `POST /charts`, `POST /charts/{id}/update`, `POST /charts/{id}/delete`, `POST /charts/preview` |
| Tableaux de bord | `GET /dashboards`, `GET /dashboards/{id}`, `POST /dashboards`, `POST /dashboards/{id}/update`, `POST /dashboards/{id}/delete`, `POST /dashboards/preview`, `POST /dashboards/{id}/data` |

La route publique `POST /dataviz/api/dashboard` reçoit le jeton émis par le
composant de page `dataviz.dashboard` et des valeurs de filtres. Le jeton
signé contient les identifiants du dashboard, du Space et de la page, avec une
durée d'une heure. Le contrôleur vérifie la signature et le Space du dashboard,
puis le workflow vérifie le rôle. La visibilité de la page s'applique au rendu
initial. Sa réévaluation après émission du jeton fait partie de la revue.

| Reprise de détection | Contrat à suivre | Lots liés |
| --- | --- | --- |
| ACL et Spaces | Vérifier `plg_dataviz__VIEW`, `plg_dataviz__EDIT`, `plg_dataviz__SQL`, dont l'attribution est réservée à ROOT, et le Space réel des objets référencés dans les workflows et dépôts. Suivre le CSRF des POST, le jeton SQL d'administration et le déverrouillage en session. | 03, 04, 06, 13 |
| Exécution SQL | Suivre les paramètres jusqu'à la requête préparée, le garde SQL et la transaction en lecture seule. Vérifier l'accès aux tables et aux colonnes, l'exécution différée d'un dataset enregistré, les erreurs, les budgets et la capacité déclarée du SQL libre à lire hors Space. | 08, 13, 16 |
| Publication et rendu | Rapprocher catalogue, aperçu, page publiée et rafraîchissement. Examiner la révocation de l'accès à la page, le rôle au moment de la lecture, les caches, les paramètres, les résultats envoyés au navigateur et le rendu Vue/ECharts. | 03, 04, 09, 13 |

## Frontière Tracking → DataViz

Suivre les trois définitions de `TrackingDatasets` via `DatasetRegistry`, le
moteur de requêtes et les vues publiques. Vérifier le Space imposé aux requêtes
et aux jointures, les colonnes d'audience disponibles, les droits sur les
datasets et la différence de périmètre entre fournisseur versionné et SQL libre.
Les trois définitions déclarent `plg_tracking__VIEW`. Le moteur prend un
chemin distinct en mode page (`authorizedForPage`). Vérifier qui peut publier
un graphique d'audience et ce que reçoit un visiteur, avec et sans rôle de
consultation du dashboard. Relire les tests
existants de collecte, de datasets Tracking, d'ACL, de jetons et de dashboards
pour identifier les cas déjà couverts.

## Documentation et limites

- La configuration d'exemple annonce encore que DataViz est livré sans écran.
  Les éditeurs Vue et le composant de page sont présents dans les sources.
- Le guide Tracking qualifie encore `plg_tracking__VIEW` de permission pour
  de futurs datasets. Trois datasets existent déjà. Leur accès effectif et
  l'articulation des permissions Tracking et DataViz restent à établir en D.
- Le guide DataViz décrit `plg_dataviz__SQL` et le jeton pour créer un dataset
  SQL. `WFDataVizDataset` exige également `plg_dataviz__EDIT`.
- Les routes ci-dessus proviennent des attributs des contrôleurs. La présente
  étape relève les sources et les frontières à examiner. Aucun essai applicatif
  ou de production n'a été exécuté et aucun constat SEC n'est ouvert ici.
