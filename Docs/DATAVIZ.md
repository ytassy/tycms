# Dataviz

Extension Core `plg_dataviz` : datasets, graphiques et tableaux de bord. Elle
suit les décisions et les lots du [chantier Dataviz](IA/CurrentWorks/DATAVIZ.md).

## État livré

Le lot 0 fournit le socle serveur :

- trois tables (`dataviz_datasets`, `dataviz_charts`, `dataviz_dashboards`) ;
- les permissions `VIEW`, `EDIT` et `SQL` ;
- le registre des datasets fournis par les extensions ;
- le moteur de requête en lecture seule ;
- le moteur de variables SQL (`{{nom}}` et blocs optionnels `[[ ... ]]`) ;
- les datasets `plg_tracking` (`pageviews`, `sessions`, `events`).

Aucun écran d’administration n’est encore livré. Les graphiques, l’éditeur de
dashboard et l’éditeur SQL arrivent aux lots suivants.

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

La création depuis l’administration appartient au lot suivant. Elle exigera :

- la permission `plg_dataviz__SQL`, accordable uniquement par ROOT ;
- le token `dataviz_sql_token` de `configuration.php`, vide pour désactiver
  la fonction ;
- un `SELECT` ou un `WITH` unique, sans écriture, fichier, verrou ni procédure.

Un dataset SQL peut lire hors du Space courant. C’est le risque assumé par ROOT
en accordant la permission ; sa description le rappelle dans l’écran des rôles.

## Moteur

`DatasetQueryEngine` expose :

- `catalog($spaceId, $includeSql)` : datasets autorisés pour le compte ;
- `run($datasetId, $spaceId, $limit)` : colonnes, lignes et indicateur de
  troncature ;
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
  --filter 'DataVizQueryIntegrationTest|DataVizSchemaMigrationTest'
```

Les tests couvrent le garde SQL, les définitions, le registre, les permissions,
l’absence de colonnes sensibles dans `plg_tracking`, le filtre Space, la
lecture seule et la limite de lignes.

## Limites actuelles

- Aucune interface d’administration.
- Le token SQL n’est pas encore branché : il le sera avec l’éditeur du lot 1.
- Les paramètres de dashboard ne sont pas encore reliés aux paramètres de
  dataset ; le moteur accepte déjà les valeurs par appel.
- Pas de cache, de versionnement ni de planification.
- ECharts n’est pas encore ajouté au build Core.
