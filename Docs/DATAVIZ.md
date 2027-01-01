# Dataviz

Extension Core `plg_dataviz` : datasets, graphiques et tableaux de bord. Elle
suit les décisions et les lots du [chantier Dataviz](IA/ArchivedWorks/DATAVIZ.md).

## État livré

Les lots 0, 1a et 1b fournissent le socle serveur, l’éditeur de datasets et l’éditeur de graphiques :

- trois tables (`dataviz_datasets`, `dataviz_charts`, `dataviz_dashboards`) ;
- les permissions `VIEW`, `EDIT` et `SQL` ;
- le registre des datasets fournis par les extensions ;
- le moteur de requête en lecture seule ;
- le moteur de variables SQL (`{{nom}}` et blocs optionnels `[[ ... ]]`) ;
- les datasets `plg_tracking` (`pageviews`, `sessions`, `events`) ;
- l’écran **Dataviz** à trois onglets (Tableaux de bord, Graphiques, Datasets) et ses API d’édition des datasets SQL, des graphiques et des tableaux de bord ;
- le contrôle du jeton de sécurité, mémorisé une heure dans la session serveur ;
- l’éditeur de graphiques et le rendu ECharts ;
- l’éditeur de tableaux de bord (onglets, paramètres, widgets, largeur 1–12, mappings et rôle requis).

Les tableaux de bord arrivent au lot suivant.

## Fournir des datasets

Une extension implémente `IDatasetProvider` et retourne des
`DatasetDefinition`. Le registre qualifie chaque identifiant avec le
propriétaire réel et refuse les doublons.

```php
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetColumn;
use YTassy\Tycms\CoreExts\DataViz\Dataset\DatasetDefinition;
use YTassy\Tycms\CoreExts\DataViz\Dataset\IDatasetProvider;

final class Plugin extends BasePlugin implements IDatasetProvider
{
    public function datavizDatasets(): array
    {
        return [
            new DatasetDefinition(
                id: 'pageviews',
                label: 'Pages vues',
                description: 'Pages vues avec leur session.',
                sql: 'SELECT pv.space_id, pv.visited_at, pv.path '
                    . 'FROM tracking_pageviews pv',
                columns: [
                    new DatasetColumn('space_id', 'Space', DatasetColumn::TYPE_NUMBER),
                    new DatasetColumn('visited_at', 'Visite', DatasetColumn::TYPE_DATETIME),
                    new DatasetColumn('path', 'Chemin', DatasetColumn::TYPE_STRING),
                ],
                requiredPermission: 'plg_tracking__VIEW',
            ),
        ];
    }
}
```

Règles du contrat :

- le SQL est du code de confiance, jamais fourni par le navigateur ;
- un dataset `detail` et `spaceScoped` doit exposer `space_id` ; le moteur
  enveloppe la requête et impose le Space courant ;
- un dataset `aggregate` déclare `spaceScoped: false` et filtre lui-même son
  périmètre, car une agrégation ne expose plus forcément `space_id` ;
- `requiredPermission` est vérifiée avant chaque exécution ;
- `maxRows` borne le résultat, sans dépasser le plafond du moteur.

Les colonnes techniques sensibles (`session_key`, `ip`, `user_id`,
`visitor_id`) ne doivent jamais être exposées.

## Variables SQL

Un dataset peut déclarer des paramètres et les utiliser dans son modèle :

```sql
SELECT url_path, COUNT(*) AS vues
FROM tracking_pageviews p
JOIN tracking_sessions s ON s.id = p.session_id AND s.space_id = p.space_id
WHERE s.space_id = {{space_id}}
[[ AND s.is_bot = {{is_bot}} ]]
AND s.score >= {{score}} [[ AND s.score = {{score_exact}} ]]
[[ AND s.has_been_logged = {{has_been_logged}} ]]
[[ AND p.visited_at >= {{date_begin}} ]]
[[ AND DATE(p.visited_at) <= {{date_end}} ]]
GROUP BY url_path
ORDER BY vues DESC
LIMIT 50
```

Les paramètres sont déclarés avec un type : `string`, `number`, `boolean`, `date`,
`datetime`, `select` (liste fermée) ou `list`. Une valeur absente, une chaîne
vide ou une liste vide vaut une absence ; `0` et `false` restent des valeurs.

```php
parameters: [
    new DatasetParameter('is_bot', 'Robots', DatasetParameter::TYPE_BOOLEAN),
    new DatasetParameter('date_begin', 'Début', DatasetParameter::TYPE_DATE),
    new DatasetParameter('score', 'Score minimum', DatasetParameter::TYPE_NUMBER),
],
```

Un bloc `[[ ... ]]` est retiré si l’un des paramètres qu’il contient — y compris
dans ses sous-blocs — n’a pas de valeur. Un paramètre hors bloc est requis,
sauf s’il possède une valeur par défaut.

`{{space_id}}` est réservé : le moteur l’injecte toujours avec le Space de la
requête. Un dataset ne peut pas déclarer de paramètre `space_id` ni l’écraser
depuis le navigateur.

Le catalogue expose un champ `required` **calculé** : vrai pour un paramètre
présent hors d’un bloc et sans valeur par défaut. Ce n’est pas un second
réglage à maintenir : il découle du SQL et ne peut pas le contredire.

Les valeurs sont normalisées puis citées par `Database::quote()` ; un paramètre
ne peut pas désigner un nom de table ou de colonne. Le modèle est validé au
chargement pour un dataset de code, et à l’enregistrement puis à l’exécution
pour un dataset SQL. Les occurrences littérales de `{{` et `[[` dans une
chaîne SQL ne sont pas prises en charge.

## Datasets SQL

Un dataset SQL est stocké dans `dataviz_datasets` et référencé par `sql:<id>`.
Il peut joindre les tables directement, sans encapsulation, pour préserver les
performances. Sa requête est exécutée en lecture seule.

La création depuis l’administration exige :

- la permission `plg_dataviz__SQL`, accordable uniquement par ROOT ;
- le token `dataviz_sql_token` de `configuration.php`, vide pour désactiver
  la fonction ;
- un `SELECT` ou un `WITH` unique, sans écriture, fichier, verrou ni procédure.

Le jeton est saisi dans un champ mot de passe en haut de l’éditeur. Il n’est
jamais enregistré et voyage dans l’en-tête `X-Dataviz-Sql-Token` des requêtes
POST. Une validation réussie mémorise un déverrouillage de **une heure** dans
la session serveur (cookie HttpOnly) : le jeton n’est jamais conservé dans le
navigateur, et le champ disparaît tant que la session reste déverrouillée.

L’éditeur est une pleine page routée, pas une modale :

| Route | Usage |
| --- | --- |
| `#/dataviz/datasets` | Liste des datasets. |
| `#/dataviz/datasets/new` | Nouveau dataset SQL. |
| `#/dataviz/datasets/{id}/edit` | Modification d’un dataset SQL. |
| `#/dataviz/charts` | Liste des graphiques. |
| `#/dataviz/charts/new` | Nouveau graphique. |
| `#/dataviz/charts/{id}/edit` | Modification d’un graphique. |
| `#/dataviz/dashboards` | Liste des tableaux de bord. |
| `#/dataviz/dashboards/new` | Nouveau tableau de bord. |
| `#/dataviz/dashboards/{id}/edit` | Modification d’un tableau de bord. |

Le bouton **Enregistrer** reste sur l’éditeur ; **Enregistrer et fermer**
revient à la liste. Une création réussie bascule l’URL vers la route d’édition
du dataset créé.

L’API d’édition est servie sous `/administrator/api/dataviz` :

| Route | Usage |
| --- | --- |
| `GET /` | Catalogue du Space courant et capacités du compte. |
| `POST /dataviz/api/dashboard` | Données publiques d’un dashboard publié, avec `dashboard_id` et valeurs. |
| `POST /datasets` | Créer un dataset SQL. |
| `POST /datasets/{id}/update` | Modifier un dataset SQL. |
| `POST /datasets/{id}/delete` | Supprimer un dataset SQL. |
| `POST /test` | Tester un brouillon sans l’enregistrer. |

Les écritures ne sont pas enveloppées dans une transaction HTTP : le moteur
de lecture ouvre sa propre transaction `READ ONLY`. Une écriture reste une
instruction unique ; l’introspection des colonnes précède l’enregistrement.

Un dataset SQL peut lire hors du Space courant. C’est le risque assumé par ROOT
en accordant la permission ; sa description le rappelle dans l’écran des rôles.

## Moteur

`DatasetQueryEngine` expose :

- `catalog($spaceId, $includeSql)` : datasets autorisés pour le compte ;
- `run($datasetId, $spaceId, $limit, $parameters)` : colonnes, lignes et
  indicateur de troncature ;
- `canAuthorSql($spaceId)` : vérification de la permission d’écriture SQL.

Toute lecture passe par `ReadOnlyQueryRunner` :

1. validation par `SqlGuard` ;
2. `START TRANSACTION READ ONLY` puis `ROLLBACK` ;
3. limite de lignes et délai MariaDB au meilleur effort ;
4. colonnes introspectées avec `LIMIT 0` pour un dataset SQL sans métadonnées.

Le moteur ne doit pas être appelé dans une transaction d’écriture :
`START TRANSACTION READ ONLY` clôt implicitement une transaction déjà ouverte.
Les workflows qui enregistrent un dataset doivent terminer leur écriture avant
de lancer une exécution ou une introspection.

## Graphiques

Un graphique est stocké dans `dataviz_charts` avec son dataset, son type et sa
configuration JSON. L’éditeur est une pleine page routée :

| Route | Usage |
| --- | --- |
| `#/dataviz/charts` | Liste des graphiques. |
| `#/dataviz/charts/new` | Nouveau graphique. |
| `#/dataviz/charts/{id}/edit` | Modification d’un graphique. |

Types : courbe, barres, aire, camembert, tableau et nombre. La configuration
est validée contre les colonnes déclarées du dataset :

- une à trois dimensions ordonnées pour courbe, barres, aire, camembert et
  tableau groupé ; une table peut être brute, sans dimension, et affiche alors
  les colonnes choisies du dataset. L’ordre définit les niveaux : la première
  dimension porte l’axe (ou le premier anneau), les suivantes deviennent des
  séries colorées et, pour le camembert, des anneaux imbriqués (sunburst) ;
  la granularité de date choisie s’applique à toutes les dimensions
  temporelles ;
- en tableau brut, chaque colonne peut être masquée, réordonnée, alignée, formatée
  (nombre, pourcentage, scientifique, devise, durée, date), avec décimales,
  préfixe/suffixe et mini-barre ; l’aperçu propose une recherche et une
  pagination légères ;
- une à six métriques (`count`, `count_distinct`, `sum`, `avg`, `min`, `max`) ;
- jusqu’à dix filtres (`eq`, `neq`, `in`, `contains`, `gte`, `lte`, `between`) ;
- une limite de 1 à 500 points et les options empilé/légende.

Un dataset `aggregate` est projeté sans nouvelle agrégation : les métriques
sont des colonnes. Un dataset de détail est agrégé par le serveur. Les valeurs
sont citées, les identifiants viennent des métadonnées, et la requête passe par
`ReadOnlyQueryRunner`.

ECharts est chargé en import dynamique uniquement lorsqu’un graphique de type
courbe, barres, aire ou camembert est affiché. Les types tableau et nombre
n’utilisent pas ECharts.

L’API des graphiques est servie sous `/administrator/api/dataviz/charts` :
liste, lecture, création, modification, suppression et aperçu. L’aperçu exige
`VIEW` et un dataset autorisé ; les écritures exigent `EDIT`. Le jeton SQL
n’est pas demandé pour un graphique.

## Tableaux de bord

Un tableau de bord regroupe des onglets, des paramètres et des widgets de
graphiques. Chaque widget occupe une largeur de **1 à 12** colonnes ; les
widgets suivent l’ordre du tableau.

Chaque dashboard porte un statut de publication, avec les mêmes valeurs que
les pages et les entrées de menu : `1` publié, `0` non publié, `-1` archivé,
`-2` corbeille. Un nouveau dashboard est créé **non publié** ; les dashboards
existants ont été migrés en publié. Seul un dashboard publié peut être choisi
dans le composant de page et servi publiquement. La suppression définitive
passe par la corbeille. L’éditeur est une pleine page avec panneau
gauche (Général, Onglets, Paramètres, Widgets) et aperçu central. Les widgets se
rattachent à un onglet, se réordonnent et se mappent vers les paramètres du
dataset du graphique.

L’aperçu et les données sont calculés côté serveur. Les valeurs du dashboard
ont priorité sur les valeurs enregistrées dans le graphique, puis viennent les
valeurs par défaut du dataset. Le rôle requis est contrôlé à la lecture ; ROOT
et les éditeurs peuvent prévisualiser hors rôle.

L’API est servie sous `/administrator/api/dataviz/dashboards` : liste, lecture,
création, modification, changement de statut, suppression, aperçu de brouillon
et données d’un dashboard enregistré. `POST /dashboards/{id}/status` change le
statut sans réenregistrer la configuration.

## Diffusion dans une page

Le composant de page **Tableau de bord Dataviz** (`dataviz.dashboard`) affiche
un dashboard dans une page du site. L’éditeur de page choisit le dashboard parmi
ceux du Space.

Le rendu PHP applique la visibilité de la page, la publication du dashboard
puis son rôle requis. Le composant Vue reçoit la configuration, les données
initiales et `refresh_enabled`. Le changement de paramètre recharge les données
via `POST /dataviz/api/dashboard` en transmettant `dashboard_id` et les valeurs,
sans exposer les routes d’administration et sans exiger `plg_dataviz__VIEW`.
Le serveur relit le dashboard publié et revérifie son rôle à chaque appel.
ROOT et les éditeurs disposant de `plg_dataviz__VIEW` peuvent prévisualiser
hors rôle dans l’éditeur de page, mais la consultation publique applique la
règle. L’éditeur de page ne propose que les dashboards publiés du Space.

## Contrôle d’accès aux données

| Point d’entrée | Condition |
| --- | --- |
| API d’administration Dataviz | `plg_dataviz__VIEW` ; écritures `plg_dataviz__EDIT` |
| Aperçu d’un graphique | `plg_dataviz__VIEW` et dataset autorisé |
| Données d’un dashboard, administration | `plg_dataviz__VIEW` |
| Données d’un dashboard, page publique | visibilité de la page, dashboard publié et rôle requis |
| Test d’un dataset SQL | `plg_dataviz__SQL` et jeton de sécurité |
| Route publique de chart ou de dataset | inexistante |

Le mode page du moteur (`compile`/`preview` avec `authorizedForPage`) n’est
appelé que par le composant de page et le contrôleur public, après contrôle de
la page et du rôle. Il ne contourne ni `space_id`, ni le mode lecture seule, ni
les colonnes déclarées, ni les filtres du dataset.

La consultation publique cumule deux conditions : le dashboard doit être
**publié** et le compte doit satisfaire son **rôle requis**. Sans rôle requis,
ou avec le rôle Invité, le dashboard est public dès qu’il est publié : toute
personne qui connaît son identifiant peut obtenir ses données par la route
publique. La liste des dashboards signale explicitement ces cas pour éviter
une exposition involontaire. Pour réserver un dashboard, définis un rôle autre
que Invité.

La publication est relue à chaque requête : dépublier, archiver ou mettre à la
corbeille un dashboard ferme immédiatement l’accès public, sans fenêtre
résiduelle.

Un test d’intégration vérifie qu’un compte sans permission Dataviz ne peut lire
ni le catalogue, ni l’aperçu d’un chart, ni les données d’un dashboard, ni
exécuter un dataset SQL, qu’un dashboard non publié est refusé par la route
publique, et qu’un compte sans le rôle requis est refusé sur le dashboard
public.

## Permissions

| Permission | Usage | Attribution |
| --- | --- | --- |
| `plg_dataviz__VIEW` | Lire les datasets et les dashboards. | Gestion des rôles. |
| `plg_dataviz__EDIT` | Créer et modifier charts et dashboards. | Gestion des rôles. |
| `plg_dataviz__SQL` | Créer des datasets SQL libres. | ROOT uniquement. |

`plg_dataviz__SQL` n’est pas `RoleCrudManageable`. `WFRole` réserve donc son
attribution à ROOT ; un autre éditeur de rôles ne peut pas l’ajouter.

## Vérifications

```bash
php src/releases/vdev/vendor/bin/phpunit \
  --configuration src/releases/vdev/phpunit.xml --testsuite unit

./docker/dev/php.sh tools/test_db_prepare.php --reset
./docker/dev/php.sh releases/vdev/vendor/bin/phpunit \
  --configuration releases/vdev/phpunit.xml --testsuite integration \
  --filter 'DataViz'
```

Les tests couvrent le garde SQL, les définitions, le registre, les permissions,
l’absence de colonnes sensibles dans `plg_tracking`, le filtre Space, la
lecture seule, la limite de lignes, le jeton de sécurité, le cycle création → test →
modification → suppression d’un dataset SQL et le cycle d’un dashboard avec
paramètre mappé, statut de publication et refus public d’un dashboard non
publié.

## Limites actuelles

La v1 est clôturée ; les éléments ci-dessous sont hors périmètre.

- Pas encore de cache des dashboards.
- Pas de limitation de débit sur les routes publiques ni sur les tentatives de jeton SQL.
- Pas de partage par lien direct en dehors d’une page, ni de versionnement ou de planification.
- Pas de cartes géographiques ni d’export propre aux dashboards.
