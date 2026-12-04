# Lot 04 — ACL, ROOT et isolation des Spaces

État : **en cours — aucune conclusion globale**.
Révision analysée : `592753b396ca5170d97b48ee92e8e476735ae532` ; arbre propre
au départ. Depuis le cadrage, seuls les documents Security ont changé.
Analyse et preuves locales autorisées par Yann ; aucune correction applicative
ni opération sur la production. Mettre à jour ce rapport et
[CONTINUATION.md](CONTINUATION.md) après chaque bloc pour permettre la reprise.

## Couverture de travail

| Bloc | Parcours | État / preuve |
| --- | --- | --- |
| Socle | AclHelper, héritage, instances, cache, délégation, politique ROOT | Lu ; 59 tests unitaires/208 assertions réussis sur PHP hôte ; SQL réel non éprouvé |
| Administration | Rôles, groupes, attributions, comptes ROOT | Contrôles de mutation lus ; compléter catalogues et lecture des relations |
| Contenu | Pages, menus, langues, médias, configuration et ressources par Space | À examiner |
| Form | Définitions, versions, réponses, hôtes, soumission et préparation | Frontières lues ; refus inter-Space couverts par nouveaux tests unitaires ; orchestration/concurrence au lot 08 |
| Principaux internes | Comptes de service, MCP, RunSession et jobs | À examiner pour les autorisations ; protocole/budgets aux lots 05/12 |
| Journal et notifications | Lecture par Space, propriétaire, audiences, fan-out et livraison | À examiner pour les autorisations ; transports/confidentialité aux lots 11/13 |
| Catalogues | ACL de catalogue, capacités des jetons, client ROOT | À examiner pour les autorisations ; signatures/archives au lot 14 |

## Constats

[SEC-013](../Findings/Confirmed/SEC-013.md) : le compte auteur bloqué conserve
ses autorisations si ses rôles restent attribués. Chaîne statique et sonde
unitaire ; Yann exige la suspension des exécutions sous le compte bloqué.
Aucune correction réalisée. Le scénario complet reste à exercer au lot 12.

[SEC-014](../Findings/UnderReview/SEC-014.md) : la suppression d'un compte
contrôle ses Spaces MEMBER et groupes, mais omet les Spaces de rôles personnels
sans MEMBER. Elle retire ces rôles par cascade alors que le retrait unitaire
exigerait les droits du Space cible. Lecture statique, politique à décider ;
ne pas présenter la cascade SQL comme reproduite.

## Form et nouveaux tests de frontière

Les WF relisent la définition/réponse et autorisent son Space stocké ; les
permissions de réponse sont séparées de VIEW/EDIT/PUBLISH. Le composant public
vérifie le même Space que la page et signe formulaire/version/hôte/session.
La soumission reconstruit ces identités depuis le jeton ; `FormResponseService`
reste technique et son appelant doit autoriser l'hôte. Aucun autre hôte métier
livré n'a été identifié dans les extensions présentes.

`AuthorizationBoundaryTest` est ajouté à la suite unitaire normale : **30 cas**
de refus direct sans ROOT, refus inter-Space Form/réponses et détail de journal,
avec un témoin de lecture autorisée. Les vrais WF et helpers de lecture sont
exécutés, seul le stockage et le calcul des droits de la fixture sont simulés.
Les refus précèdent lecture de contenu sensible, écriture et lancement de worker.

## Socle et délégation examinés

- `AclHelper::contextHasGlobalPermission()` ne reconnaît ROOT que dans les
  attributions globales du Space 1 ; ROOT ne donne pas les autres permissions.
  Les instances sont filtrées par type/ID et espaces ancêtres ; une ACL objet
  n'entre pas dans les permissions globales.
- Le cache des attributions est propre au compte dans la requête ; les mutations
  de comptes appellent `invalidateUser()`. Le catalogue des permissions est
  distinct : ne pas considérer cette invalidation comme un rechargement des rôles.
- `WFRole` relit le rôle, ses permissions et ses espaces d'attribution ; les
  changements exigent permission détenue et délégable sur chaque espace.
  `RoleAdminHelper` protège les rôles ROOT et les affectations implicites.
- `WFUserGroup::validateRoleIds()` verrouille les rôles et leurs permissions,
  contrôle ajout **et** retrait ; le changement de parent contrôle les droits
  du parent. `UserGroupAdminHelper` relit la chaîne des parents pour ROOT.
- `WFAdminUser` utilise la ressource et les trois Spaces réels de l'attribution,
  relit les permissions à déléguer, protège les comptes ROOT et invalide leur
  cache après mutation. La lecture fine des relations reste à compléter.
- `RoleAdminHelper::assertRootAssignmentAllowed()` lit sans verrou ; son
  commentaire contredit le contrat général de verrouillage de ROLES.md.
  Les chemins WF de délégation examinés prennent leurs verrous avant l'appel ;
  les autres appelants internes restent à suivre avant de conclure à une course.

## Vérifications et limites

Commande exécutée :

```bash
php src/releases/vdev/vendor/bin/phpunit --configuration src/releases/vdev/phpunit.xml --testsuite unit --filter 'AclHelperTest|ObjectAclDelegationTest|RootPermissionPolicyTest|InitialRolePermissionsTest|RootOrmSerializationTest' --do-not-cache-result
```

Résultat : **59 tests, 208 assertions, aucun échec**, une dépréciation PHPUnit
signalée. PHP hôte 8.5.4. Les tests simulent les accès SQL ; ils couvrent les
contrats exercés, pas la concurrence réelle ni tous les WF.
La même sélection via `docker/dev/test.sh` n'a pas démarré : accès au socket
Docker refusé. Aucun environnement démarré/modifié pour contourner cette limite.

Nouveaux tests et sonde exécutés ensemble : **33 tests, 134 assertions**, aucun
échec. La dépréciation est celle de `--do-not-cache-result` dans PHPUnit 13 ;
utiliser désormais `--do-not-record-test-run-history`. La sonde de trois cas
reste hors suite normale dans Evidence/LOT-04, car elle caractérise SEC-013.
Les bases réelles, les paramètres d'hébergement et les permissions configurées
en production ne sont pas examinés. Les tests à sélectionner sont ceux du
contrat concerné, en priorité sans SQL ni navigateur.

## Reprise immédiate

Socle et Form lus, nouveaux tests et SEC-013 conservés. Poursuivre
journal/notifications et catalogues, compléter contenu et relations de comptes.
MCP : vérifier les ACL réelles, en tenant compte du contrat existant : le Space
du jeton est **un défaut d'exécution**, pas une restriction aux ressources de
ce seul Space (`MCP_AGENTIQUE.md`). Corriger le cadrage qui l'a décrit borné.
