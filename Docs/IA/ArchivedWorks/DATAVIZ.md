# Chantier Dataviz

> **Document archivé.** Le chantier est terminé. Ce document conserve les
> décisions et les lots livrés ; les contrats actifs sont dans les guides et les
> limites restantes dans [Travaux restants](../TRAVAUX_RESTANTS.md).

Extension Core de visualisation de données : datasets, graphiques et tableaux
de bord. Le contrat d’usage est dans [le guide Dataviz](../../DATAVIZ.md) ;
ce document garde les décisions, les lots et les points encore ouverts.

**Statut : v1 livrée et clôturée.** La diffusion avancée (cache, partage par
lien, cartes, export) et la limitation de débit sont hors périmètre.

## Objectif

Offrir dans TyCMS une chaîne proche de Superset ou Metabase, à l’échelle d’un
CMS sur mutualisé :

- des **datasets** fournis par le code des extensions ou créés en SQL ;
- des **charts** déclaratifs, réutilisables entre dashboards ;
- des **dashboards** avec onglets, paramètres et grille de widgets.

`plg_tracking` ne fournit encore aucun dataset : ce chantier pose le contrat et
livre les premiers datasets d’audience.

## Décisions figées

- Identifiant `plg_dataviz`, dossier `DataViz`, écran **Dataviz**.
- Les datasets fournis par le code sont la voie normale et sûre.
- Le SQL libre est une capacité séparée, en **lecture seule**, protégée par
  **deux clés indépendantes** : la permission de Space `plg_dataviz__SQL` et un
  token serveur. ROOT est le seul à pouvoir accorder cette permission.
- Le SQL libre peut lire toute la base, y compris hors du Space courant. C’est
  un risque assumé et signalé ; il n’est pas présenté comme une isolation.
- Les graphiques utilisent **ECharts**, chargé à la demande sur les écrans
  Dataviz uniquement.
- La première version des dashboards reste dans l’administration. Un composant
  de page affichera plus tard un dashboard public ou restreint.
- Un dashboard peut déclarer un **rôle requis** pour être consulté. Le contrôle
  est serveur, à chaque lecture.
- Les datasets acceptent des **variables SQL** `{{nom}}` et des blocs optionnels
  `[[ ... ]]`. `{{space_id}}` est réservé et injecté par le moteur.
- Pas de cache, pas de versionnement de dashboard et pas de planification en
  v1.

## Modèle

### Dataset

Un dataset est une requête SQL avec des métadonnées :

- identifiant qualifié `<extension>.<nom>` pour un dataset de code, ou
  `sql:<id>` pour un dataset stocké ;
- libellé et description ;
- colonnes typées (`string`, `number`, `date`, `datetime`, `boolean`) ;
- mode `detail` (lignes, le chart agrège) ou `aggregate` (la requête fait déjà
  le `GROUP BY`) ;
- paramètres typés facultatifs, avec valeur par défaut et choix fermés ;
- permission de lecture requise pour un dataset de code ;
- limite de lignes.

Les datasets de code sont déclarés par une extension qui implémente
`IDatasetProvider` et sont collectés au chargement, comme les types de question
de `plg_form`. Ils ne sont jamais modifiables depuis le navigateur.

Un dataset SQL est stocké par Space. Son auteur doit détenir
`plg_dataviz__SQL` et fournir le token. La requête peut joindre les tables
directement, sans encapsulation, pour préserver les performances. Ses colonnes
sont introspectées, pas ressaisies.

### Chart

Configuration JSON validée côté serveur :

- dataset de référence ;
- type : ligne, barre, aire, camembert, tableau, gros nombre ;
- dimensions et métriques ;
- filtres et options d’affichage ;
- limite.

Le navigateur ne compose jamais de SQL. Le serveur compile la requête agrégée à
partir des colonnes déclarées et des valeurs liées.

### Dashboard

Configuration JSON bornée :

- onglets ;
- paramètres (plage de dates, liste, nombre) ;
- grille de 12 colonnes ;
- widgets référençant un chart, avec position et taille ;
- rôle requis facultatif.

## Contrat dataset

```php
interface IDatasetProvider
{
    /** @return list<DatasetDefinition> */
    public function datavizDatasets(): array;
}
```

`DatasetDefinition` porte l’identifiant local, le libellé, la description, le
SQL, les colonnes, les paramètres, le mode, la portée Space, la permission
requise et la limite de lignes. Le registre qualifie l’identifiant avec le
propriétaire réel et refuse les doublons.

`DatasetParameter` décrit un nom, un libellé, un type (`string`, `number`,
`boolean`, `date`, `datetime`, `select`, `list`), une valeur par défaut et, pour
un select, ses choix. `DatasetSqlTemplate` rend le modèle : les valeurs sont
normalisées puis citées, jamais concaténées. Un bloc `[[ ... ]]` est retiré si
l’un des paramètres qu’il contient n’a pas de valeur ; un paramètre hors bloc
est requis, sauf s’il a une valeur par défaut. Le catalogue expose un champ
`required` calculé à partir du modèle, sans drapeau redondant.

Pour un dataset de code en mode `detail` et `spaceScoped`, le moteur enveloppe
le SQL :

```sql
SELECT * FROM (<sql_du_dataset>) AS ds
WHERE ds.space_id = :space_id
```

La colonne `space_id` est ainsi imposée par le moteur. Un dataset `aggregate`
ou un dataset SQL ne bénéficie pas de cette enveloppe : sa requête doit gérer
elle-même son périmètre.

## Moteur SQL

Toute requête de dataset passe par les mêmes verrous :

1. **Une seule instruction** : `Database::select()` refuse les
   multi-instructions.
2. **Lecture seule** : `START TRANSACTION READ ONLY` puis `ROLLBACK`, même en
   cas d’erreur.
3. **Validation** : la requête commence par `SELECT` ou `WITH` ; les mots-clés
   d’écriture, d’exfiltration et de verrou sont refusés hors chaînes et
   commentaires.
4. **Bornes** : `LIMIT` de résultat, délai MariaDB `max_statement_time`
   (meilleur effort), nombre de lignes plafonné.

Les colonnes d’un dataset SQL sont introspectées avec `LIMIT 0` afin que
l’éditeur et le chart connaissent les types même sur un résultat vide.

## Permissions

| Permission | Usage | Délégation |
| --- | --- | --- |
| `plg_dataviz__VIEW` | Voir les dashboards et exécuter les datasets autorisés. | Gestion des rôles. |
| `plg_dataviz__EDIT` | Créer et modifier charts et dashboards. | Gestion des rôles. |
| `plg_dataviz__SQL` | Créer et modifier des datasets SQL libres. | ROOT uniquement. |

`plg_dataviz__SQL` n’est pas annotée `RoleCrudManageable` : `WFRole` réserve
alors son attribution à ROOT. Sa description porte l’avertissement de lecture
hors Space. Elle exige `plg_dataviz__EDIT`.

Chaque dataset de code ajoute sa propre permission de lecture, par exemple
`plg_tracking__VIEW`. Le moteur la vérifie avant toute exécution. La permission
`plg_dataviz__SQL` ne conditionne que l’**écriture** du dataset, pas la lecture
d’un chart qui l’utilise.

## Jeton de sécurité

`dataviz_sql_token` est défini dans `configuration.php`, sur le modèle de
`cron_token`. Vide, la fonction est désactivée.

- Longueur minimale, comparaison `hash_equals`.
- Jamais journalisé, jamais renvoyé, jamais stocké en session ni en base.
- Champ `password` en haut de l’éditeur, conservé en mémoire seulement.
- Une validation réussie déverrouille la session serveur pendant une heure ;
  le jeton n’est jamais conservé dans le navigateur.
- Exigé pour tout le monde, y compris ROOT.
- Requête HTTP en `POST`, en-tête `X-Dataviz-Sql-Token`, CSRF commun.

Un échec de token est journalisé avec le compte et le Space, sans le secret ni
le SQL.

## Dashboard et rôle requis

`dataviz_dashboards.required_role_id` est nullable. À chaque lecture :

1. vérifier `plg_dataviz__VIEW` sur le Space réel ;
2. si un rôle est requis, vérifier `hasGlobalRole($roleId, $spaceId)` ;
3. ne jamais faire confiance au filtrage du navigateur.

Sans rôle requis, `plg_dataviz__VIEW` suffit pour l’administration. Les comptes
`EDIT` et ROOT peuvent prévisualiser un dashboard hors rôle ; la consultation
publique passe par le composant de page, qui applique la visibilité de la page,
la publication du dashboard puis son rôle, sans exiger `plg_dataviz__VIEW`.
Le rafraîchissement transmet `dashboard_id` et les valeurs ; le serveur relit
le dashboard publié et revérifie le rôle à chaque appel. Aucun jeton de page
n’est émis, donc une dépublication ferme immédiatement l’accès.

Le mode page du moteur n’est utilisé que par le composant de page et le
contrôleur public. Les routes publiques ne donnent accès qu’à des dashboards ;
il n’existe pas de route publique de chart ou de dataset. Un dashboard sans rôle
reste volontairement public via une page visible.

Un test d’intégration avec un compte sans permission vérifie le refus du
catalogue, de l’aperçu d’un chart, des données d’un dashboard, du test SQL et du
dashboard public protégé par rôle et dashboard non publié refusé côté public.

## Paramètres de dashboard et mappings

Un dashboard déclare ses propres paramètres et, pour chaque widget, le mapping
vers le paramètre du dataset du chart. Le chart conserve ses valeurs
comme **valeurs de repli** ; le dashboard les surcharge sans modifier le chart.

```json
{
  "parameters": [
    {"name": "date_begin", "label": "Du", "type": "date", "default": null},
    {"name": "bots", "label": "Robots", "type": "boolean", "default": null}
  ],
  "widgets": [
    {
      "chart_id": 12,
      "bindings": {
        "date_begin": "date_begin",
        "is_bot": "bots"
      }
    }
  ]
}
```

`bindings` se lit **paramètre du dataset → clé du paramètre de dashboard**.

À l’exécution, la valeur effective d’un paramètre de dataset est, dans l’ordre :

1. la valeur courante du paramètre de dashboard ;
2. son éventuelle valeur par défaut ;
3. la valeur enregistrée dans la configuration du chart ;
4. la valeur par défaut déclarée par le dataset.

Règles de validation au moment d’enregistrer un dashboard :

- le chart existe dans le même Space ;
- le dataset du chart est toujours disponible pour le compte ;
- la cible du mapping est un paramètre déclaré par le dataset ;
- la source est un paramètre déclaré par le dashboard ;
- `space_id` ne peut jamais être mappé ;
- une même cible ne peut pas être mappée deux fois dans un widget ;
- les types source et cible doivent être compatibles : identiques, ou `select`
  vers `string`/`number` selon les choix.

Le dashboard ne réécrit pas `dataviz_charts.config_json` : il construit une
copie de la configuration du chart avec les paramètres fusionnés, puis appelle
`ChartQueryEngine::preview()`. Un chart utilisé hors dashboard garde donc ses
valeurs enregistrées.

Les futurs composants de page et le mode consultation transmettront les
valeurs des paramètres après validation serveur ; aucune valeur de paramètre
ne sera interprétée comme un identifiant SQL.

## Tableaux de bord

Un dashboard contient des onglets, des paramètres et des widgets. Chaque
widget pointe un chart du même Space, occupe une largeur de **1 à 12** colonnes
et peut mapper les paramètres de son dataset vers ceux du dashboard.

La validation vérifie : chart et dataset autorisés, onglet cible, paramètres
déclarés, types compatibles, `space_id` interdit, doublons et limites de
taille. Le rendu fusionne les valeurs du dashboard dans la configuration du
chart, puis appelle le moteur de graphique. Le rôle requis est contrôlé par le
serveur ; ROOT et les éditeurs peuvent prévisualiser hors rôle.

L’API est servie sous `/administrator/api/dataviz/dashboards` : liste, lecture,
création, modification, suppression, aperçu de brouillon et données d’un
dashboard enregistré.

### Éditeur de dashboards

La liste affiche les dashboards du Space, leur nombre d’onglets et de widgets,
le rôle requis et la date de modification. L’éditeur reprend la disposition de
l’éditeur de graphiques : panneau gauche à onglets (Général, Onglets,
Paramètres, Widgets), aperçu central et enregistrement explicite.

Les widgets se placent dans une grille de 12 colonnes, dans l’ordre du tableau.
Leur largeur est réglable de 1 à 12 et ils peuvent être rattachés à un onglet.
Les mappings associent chaque paramètre déclaré par le dataset du graphique à
un paramètre du dashboard. L’aperçu appelle l’endpoint de brouillon, qui valide
la configuration et exécute chaque widget ; les erreurs sont isolées par widget.

### Composant de page

Le composant `dataviz.dashboard` est enregistré par le plugin Dataviz. L’éditeur
de page choisit un dashboard publié du Space. Le PHP applique la visibilité de
la page, la publication puis le rôle requis ; le composant Vue reçoit la
configuration, les données initiales et `refresh_enabled`. Le rafraîchissement
des paramètres passe par `POST /dataviz/api/dashboard` avec le `dashboard_id`,
qui relit le dashboard publié, revérifie le rôle et n’exige pas les permissions
d’administration Dataviz.

## Stockage

Trois tables, toutes rattachées au Space :

- `dataviz_datasets` : datasets SQL, SQL, colonnes introspectées et paramètres ;
- `dataviz_charts` : configuration JSON et référence de dataset ;
- `dataviz_dashboards` : onglets, paramètres, widgets, rôle requis et statut de
  publication (`1` publié, `0` non publié, `-1` archivé, `-2` corbeille).

Les datasets de code ne sont pas stockés. `dataviz_charts.dataset_ref` accepte
un identifiant qualifié ou `sql:<id>`, sans clé étrangère.

## Lots et état

| Lot | Contenu | État |
| --- | --- | --- |
| 0. Socle | Extension, schéma, permissions, registre, garde SQL, moteur lecture seule, variables et blocs optionnels, datasets `plg_tracking`, tests. | Livré. |
| 1a. Éditeur de datasets | Écran Dataviz à trois onglets, routes de pleine page, API, jeton de sécurité avec déverrouillage d’une heure, CRUD des datasets SQL, test, paramètres et introspection. | Livré. |
| 1b. Graphiques | ECharts, types, agrégation serveur, aperçu et enregistrement. | Livré. |
| 2a. Socle dashboards | Configuration validée, onglets, paramètres, widgets, largeur 1–12, mappings, API, données, rôle requis et statut de publication. | Livré. |
| 2b. Éditeur dashboards | Liste, éditeur visuel, statut, grille 12 colonnes, largeur 1–12, onglets, paramètres, mappings et aperçu. | Livré. |
| 3a. Composant de page | `dataviz.dashboard`, publication et rôle requis, rafraîchissement public des paramètres sans jeton. | Livré. |
| 3b. Diffusion avancée | Cache, partage par lien, cartes, export, limitation de débit. | Hors périmètre v1. |

## Graphiques

Un graphique porte un dataset, un type (courbe, barres, aire, camembert,
tableau, nombre) et une configuration JSON. `ChartConfig` valide les colonnes,
les agrégations, les opérateurs et la limite contre les métadonnées du
dataset. Les dimensions sont ordonnées (une à trois) : le camembert les rend
en anneaux imbriqués, les types cartésiens prennent la première en axe et les
suivantes en séries colorées, et le tableau groupé ajoute une colonne par
niveau. Une table sans dimension est un tableau brut : le builder sélectionne
les colonnes visibles du dataset, sans `GROUP BY`, et applique seulement les
filtres et la limite. Chaque colonne brute porte sa visibilité, son ordre, son alignement,
son format (nombre, pourcentage, scientifique, devise, durée, date), ses
décimales, son préfixe/suffixe et une mini-barre facultative. L’aperçu propose
une recherche et une pagination côté navigateur. `ChartSqlBuilder` compile l’agrégation ; un dataset `aggregate` est
projeté sans regroupement, un dataset `detail` est agrégé par le serveur.
`ChartQueryEngine` exécute le tout dans `ReadOnlyQueryRunner`.

L’éditeur et la liste utilisent les routes `#/dataviz/charts`,
`#/dataviz/charts/new` et `#/dataviz/charts/{id}/edit`. ECharts est chargé en
import dynamique pour les types qui en ont besoin. L’API est servie sous
`/administrator/api/dataviz/charts` ; `VIEW` suffit pour lire et prévisualiser,
`EDIT` est requis pour écrire. Aucun jeton SQL n’est demandé.

## Éditeur SQL

L’écran **Dataviz** du menu d’administration est organisé en trois onglets :
Datasets, Graphiques et Tableaux de bord. Il liste les datasets du Space
courant. Les datasets de code sont en lecture seule ; un compte qui détient
`plg_dataviz__SQL` peut créer, tester, modifier et supprimer un dataset SQL.
Le jeton est saisi dans un champ mot de passe, conservé en mémoire et transmis
par l’en-tête `X-Dataviz-Sql-Token`. Une validation réussie le mémorise une
heure dans la session serveur, sans stockage navigateur.

L’édition utilise des routes de pleine page (`#/dataviz/datasets/new` et
`#/dataviz/datasets/{id}/edit`) plutôt qu’une modale. Les boutons **Enregistrer**
et **Enregistrer et fermer** partagent la même validation.

L’API est servie sous `/administrator/api/dataviz` et les écritures ne sont
pas enveloppées dans une transaction HTTP : le moteur de lecture ouvre sa
propre transaction `READ ONLY`. Un jeton refusé est journalisé avec le compte
et le Space, jamais avec le secret ni le SQL.

## Vérifications

```bash
php -l <chaque fichier de l’extension>

php src/releases/vdev/vendor/bin/phpunit \
  --configuration src/releases/vdev/phpunit.xml --testsuite unit \
  --filter 'DataViz|SqlGuard|DatasetDefinition|DatasetRegistry|TrackingDatasets'

./docker/dev/php.sh tools/test_db_prepare.php --reset
./docker/dev/php.sh releases/vdev/vendor/bin/phpunit \
  --configuration releases/vdev/phpunit.xml --testsuite integration \
  --filter 'DataViz'
```

Les tests couvrent le garde SQL (dont les commentaires exécutables), les
définitions, le registre, les permissions, l’absence de colonnes sensibles dans
`plg_tracking`, le filtre Space, la lecture seule, la limite de lignes, le
schéma migré, le jeton de sécurité, le statut de publication et l’audience
publique, le cycle dataset, la validation des configurations de graphique, la
compilation SQL et le cycle graphique.

## Limites et points ouverts

- Le SQL libre n’est pas isolé par Space. ROOT assume ce risque en accordant
  `plg_dataviz__SQL`.
- Le moteur ne doit pas être appelé dans une transaction d’écriture :
  `START TRANSACTION READ ONLY` clôt implicitement une transaction ouverte.
- Le jeton de sécurité et la route publique du dashboard n’ont pas de
  limitation de débit dédiée ; un compte autorisé peut enchaîner les requêtes.
- La suppression définitive d’un dashboard exige son passage en corbeille.
- La clé étrangère du rôle requis bloque la suppression d’un rôle référencé,
  mais le message de l’écran des rôles n’est pas encore raccordé.
- Le délai `max_statement_time` est propre à MariaDB ; sur un autre moteur, il
  est ignoré sans casser la requête.
- Les paramètres de dashboard sont reliés aux paramètres de dataset et
  surchargent les valeurs du chart sans les modifier.
- Le cache, le versionnement et la planification sont hors v1.
- ECharts n’est pas encore ajouté au build Core ; il le sera au lot 1, en
  import dynamique.
