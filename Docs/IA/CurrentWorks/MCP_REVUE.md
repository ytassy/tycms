# Revue du serveur MCP après les tests IA

## Objet

Suivre les corrections issues des tests d’une IA connectée au serveur MCP sans
accès aux sources. Ce document ne recopie ni les signatures d’actions ni les
contrats : il renvoie aux sources qui les produisent ou les décrivent.

## Sources de vérité

| Public | Source |
| --- | --- |
| IA connectée | Définitions d’action (paramètres, schéma de retour), `McpLanguageGuide`, `McpDomainGuide` et `McpLimits`, servis par `tycms.list_actions`, `tycms.get_actions`, `tycms.reference` et `tycms.list_context`. |
| Mainteneurs | [Serveur MCP](../../MCP.md) pour le protocole, les budgets, les actions de pages et l’audit. |
| Modèle de page | [Éditeur de pages](../../PAGE_EDITOR.md) et [composants de page](../../PAGE_COMPONENTS.md). |
| Branchement humain | Onglet MCP de la page « Assistance IA » ; voir [Assistance IA](../../AI.md). |
| Travail en cours | Ce document. |

Les signatures et les schémas de retour ne doivent pas être recopiés ici. Une
nouvelle règle destinée à l’IA se place dans `McpLanguageGuide` ou
`McpDomainGuide`, une règle de maintenance dans `Docs/MCP.md`, et un point
ouvert dans ce document.

## État actuel

- La route `POST /ai/mcp` est `#[NoTransaction]`. Les échecs de `core::createRole`
  et `core::createGroup` dans le Space racine venaient du verrou pris par la
  transaction de la route ; un test vérifie l’absence de transaction. La
  création et la suppression d’un rôle et d’un groupe dans le Space racine ont
  été validées avec le compte de service réel.
- Les écritures médias ne sont pas annulées par le rollback : la limite est
  documentée dans le guide de l’IA et dans [Serveur MCP](../../MCP.md).
- Les arguments invalides remontent avec `INVALID_ARGUMENT` et leur message ;
  un refus d’accès profond porte `ACTION_FAILED` avec « Accès refusé. ». Les
  erreurs inattendues restent génériques et leur cause reste dans les journaux.
- Le guide de domaine est corrigé sur les statuts, les maps vides, les rôles
  directs, les champs d’identité, les pages sans entrée de menu et les types
  d’extensions.
- `core::listPages` expose `count` et `spaceCount`. `core::listMenus` compte les
  menus dans `count` et les Spaces dans `spaceCount` ; ce sens est confirmé.
- Actions de menu ajoutées : `core::updateMenuItem`, `core::setMenuItemStatus`
  et `core::moveMenuItem`, avec la suppression d’une entrée en corbeille.
- `dataJson` accepte une chaîne JSON ou une map TyCMS ; les objets vides sont
  reconstruits avant la validation de la page.
- `listMedia` limite l’arbre au dossier demandé pour l’action MCP.
- `tycms.reference` accepte le paramètre facultatif `section`.
- Le contrat d’action est harmonisé : paramètres et champs de retour en
  `camelCase`, types `map`/`list` dans les définitions, projections
  `PagePayload`, `RolePayload`, `GroupPayload` et `UserPayload`. Les API HTTP
  d’administration restent inchangées.

## Décisions de contrat

- Le schéma de retour est porté par `AutomationActionDefinition`, pas par une
  table séparée dans la couche MCP. `returnType` reste le résumé scalaire.
- Toutes les actions reçoivent un schéma. Le schéma est documentaire ; les
  tests automatiques vérifient sa structure et, pour les actions exécutées en
  test, la conformité de la sortie. Cette vérification n’a jamais lieu dans le
  serveur en production.
- `tycms.list_actions` devient une liste courte. Un nouvel outil
  `tycms.get_actions` donne le détail d’une ou plusieurs actions demandées par
  leur identifiant. La liste complète des actions n’est pas recopiée dans
  `tycms.reference`.
- Les noms des paramètres et des champs de retour des actions passent en
  `camelCase` pour tout le contrat du langage. Les noms internes de la base et
  des formulaires restent en `snake_case`. Les définitions sont partagées par
  V1 et V2 ; V1 reste dépréciée et suit le nouveau contrat.
- Les payloads partagés avec l’administration sont projetés dans les actions ;
  les WorkFlows et les API HTTP gardent leurs noms internes.
- Le vocabulaire du contrat suit le langage : `map`, `list`, `int`, `float`,
  `string`, `bool`, `date`, `null`, `mixed`. Le moteur n’est pas modifié : une
  map et une liste restent des tableaux à l’exécution. Les types `array` des
  paramètres d’action sont remplacés par `map` ou `list` selon leur sens.
- Le modèle de page et les propriétés des composants ne font pas partie de
  cette refonte : leurs clés `snake_case` restent le contrat de l’éditeur.

### Renommages appliqués

| Zone | Noms actuels | Cible |
| --- | --- | --- |
| Pages (`listPages`, `listPageHistory`, `createPage`, `updatePage`) | `space_id`, `user_defined`, `access_edit_role_id` | `spaceId`, `userDefined`, `accessEditRoleId` |
| Rôles | `space_id`, `space_title`, `user_defined`, `technical_name`, `can_edit_details`, `assignment_notice`, `can_edit`, `can_delete` | `spaceId`, `spaceTitle`, `userDefined`, `technicalName`, `canEditDetails`, `assignmentNotice`, `canEdit`, `canDelete` |
| Groupes | `space_id`, `space_title`, `parent_id`, `technical_name`, `role_ids`, `can_edit`, `can_assign_roles`, `assignment_notice`, `can_delete` | `spaceId`, `spaceTitle`, `parentId`, `technicalName`, `roleIds`, `canEdit`, `canAssignRoles`, `assignmentNotice`, `canDelete` |
| Espaces de groupes | `can_create`, `can_assign_roles` | `canCreate`, `canAssignRoles` |
| Rôles de groupes | `space_id` | `spaceId` |
| Utilisateurs : groupes | `space_id` | `spaceId` |
| Utilisateurs : rôles | `space_id`, `target_space_id` | `spaceId`, `targetSpaceId` |
| Google Sheets | `row_count`, `column_count` | `rowCount`, `columnCount` |
| Google Agenda | `html_link` | `htmlLink` |
| iCal | `all_day` | `allDay` |

### Renommages appliqués — paramètres

| Actions | Noms actuels | Cible |
| --- | --- | --- |
| Google Sheets | `spreadsheet_id`, `sheet_id`, `value_render_option`, `value_input_option`, `key_column`, `key_value`, `row_index` | `spreadsheetId`, `sheetId`, `valueRenderOption`, `valueInputOption`, `keyColumn`, `keyValue`, `rowIndex` |
| Google Agenda | `calendar_id`, `event_id`, `time_min`, `time_max`, `max_results`, `time_zone`, `send_updates` | `calendarId`, `eventId`, `timeMin`, `timeMax`, `maxResults`, `timeZone`, `sendUpdates` |
| iCal | `days_max`, `days_min`, `filter_keyword`, `filter_keyword_no`, `time_zone`, `max_results` | `daysMax`, `daysMin`, `filterKeyword`, `filterKeywordNo`, `timeZone`, `maxResults` |

## Plan de refonte

1. **Schéma dans les définitions** : ajouter `returnSchema` à
   `AutomationActionDefinition`, y déplacer les formes, couvrir toutes les
   actions, ajouter les tests de structure et de couverture.
2. **Catalogue lisible** : `tycms.list_actions` compact, `tycms.get_actions`
   détaillé pour une ou plusieurs actions, référence sans liste complète,
   consignes et documentation mises à jour.
3. **Validation des sorties** : ajouter un validateur réservé aux tests et
   l’utiliser dans les tests d’intégration, avec les mocks nécessaires pour
   Google, iCal et Form.

## Points à trancher

- Décider si les écritures médias doivent un jour être compensées par le
  serveur. Tant que ce n’est pas fait, la documentation de non-rollback est le
  contrat.

## Chantier suivant prioritaire

Le modèle de page et les propriétés des composants sont un contrat majeur pour
les IA, qui travaillent beaucoup sur les pages. Ils restent hors de la refonte
du contrat d’action pour l’instant, mais ils doivent être repris ensuite avec
le même soin : noms, schémas, documentation et tests. C’est un point à ne pas
oublier.
