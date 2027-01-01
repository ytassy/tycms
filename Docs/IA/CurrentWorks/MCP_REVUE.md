# Revue du serveur MCP après les tests IA

## Objet

Suivre les corrections issues des tests d’une IA connectée au serveur MCP sans
accès aux sources. Ce document ne recopie ni les signatures d’actions ni les
contrats : il renvoie aux sources qui les produisent ou les décrivent.

## Sources de vérité

| Public | Source |
| --- | --- |
| IA connectée | Catalogue d’actions et référence générés par `CoreAutomationActions`, `McpLanguageGuide`, `McpDomainGuide` et `McpLimits`, servis par `tycms.list_actions`, `tycms.reference` et `tycms.list_context`. |
| Mainteneurs | [Serveur MCP](../../MCP.md) pour le protocole, les budgets, les actions de pages et l’audit. |
| Modèle de page | [Éditeur de pages](../../PAGE_EDITOR.md) et [composants de page](../../PAGE_COMPONENTS.md). |
| Branchement humain | Onglet MCP de la page « Assistance IA » ; voir [Assistance IA](../../AI.md). |
| Travail en cours | Ce document. |

Les signatures et les schémas de retour ne doivent pas être recopiés ici. Une
nouvelle règle destinée à l’IA se place dans `McpLanguageGuide` ou
`McpDomainGuide`, une règle de maintenance dans `Docs/MCP.md`, et un point
ouvert dans ce document.

## Corrections livrées

- La route `POST /ai/mcp` est `#[NoTransaction]`. Les échecs de `core::createRole`
  et `core::createGroup` dans le Space racine venaient d’un verrou : la
  transaction de la route retenait la clé étrangère de l’audit vers le Space
  racine, pendant que l’Application isolée demandait un `FOR UPDATE` sur les
  Spaces dans les helpers de rôles et de groupes. La route ne retient plus ces
  verrous ; un test vérifie l’absence de transaction sur la route.
- Les opérations médias ne sont pas annulées par le rollback : la limite est
  documentée dans le guide de l’IA et dans [Serveur MCP](../../MCP.md). Les
  écritures média doivent rester isolées en fin de run.
- Les arguments invalides remontent avec le code `INVALID_ARGUMENT` et leur
  message. Un refus d’accès profond porte `ACTION_FAILED` avec le message
  « Accès refusé. » ; les erreurs inattendues restent génériques et leur cause
  reste dans les journaux. Un code d’erreur public distinct pour ces refus n’a
  pas été ajouté au contrat d’extension.
- Le guide de domaine a été corrigé : statut `-1` archivé et `-2` corbeille,
  maps vides dans `dataJson`, rôles directs, champs d’identité, pages sans
  entrée de menu, nuance entre extensions éditables et extensions réservées à
  ROOT.
- Les lectures de pages exposent `count` et `spaceCount`. `core::listMenus`
  expose le nombre de menus dans `count` et le nombre de Spaces dans
  `spaceCount`.

## À reconfirmer en conditions réelles

- `core::createRole` et `core::createGroup` dans le Space racine avec le compte
  de service de test.
- Un cycle complet `core::getPage` → modification de `dataJson` →
  `core::updatePage` avec la révision lue, puis une écriture avec une révision
  périmée.
- La réception de la nouvelle consigne `initialize` et des nouveaux budgets
  après reconnexion du client MCP.

## Décisions ouvertes

- Fournir un schéma de retour par action dans `list_actions` plutôt que
  `returnType: "array"` seul. Cela demande d’ajouter un contrat de sortie au
  registre, pas une documentation manuelle par action.
- Harmoniser les noms de champs (`snake_case` dans certaines listes,
  `camelCase` dans les lectures détaillées) ou publier une table de
  correspondance officielle. Le choix change le contrat du catalogue.
- Ajouter des actions de modification et de mise à la corbeille des entrées de
  menu, avec contrôle du même Space et de la page publiée.
- Accepter une map TyCMS pour `dataJson` en plus de la chaîne JSON, ou fournir
  un helper documenté de construction sans perte des objets vides. Aujourd’hui
  la chaîne JSON est le seul format sûr.
- Limiter l’arbre renvoyé par `listMedia` au chemin demandé, ou le rendre
  optionnel.
- Réduire ou filtrer `tycms.reference`, dont la taille dépasse parfois la
  capacité d’affichage du client MCP.
- Confirmer le nouveau sens de `listMenus.count` (menus, avec `spaceCount` pour
  les Spaces) et l’ajout de `count`/`spaceCount` à `listPages`.
- Décider si les écritures médias doivent un jour être compensées par le
  serveur MCP. Tant que ce n’est pas fait, la documentation de non-rollback est
  le contrat.
