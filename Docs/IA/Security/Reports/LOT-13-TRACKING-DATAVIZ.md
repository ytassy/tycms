# Cadrage sécurité de Tracking et DataViz

Révision des sources `0d83f07eff4e926986361b552fc06dc37f4e454b`. Les sous-lots
`13-tracking` et `13-dataviz` sont en détection partielle. Le premier passage
suit la diffusion des datasets et la réception des événements navigateur.
Les inventaires donnent le SHA-256 des fichiers versionnés relevés, y compris
les intégrations directes et les tests existants.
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

La configuration de Tracking passe par les routes Core de gestion des
extensions. Elle hérite du contrôle `plg_core__ROOT` de `BaseExtension` depuis
`a4c2850`. Les paramètres MaxMind restent limités au Space racine.
[ACL de configuration des extensions](LOT-04.md#configuration-des-extensions)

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
| Exécution SQL | Suivre les paramètres jusqu'à leur rendu en littéraux SQL, le garde SQL et la transaction en lecture seule. Vérifier l'accès aux tables et aux colonnes, l'exécution d'un dataset enregistré, les erreurs et les budgets. | 08, 13, 16 |
| Publication et rendu | Rapprocher catalogue, aperçu, page publiée et rafraîchissement. Examiner la révocation de l'accès à la page, le rôle au moment de la lecture, les caches, les paramètres, les résultats envoyés au navigateur et le rendu Vue/ECharts. | 03, 04, 09, 13 |

## Détection D — Diffusion et réception des événements

Lecture statique sur `a8d184bb44494a1f4e7f2def10094c0ae8a8aa6b`. Cette
révision ajoute au cadrage les documents d'audit uniquement.

| Fiche | Observation statique | Limite de la preuve |
| --- | --- | --- |
| [SEC-066](../Findings/UnderReview/SEC-066.md) | La publication de la page et la visibilité du bloc sont contrôlées à l'émission du jeton. L'API revérifie le dashboard et son rôle, sans relire la page. | Fenêtre documentée, jusqu'à une heure après émission. L'impact dépend de l'audience et des données. |
| [SEC-067](../Findings/UnderReview/SEC-067.md) | Les droits du dashboard cadrent la diffusion d'un dataset SQL existant. Le Space de l'enregistrement borne le choix du dataset, tandis que son SQL peut lire d'autres Spaces. | L'écart dépend des règles de délégation attendues et des requêtes réellement enregistrées. |
| [SEC-068](../Findings/UnderReview/SEC-068.md) | Le récepteur Tracking revérifie la configuration du Space, sans appliquer le refus courant ni le seuil d'inactivité du collecteur. | Les écritures supposent une capacité déjà émise et des événements JavaScript autorisés dans le Space. |

### Datasets et audience

`DatasetRegistry` enregistre les trois définitions de `TrackingDatasets`.
Le catalogue applique `plg_dataviz__VIEW` puis la permission du dataset.
En mode page, `DatasetQueryEngine::compile()` omet le premier contrôle mais
`compileNativeDataset()` applique toujours `plg_tracking__VIEW` au Space du
dashboard. Ce contrôle a lieu lors de la validation des widgets et au calcul
des résultats. Un rôle de dashboard seul ne suffit donc pas à lire les
datasets Tracking natifs. Le chemin de rendu ne donne alors pas les lignes.

Les trois requêtes filtrent leur propre `space_id`, et le moteur applique
aussi le filtre externe prévu pour les datasets cloisonnés. Les jointures de
`pageviews` et `events` vers les sessions exigent le même Space. La clé de
session, l'IP, `visitor_id` et `user_id` sont absents des colonnes exposées.
Selon le graphique configuré, les résultats peuvent conserver des identifiants
de session, des dates, des chemins, des localisations ou des libellés
d'événement. Ils sont transmis au navigateur dans le HTML initial et dans la
réponse au rafraîchissement. Les graphiques et les datasets SQL enregistrés
sont recherchés par identifiant et Space. Le filtrage des lignes internes à un
dataset SQL libre relève de sa définition (SEC-067).

### Entrée publique et limites

L'API de rafraîchissement relève du CSRF automatique du runner. Le code rend
les propriétés du composant en JSON avec échappement des caractères HTML et
utilise les réponses HTML et JSON du framework avec `private, no-store`.
Ces contrôles s'ajoutent à ceux du dashboard, sans prolonger au rafraîchissement
la visibilité du bloc appliquée au rendu. Le filtre de rôle est évalué sur le
Space du dashboard et suit l'héritage des rôles des Spaces parents. Le
composant Vue reçoit les lignes de tous les widgets calculés, y compris ceux
des onglets inactifs. L'onglet filtre l'affichage, pas l'audience des données.

Le moteur limite chaque résultat et tente de limiter la durée de chaque
instruction. Le coût total du calcul des widgets est détaillé dans SEC-074.

### Réception Tracking

La clé aléatoire du tag désigne une session existante. Le récepteur reprend le
Space de cette session et vérifie le rattachement de la page, sauf pour la
taille d'écran qui est une donnée de session. Le contrôle facultatif de
`Origin` compare l'hôte. Le corps est plafonné côté récepteur après lecture et
décodage par le framework (SEC-049). Le refus de suivi et l'inactivité ne sont
pas réappliqués à la réception (SEC-068).

### Contrôles effectués

Les tests existants de requêtes DataViz couvrent le filtre de Space. Les tests
du fournisseur vérifient les définitions de Tracking et l'absence des colonnes
techniques sensibles. Les tests du dashboard couvrent un rôle requis, les
appels directs au contrôleur et les jetons signés. Les tests de collecte
exercent le refus au rendu et plusieurs beacons ordinaires. Ces tests ont été
lus statiquement. La révocation de la page, la diffusion d'un dataset SQL et
un refus posé après émission d'une capacité Tracking restent à confirmer.

## Détection D — Concurrence et rétention Tracking

Lecture statique sur `6bf989f726cdce20caff11bf54c4fbacde5e7fa3`. Les sources
Tracking de cette révision sont identiques à celles du cadrage.

| Fiche | Observation statique | Limite de la preuve |
| --- | --- | --- |
| [SEC-069](../Findings/UnderReview/SEC-069.md) | Le plafond général se décide sur le compteur lu avant l'écriture. La limite des événements stockés dépend aussi de l'état visible lors du comptage. | Niveau d'isolation, concurrence réelle et présence des colonnes `1.0.1` à qualifier. |
| [SEC-070](../Findings/UnderReview/SEC-070.md) | Les écritures du temps, des deltas et du score peuvent reposer sur un état périmé. L'incrément de pages du collecteur suit également une lecture suivie d'une écriture. | L'écart entre durée de page, durée de session et score dépend du chevauchement des requêtes. La purge par score est optionnelle. |
| [SEC-071](../Findings/UnderReview/SEC-071.md) | Une exception SQL arrête la boucle de purge pour les Spaces suivants. L'erreur figure dans le résultat Tracking et le journal, tandis que le résultat global du CRON peut rester `ok`. | Dépend d'une erreur de suppression et de la supervision effective. |

Le runner ouvre une transaction pour l'API d'événements. L'écriture du
compteur intervient avant la lecture de la page et la mise à jour des données.
La transaction groupe les écritures, tandis que les décisions sur les
compteurs et les agrégats peuvent provenir de lectures antérieures. Le
collecteur au rendu intervient avant la transaction du contrôleur. Le mode
de session SQL ne garde pas de verrou sur toute la requête. Le comportement
en mode session PHP dépend de la configuration effective. La connexion SQL
fixe son fuseau à UTC pour les compteurs et les dates de rétention.

La rétention charge les configurations Tracking enregistrées par Space et
écarte celles qui sont illisibles ou invalides. Elle applique les seuils à
`started_at` : un beacon qui actualise `last_seen_at` ne prolonge donc pas la
rétention d'une ancienne session. La purge reste applicable après désactivation
de la collecte si l'extension reste chargée et sa configuration est présente.
Les clés étrangères suppriment les pages et événements à partir de la session.
Chaque règle est bornée à dix lots de 1 000 sessions par Space. Cette borne
porte sur les sessions, tandis que le volume de lignes enfants et le budget
global de tous les Spaces dépendent des données. Le CRON ne prend pas de verrou
global sur ce traitement. Les requêtes bornent chaque suppression et reprennent
au prochain créneau horaire.

Les tests existants de collecte couvrent des beacons séquentiels, le compteur,
le temps de page et la purge d'une session ancienne avec ses pages. Relecture
statique uniquement. Les chevauchements, plafonds de charge et échecs partiels
du CRON restent à confirmer. [Tests existants](../../../../src/tests/Integration/TrackingCollectionIntegrationTest.php)

## Détection D — Édition et exécution SQL DataViz

Lecture statique sur `a2dd43effb37782d35250c897e1e0005fc2ee351`. Les sources
DataViz examinées sont identiques à celles du cadrage.

| Fiche | Observation statique | Limite de la preuve |
| --- | --- | --- |
| [SEC-072](../Findings/UnderReview/SEC-072.md) | La position des variables et blocs optionnels est analysée sans le contexte lexical du SQL. | Dépend d'un modèle enregistré dans un contexte incorrect. Aucun effet de divulgation reproduit. |
| [SEC-073](../Findings/UnderReview/SEC-073.md) | Le rendu initial publie les données du dashboard via un moteur qui ouvre une transaction de lecture sur la connexion de la page. MariaDB clôt alors la transaction HTTP en cours. | Frontière transactionnelle établie statiquement. Écritures métier antérieures et conséquences à qualifier. |
| [SEC-074](../Findings/UnderReview/SEC-074.md) | Les références sont résolues avant la borne de widgets. Le rendu accepté cumule les lectures, avec des limites par instruction et par résultat. | Taille du résultat, coût SQL et limites effectives à qualifier en déploiement. |

### Déverrouillage de l'éditeur SQL

Le runner contrôle le CSRF des POST. `WFDataVizDataset` lit le Space courant
côté serveur et exige `EDIT` et `SQL` pour tester, créer, modifier ou supprimer
un dataset SQL. L'attribution de `SQL` est réservée à ROOT. Le jeton est lu
dans `X-Dataviz-Sql-Token` et comparé en temps constant. Il est vide par
défaut, ce qui ferme l'éditeur. Le déverrouillage d'une heure est lié à
l'identifiant utilisateur et à l'empreinte du jeton configuré. Un changement
de la valeur configurée invalide une session déjà déverrouillée. Les ACL
sont revérifiées sur le Space courant à chaque opération. La session mémorise
un déverrouillage pour le jeton d'installation, commun aux Spaces autorisés.
Le navigateur conserve la saisie dans l'état du formulaire, puis la vide après
un test ou un enregistrement réussi. Les refus journalisent l'acteur et le
Space. Le guide signale l'absence de limitation spécifique des tentatives.
La configuration d'exemple recommande un jeton long et aléatoire. La force
du secret et les limites d'entrée en déploiement restent à qualifier.
[Jeton serveur](../../../../src/releases/vdev/core_extensions/DataViz/Query/SqlAccessToken.php) · [Contrôles du workflow](../../../../src/releases/vdev/core_extensions/DataViz/WF/WFDataVizDataset.php#L235)

### Compilation et lecture

La validation du modèle impose des noms déclarés et un `space_id` issu du
serveur. Le moteur normalise les valeurs et rend des littéraux via
`Database::quote()` sur la connexion UTF-8. La position des marqueurs dans le
SQL reste le point à traiter dans SEC-072. `SqlGuard` vérifie la forme de la
requête, bloque les commentaires exécutables et refuse plusieurs catégories
d'instructions et de fonctions. La lecture utilise le compte de base de
données de l'application et une transaction `READ ONLY`. Les capacités de ce
compte, les routines installées et le SQL libre enregistré déterminent encore
la portée de lecture. Voir SEC-067 pour la diffusion des résultats.

La validation à l'enregistrement introspecte les colonnes sur un rendu avec
des valeurs d'exemple. Le test d'un brouillon exécute aussi une lecture
bornée. La sélection des colonnes du graphique vérifie leur présence dans
les métadonnées du dataset. Les alias SQL introspectés sont réutilisés comme
identifiants dans le constructeur de graphiques. Le traitement des caractères
spéciaux d'identifiant reste à qualifier. Le parcours de page ouvre une
transaction avant le rendu du composant. Les routes DataViz qui exécutent
des datasets portent `NoTransaction`. Le moteur ouvre une transaction de
lecture explicite pour chaque requête exécutée (SEC-073).
[Comportement des transactions MariaDB](https://mariadb.com/docs/server/reference/sql-statements/transactions/start-transaction)

Les tests existants ont été relus pour la normalisation des valeurs,
l'identifiant de Space réservé, le garde SQL, le déverrouillage et son
expiration, le cycle d'édition et les plafonds de lignes. Aucun essai SQL ou
HTTP n'a été exécuté. La couverture des transactions de rendu, des limites
cumulées et des modèles à contexte ambigu reste à confirmer.

## Détection D — IP et GeoLite2 Tracking

Lecture statique sur `0a2d4797adeccb8c3aa088cf9a700edd0d239bc0`. Les sources
Tracking de cette révision sont identiques à celles du cadrage.

| Fiche | Observation statique | Limite de la preuve |
| --- | --- | --- |
| [SEC-075](../Findings/UnderReview/SEC-075.md) | Le mode Cloudflare fait confiance à l'en-tête dès qu'il contient une IP valide. | L'intégrité dépend des chemins vers l'origine et du traitement des en-têtes en déploiement. |
| [SEC-076](../Findings/UnderReview/SEC-076.md) | Le téléchargement fixe l'origine HTTPS et contrôle la dernière adresse de connexion après avoir suivi les redirections. | Aucune destination non autorisée ni transmission de licence observée. La politique de sortie reste à établir. |
| [SEC-077](../Findings/UnderReview/SEC-077.md) | La publication en deux renommages crée une fenêtre sans fichier actif. Le contrôle final examine le marqueur MMDB sans ouvrir la base avec le lecteur. | Vérifications de reprise et de lecture après incident à effectuer séparément. |

### Provenance et stockage de l'IP

La configuration par défaut utilise `REMOTE_ADDR`. Le mode `x_forwarded_for`
exige un pair direct listé et remonte les proxies de confiance de droite à
gauche. Les configurations normalisées limitent la liste à 100 IP ou CIDR
et refusent le préfixe `0`. Le mode `cloudflare` repose sur la restriction
effective de l'origine (SEC-075). Dans tous les modes, l'IP résolue est
normalisée avant usage.

La collecte utilise l'IP complète seulement en mémoire pour consulter le
fichier local si GeoLite2 est activé. Par défaut, la colonne IP reçoit une
valeur masquée (`/24` en IPv4, `/48` en IPv6). L'option de désactivation du
masquage autorise le stockage de l'adresse complète. Le niveau géographique
par défaut est le pays. Le niveau ville conserve aussi les coordonnées
disponibles. Le pays participe au score Tracking. Les datasets natifs
excluent l'IP et peuvent inclure la localisation selon leurs colonnes.

### Autorité et téléchargement

La licence et le compte relèvent du Space 1. Les routes de statut et de mise
à jour vérifient ROOT dans le contrôleur et le workflow. L'écriture déclenchée
par POST applique le CSRF du runner. Le CRON utilise la configuration racine
et respecte la fraîcheur calculée sur le fichier ainsi que le délai après
échec enregistré. Les lectures de configuration et réponses de sauvegarde
retirent la clé. Une clé ancienne en clair reste lisible et est chiffrée avec
l'usage `tracking:maxmind:license:v1` lors de la prochaine sauvegarde
autorisée. Les clients GeoLite2 consultent ensuite le fichier local sans
envoyer l'IP des visiteurs à MaxMind.

Le téléchargement en flux borne le transfert à 250 Mio et 180 secondes.
Les redirections HTTPS prises en charge sont requises pour le stockage R2
indiqué par MaxMind. La configuration cURL conserve la vérification TLS et
n'active pas le transfert des identifiants à d'autres hôtes. Le filtre
d'adresse intervient après connexion (SEC-076). Le trajet réellement emprunté,
les règles de sortie et la version de libcurl déployée restent à qualifier.
[Téléchargement MaxMind](https://dev.maxmind.com/geoip/updating-databases/) · [Authentification libcurl](https://curl.se/libcurl/c/CURLOPT_USERPWD.html)

### Archive, publication et état

Le répertoire `var/geoip` est prévu hors de la racine HTTP. Le bouton et le
CRON prennent le même verrou fichier, via le répertoire temporaire PHP. Sa
portée dépend du partage réel du fichier de verrou entre processus. Après
ouverture du gzip par `PharData`, la procédure contrôle les entrées, la somme
de leurs tailles déclarées (350 Mio au plus), l'unicité du fichier MMDB et son
nom. La consommation effective du lecteur d'archive reste à qualifier. Le
marqueur contrôlé appartient au format MMDB. Le lecteur propre à GeoLite2
n'intervient qu'après publication (SEC-077).

Le guide Tracking annonce un remplacement atomique. Le chemin en service est
renommé vers une sauvegarde avant la publication du nouveau fichier. L'état
JSON est écrit séparément après publication et la lecture se rabat sur
l'absence de géolocalisation si la base manque ou est illisible. Le statut
peut donc retrouver un fichier présent sans établir qu'il est utilisable.
[Guide Tracking](../../../TRACKING.md#maxmind) · [Format MaxMind DB](https://maxmind.github.io/MaxMind-DB/#database-metadata)

Les tests existants de sélection de l'adresse, de masquage et de projection
des réponses GeoLite2 ont été relus. Les versions dans le verrou Composer sont
`geoip2/geoip2` 3.5.0, `maxmind-db/reader` 1.15.0 et
`maxmind/web-service-common` 0.12.0. Ce relevé est limité au verrou. Les avis
et les versions installées relèvent des lots 02 et 16. Aucun téléchargement,
aucune extraction ni consultation de l'origine réelle n'a été exécuté.

## Détection D — Sorties publiques DataViz

Lecture statique sur `68192e7024f19b72e250b8cadb25588f1a33f9dd`. Les sources
DataViz examinées sont identiques à celles du cadrage.

`Database::describe()` fournit les noms de colonnes des datasets SQL. Le
constructeur de graphiques contrôle leur appartenance au dataset, puis les
incorpore comme identifiants. Il ne traite pas les délimiteurs qu'un alias
MariaDB légal peut contenir. La fiche documente le défaut de construction et
les droits nécessaires pour définir de tels alias. [SEC-079](../Findings/UnderReview/SEC-079.md)

`PageRenderer` encode les propriétés du composant public avec les options
JSON d'échappement pour le HTML. La réponse API hérite de `private, no-store`.
Vue reçoit les données via les propriétés initiales ou le rafraîchissement
et affiche les tableaux par interpolation de texte. `ChartRenderer` construit
l'objet transmis à ECharts. Les données fournissent libellés, catégories et
valeurs numériques. Le composant choisit lui-même les séries `bar`, `line`
ou `pie`. Il n'expose pas de `tooltip.formatter` ni de configuration complète
ECharts issue du dataset. [Rendu Vue](../../../../src/ria/src/components/administrator/dataviz/ChartRenderer.vue)

Le verrou RIA contient ECharts `5.6.0`, dans la plage de l'avis
`CVE-2026-45249`. L'avis vise la série ECharts `lines`. Le `line` utilisé par
DataViz est une autre série. Le code DataViz relu n'a donc pas présenté le
parcours spécifique de l'avis. Le chemin standard de rendu des infobulles
dans ECharts `5.6.0` applique un échappement aux noms et valeurs. La version
du bundle servi, les imports d'autres extensions et les comportements
navigateur restent à contrôler. [Avis Apache](https://www.mail-archive.com/announce@apache.org/msg11134.html) · [Rendu standard ECharts 5.6.0](https://raw.githubusercontent.com/apache/echarts/5.6.0/src/component/tooltip/tooltipMarkup.ts)

Les parcours statiques des valeurs jusqu'au DOM et aux options ECharts ont
été relus. Aucun test navigateur, appel SQL ni build n'a été lancé. Les caches
effectifs, les assets livrés et les déploiements restent ouverts au lot 16.

## Documentation et limites

- La configuration d'exemple annonce encore que DataViz est livré sans écran.
  Les éditeurs Vue et le composant de page sont présents dans les sources.
- Le guide Tracking qualifie encore `plg_tracking__VIEW` de permission pour
  de futurs datasets. Les trois datasets existants l'exigent au catalogue,
  en aperçu et au rendu public.
- Le guide DataViz décrit `plg_dataviz__SQL` et le jeton pour créer un dataset
  SQL. `WFDataVizDataset` exige également `plg_dataviz__EDIT`.
- Les routes proviennent des attributs des contrôleurs. Le passage est statique.
  Aucun essai applicatif ou de production n'a été exécuté.
