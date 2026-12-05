# Lot 12-MCP — Jetons de service et exécution de code

Passage ciblé de détection terminé sur la révision
`52c6c00668ec3296541c1e1e169332f9da38ad7e`. Confirmation et correction différées.
Le diff de `src` depuis la révision du lot 06 est vide.

| Fiche | Piste | Limite de la preuve |
| --- | --- | --- |
| [SEC-024](../Findings/UnderReview/SEC-024.md) | Échéance d'un jeton stockée en UTC et interprétée dans le fuseau PHP | Effet conditionné au fuseau PHP effectif. |
| [SEC-025](../Findings/UnderReview/SEC-025.md) | E-mail de bienvenue synchrone depuis une action `write` | Requiert les droits de création de compte et un transport actif. |
| [SEC-026](../Findings/UnderReview/SEC-026.md) | Modifications médias immédiates hors rollback SQL | Requiert les droits médias. Effet sur l'intégrité après échec. |

## Identité et droits

- `AutomationMcpController` et `WFAutomationMcp` délèguent le POST à
  `McpProtocol::handle()`. Validation du Bearer, résolution par empreinte et
  contrôle du compte de service actif précèdent le dispatch. Aucune identité
  du navigateur n'entre dans ce choix. Les deux GET documentaires acceptent
  aussi une session ROOT. Les notifications JSON-RPC valides retournent 202
  sans appeler d'outil. Les cinq outils sont sélectionnés par nom dans le
  protocole. Seul `tycms.run` passe un programme à l'interpréteur.
- Chaque nouvelle requête authentifiée relit le jeton et le compte. La
  révocation après admission d'une requête en cours n'est pas recontrôlée par
  action. Le chemin de résolution met à jour `last_used_at` avant la
  vérification du statut du compte. L'effet des verrous sur révocation et
  requêtes concurrentes reste à établir.
- `McpCodeRunner` injecte une Application distincte avec une RunSession
  portant l'identité du compte et son Space par défaut. La recherche d'appelants
  dans `src/releases/vdev` retrouve le point d'entrée de `McpProtocol`.
  `RegistryActionDispatcher` vérifie les permissions déclarées dans le Space
  d'exécution. Les WF échantillonnés (comptes, pages, médias) contrôlent le
  Space de la ressource ou celui de l'opération. Le Space du jeton reste un
  défaut d'exécution conformément au guide. Les droits particuliers de toutes
  les actions d'extension restent à examiner dans leurs lots.

## Effets et transactions

`McpToolCatalog`, `AutomationFunctionCatalog` et `RegistryActionDispatcher`
filtrent `external` lors de la présentation, de la compilation et du dispatch.
Cette protection porte sur la déclaration des actions. Les effets indirects
observés sur le SMTP et le disque sont dans SEC-025/026. L'action de lecture
iCal est également une requête réseau. Le contrat iCal borne cette lecture
aux flux publics avec contrôle d'adresse et sans redirection. Reprendre
IcalFetcher et sa garde réseau au lot 11 avant toute conclusion sur ce chemin.
Vérifier au lot 13 les livraisons différées produites par les événements métier.
Requalifier aussi le périmètre des effets réseau de MCP si cette lecture iCal
est censée être exclue.

Le guide MCP indique une annotation `NoTransaction` sur le POST. Elle n'est
pas présente dans le contrôleur à cette révision. `ApplicationRouteRunner`
ouvre donc la transaction HTTP, tandis que `McpCodeRunner` en ouvre une autre
pour les actions, sur une connexion distincte. Le commit des actions précède
la finalisation de la ligne d'audit, qui utilise la connexion HTTP. Une
défaillance de finalisation peut donc désaligner l'issue retournée, la trace
et l'état métier. Le comportement avec erreur SQL, timeout ou requêtes
concurrentes reste à qualifier. Le rollback de l'une des connexions ne
couvre pas les écritures de l'autre. Le contrat d'atomicité doit préciser les
effets SQL, les fichiers et les transports distants.

## Budget et confidentialité

- Le plafond de 120 par minute interroge le nombre de lignes d'exécution pour
  le jeton et précède le dispatch. Les requêtes qui ne créent pas de ligne
  ne consomment pas ce quota. Elles peuvent recevoir 429 si le compteur est
  déjà au plafond. L'admission et l'insertion ne forment pas une réservation
  atomique explicite. Le verrou potentiel de la mise à jour du jeton et
  l'instantané SQL imposent de vérifier la sémantique avant de conclure sur
  une concurrence ou sur le débit réel.
- `Limits` et `ValueTools` bornent notamment la source compilée (64 Kio),
  les opérations, les appels d'action et la taille unitaire des valeurs.
  Le budget de l'interpréteur est de 10 s avec des contrôles coopératifs.
  La limite de durée citée dans le guide ne constitue pas un délai garanti
  pour le bootstrap, une requête SQL ou un handler bloquant. Le corps HTTP
  est lu et peut être décodé dans `WebRequest` avant l'authentification.
  Les limites du serveur et le volume cumulé des valeurs restent à vérifier.
  La reprise HTTP suit cette frontière dans
  [SEC-049](../Findings/UnderReview/SEC-049.md).
- Le JSON-RPC envoie `Cache-Control: no-store`. Les documents GET passent
  par FileResponse avec des noms fixes. Le contrat de cache des téléchargements
  privés rejoint DOC-003 et [SEC-048](../Findings/UnderReview/SEC-048.md).
  Le WAF est exempté au niveau du contrôleur. Les contrôles
  d'authentification, de format et de permission restent actifs.
  L'écart de validation d'`Origin` sur le POST est dans
  [SEC-050](../Findings/UnderReview/SEC-050.md).
- `mcp_executions` conserve le hash de source, l'entrée, la sortie, le
  diagnostic et l'identité de service. Les entrées, sorties et diagnostics
  peuvent porter du contenu fourni par le client ou lu par une action.
  Aucune purge dédiée ni interface de lecture n'a été retrouvée dans les
  références à cette table. La suppression du compte cascade sur les traces,
  contrairement à celle du jeton. Vérifier la rétention, l'accès aux bases
  et sauvegardes et la présence de données sensibles au lot 13.

## Vérifications et reprise

Lecture statique du contrôleur, du WF, des outils, du helper de jeton, du
runner, du dispatcher, des limites, de la migration et des chemins métiers
cités dans les fiches. Recherche Git des appelants et des usages de
`mcp_executions`. Les tests existants ont été inventoriés : transport et
audit de run, refus d'une action directement `external`, accès aux documents
et primitives de hachage. Ils ont été laissés à leur révision et n'ont pas
été exécutés pendant cette détection. Aucun test actif, base SQL, envoi
SMTP, accès iCal ou serveur de production sollicité.

Contrôles du dossier d'audit réussis (`git diff --check`, 145 liens locaux
dans les neuf documents touchés et unicité des trois fiches dans le registre).

Point suivant : 12-jobs, notamment notifications enfilées par les événements,
identité et révocation entre l'enfilement et l'exécution, réservation, reprise
et idempotence. Les vérifications spécifiques à MCP restent dans les fiches
et les limites ci-dessus.
