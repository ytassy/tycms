# Serveur MCP

Le serveur MCP expose TyCMS à une IA externe par un endpoint HTTP unique :
`POST /ai/mcp`, en JSON-RPC 2.0 sur le transport Streamable HTTP. La route est
technique, sans préfixe de langue, sans session ni CSRF : elle authentifie
l’appelant par un jeton d’API de compte de service. L’extension Automatisation
doit être active.

La page « Assistance IA » de l’administration présente la configuration et les
exemples de branchement dans son onglet « MCP » (voir [Assistance IA](AI.md)).
La conception et l’historique du chantier restent dans
[le chantier MCP](IA/ArchivedWorks/MCP_AGENTIQUE.md).

## Compte de service et jeton

Un compte de service est une ligne `users` de type `service`, sans connexion
interactive. Il porte ses groupes, rôles et permissions comme un compte
ordinaire. Sa création et ses jetons se gèrent dans **Comptes de service**,
réservé à ROOT.

Chaque jeton est associé à un compte de service et à un Space d’exécution
obligatoire. Il est affiché une seule fois, haché en SHA-256 côté serveur,
expire facultativement et se révoque. Le client le présente uniquement dans
l’en-tête `Authorization: Bearer <jeton>`. Le serveur n’utilise pas OAuth.

La chaîne d’autorisation reste la chaîne commune : jeton → compte → groupes →
rôles → permissions. Les actions revérifient leurs droits sur le Space réel de
la ressource ; le serveur MCP ne contourne ni les ACL ni les Space.

## Protocole et outils

Le serveur annonce le protocole `2025-06-18` et accepte `2025-03-26` et
`2024-11-05`. Seules les méthodes `initialize`, `ping`, `tools/list` et
`tools/call` sont servies ; les notifications sont acceptées sans corps
(HTTP 202). La capacité annoncée est `tools` uniquement, sans ressources ni
prompts.

`initialize` renvoie un champ `instructions` produit par
`McpLanguageGuide::instructions()`. Ces consignes sont lues à l’ouverture de la
connexion et rappellent la limite de sortie effective : un client déjà connecté
doit se reconnecter pour recevoir une version modifiée.

| Outil | Rôle |
| --- | --- |
| `tycms.run` | Exécute un programme du langage TyCMS (`source`, `input` facultatif) et renvoie `status`, `output`, `message` et `diagnostics`. |
| `tycms.list_actions` | Liste résumée des actions non externes : identifiant, libellé, description, effet, type de retour et droits. |
| `tycms.get_actions` | Détail d’une ou plusieurs actions demandées par `ids` (vingt au maximum) : paramètres, exemple d’appel, schéma de retour et permissions. |
| `tycms.list_context` | Variables `$input`, `$principal`, `$space` et `$run`, style d’appel, Space courant et budgets effectifs. |
| `tycms.reference` | Référence du langage, des fonctions et du modèle du site, sans le catalogue détaillé d’actions ; le paramètre facultatif `section` en limite la réponse, dont la section `extensions`. |
| `tycms.ping` | Vérifie la connexion. |

Le programme contient une fonction `main()` et appelle des actions avec des
arguments strictement positionnels. Le langage n’est ni PHP, ni JavaScript, ni
SQL ; il n’a ni shell, ni système de fichiers, ni `eval`. Les données
volumineuses passent par `input` plutôt que par le source. Les noms d’outils
peuvent être préfixés ou normalisés par le client MCP ; leurs descriptions
restent la référence.

Les paramètres et retours d’action utilisent le vocabulaire du langage :
`map` et `list` désignent des tableaux, le type d’exécution restant `array`.
Chaque action expose dans `tycms.get_actions` un `returnSchema` qui décrit les
champs de son retour avec ce même vocabulaire ; `returnType` reste le type
général dans la liste résumée.
Les noms du contrat d’action sont en `camelCase`. Les payloads partagés avec
l’administration sont projetés par les actions (`PagePayload`, `RolePayload`,
`GroupPayload`, `UserPayload`) ; les API HTTP d’administration conservent
leurs noms internes.

## Catalogue et effets externes

`McpToolCatalog` retire du catalogue les actions d’effet `FunctionEffect::EXTERNAL`,
et `McpCodeRunner` les retire aussi du catalogue de compilation et du
dispatcheur. Sont exclus les envois d’e-mails et de notifications, Telegram,
Slack, Discord, les écritures Google Sheets et Google Agenda. Les **lectures**
Google Sheets et Google Agenda, ainsi que `ical::listEvents`, restent
accessibles.

Pour le compte et le Space du jeton, chaque action du catalogue porte
`allowed` et `missingPermissions`. Ces champs guident l’IA avant l’appel ; le
dispatcheur revérifie les permissions à l’exécution.

## Actions de pages

Les actions suivantes réutilisent `WFPage` : mêmes permissions, validation,
purification HTML, historique et contrôle de révision que l’éditeur.

| Action | Effet | Contrat |
| --- | --- | --- |
| `core::listPages(spaceId)` | lecture | Index des pages lisibles ; `spaceId` à 0 pour tous les Spaces accessibles. |
| `core::getPage(pageId)` | lecture | Page courante : métadonnées, `revision`, `rawHtml`, `rawScss` et `dataJson`. |
| `core::createPage(...)` | écriture | Crée une page dans un Space ; `dataJson` porte le document v3 d’une page de type 2. |
| `core::updatePage(...)` | écriture | Remplace tous les champs ; la `revision` lue par `getPage` est obligatoire. |
| `core::setPageStatus(pageId, status)` | écriture | `1` publiée, `0` dépubliée, `-1` archivée, `-2` corbeille. |
| `core::deletePage(pageId)` | écriture | Suppression définitive d’une page en corbeille (`-2`). |

Le document v3 est accepté dans `dataJson` soit comme **chaîne JSON**, soit
comme map TyCMS. La chaîne préserve exactement les objets vides (`props`,
`zones`, `sizes`) que le langage ne distingue pas des tableaux vides ; la map
est convertie côté serveur avant la validation. `getPage` renvoie la chaîne et
`updatePage` accepte l’une ou l’autre forme après modification. `rawHtml` sert aux
pages de type 1, réservées à ROOT. `listPageHistory` et `readPageVersion`
restent disponibles pour les versions.

Dans une map TyCMS, un `props` vide s’écrit `[]` et le serveur le reconstruit
en `{}` selon le schéma du composant ; `items` vide reste `[]`. `json::encode`
encode tout tableau vide en `[]` : pour une chaîne `dataJson`, écrire le JSON
littéral avec `{}`, ou fournir directement la map.

Pour les composants, `core::listPageComponentDefinitions()` donne la liste
résumée des types, puis `core::getPageComponentDefinitions(types)` fournit le
`propsSchema`, les valeurs par défaut, les zones et le schéma commun de
`props.common`. Les clés et les schémas des composants suivent le stockage
JSON/PHP de la page (`snake_case`, JSON Schema `object`/`array`), distincts du
vocabulaire `map`/`list` du langage. Le détail du modèle et des limites est
dans [l’éditeur de pages](PAGE_EDITOR.md) et
[les composants de page](PAGE_COMPONENTS.md).

Les styles communs ont aussi leur propre section compacte,
`tycms.reference(section="pageStyles")` : elle donne les champs de
`props.common.style` (bordures, alignements, couleurs, espacements, fonds) sans
charger de définition de composant. La référence précise que `text_align`
centre aussi les images et que les bordures de carte s’appliquent aux colonnes
ou lignes parentes, plutôt que par du SCSS personnalisé.

Les actions de page demandent `PAGE_READ` ou `PAGE_CRUD` sur le Space
d’exécution du jeton, puis `WFPage` contrôle le Space réel de la page. La
modification exige tous les champs de la page ; une écriture concurrente est
refusée par la révision. La création accepte les valeurs par défaut des champs
facultatifs.

## Budgets

Le serveur MCP a son propre profil de budgets, lu dans `configuration.php`.
Les valeurs par défaut sont définies dans `configuration.base.php` :

| Propriété | Défaut | Plafond |
| --- | --- | --- |
| `mcp_max_source_bytes` | 128 Kio | 256 Kio |
| `mcp_max_run_seconds` | 45 s | 45 s |
| `mcp_max_loop_iterations_per_loop` | 50 000 | 50 000 |
| `mcp_max_loop_iterations` | 200 000 | 200 000 |
| `mcp_max_call_depth` | 64 | 64 |
| `mcp_max_action_calls` | 1 000 | 1 000 |
| `mcp_max_output_bytes` | 4 Mio | 8 Mio |

`McpLimits::fromConfiguration()` applique ces valeurs, ramène les valeurs hors
borne au maximum et remplace une valeur absente ou invalide par le défaut. Les
autres plafonds du moteur (jetons, chaînes, tableaux) suivent les valeurs du
profil MCP. La taille de sortie est mesurée sur la sérialisation de la valeur
renvoyée par `main()` avant le commit : un dépassement annule le run et le
classe en `OUTPUT_TOO_LARGE`. Les valeurs effectives sont reprises dans
`tycms.reference`, `tycms.list_context`, `GET /ai/mcp/guide` et
`GET /ai/mcp/reference`.

Le document de page reste limité par `page_max_size` (1 Mo par défaut, 5 Mo au
maximum absolu) ; une page peut donc nécessiter d’augmenter
`mcp_max_output_bytes` pour être relue en entier.

## Documentation servie

`GET /ai/mcp/guide` et `GET /ai/mcp/reference` renvoient le guide et la
référence en Markdown. Elles acceptent une session ROOT ou le jeton d’API,
jamais une session ordinaire. La référence décrit le langage, les fonctions
standard et le modèle du site, avec les budgets effectifs ; elle ne recopie pas
le catalogue d’actions.

La référence est disponible pour l’agent par `tycms.reference`. Le catalogue
d’actions est servi séparément par `tycms.list_actions` (liste résumée) et
`tycms.get_actions` (détail des actions choisies) ; `tycms.list_context` donne
les variables et budgets. La référence peut aussi contenir une section
`extensions` avec les règles statiques publiées par les extensions actives via
`IAutomationMcpDocumentationProvider`
([développer une extension](EXTENSIONS.md#fournir-de-la-documentation-mcp)) ;
ces sections ne sont pas ajoutées aux consignes d’initialisation.

## Transaction et effets persistants

Un run exécute son code dans une transaction propre à son Application isolée :
un succès valide les écritures en base, `fail()` ou une erreur les annule. La
route MCP elle-même est `#[NoTransaction]` ; l’audit est validé sur une autre
connexion et ne doit pas retenir de verrou pendant l’exécution.

Les opérations médias écrivent sur le disque : elles ne sont pas annulées par
le rollback. Un programme qui crée ou déplace des fichiers doit donc les isoler
en fin d’exécution, ou dans un run séparé, et prévoir un nettoyage.

## Audit et limites

Chaque exécution `tycms.run` est inscrite dans `mcp_executions` avec le
`token_id`, le compte, le Space, le statut, la durée, les compteurs, le hash
de la source et des représentations bornées de l’entrée et de la sortie. La
source complète n’est pas conservée. Un plafond de 120 exécutions par minute et
par jeton est appliqué ; le comptage s’appuie sur les exécutions enregistrées.

Les échecs d’authentification et de plafond sont journalisés avec des codes
stables du canal `automation`, sans jeton, source ni contenu utilisateur.

Voir [l’architecture](ARCHITECTURE.md), [la sécurité HTTP](PLUGIN_SECURITE.md),
[les journaux](LOGGING.md) et [les comptes de service](USERS.md#comptes-de-service).
