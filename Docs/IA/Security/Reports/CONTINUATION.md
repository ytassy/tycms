# Point de reprise de l'audit

## Instruction active

**Mode : détection seule. Les passages ciblés 05-D et 06-D sont terminés** ;
lire [LOT-05](LOT-05.md) et [LOT-06](LOT-06.md) pour la couverture et les limites.
La demande courante est de poursuivre l'audit et de maintenir les documents
au fil du travail pour permettre une reprise en cas de coupure de quota.
Le passage ciblé **12-MCP-D est terminé**, avec couverture consignée dans
[LOT-12-MCP](LOT-12-MCP.md). Le prochain passage est **12-jobs-D**, puis 08-Form.
La confirmation reste une session distincte que Yann peut confier à une autre IA.

Ne pas écrire ni lancer de nouveaux tests, sondes ou environnements pendant D.
Lire les contrats et suivre les protections avant de créer une piste ; fournir
les étapes minimales pour la confirmer ou la réfuter. Les preuves acquises
restent conservées. Pas de correction ni accès actif à la production.

Révision de reprise : `52c6c00668ec3296541c1e1e169332f9da38ad7e`. Le diff de
`src` depuis la révision du lot 06 (`8fd311b`) est vide. Ces passages n'ont
changé que les documents de l'audit et le relevé de sources du lot 06.
Les rapports précisent les blocs déjà lus ; ne pas tout relire ni réexécuter
les anciennes preuves pour reprendre. Voir aussi les limites du lot 04.

## Décisions et file de confirmation

| Fiche | État à respecter | Action suivante |
| --- | --- | --- |
| [SEC-013](../Findings/Confirmed/SEC-013.md) | Défaut déjà étayé : le blocage doit suspendre les scénarios auteur ; aucun correctif | À traiter dans une phase de correction distincte ; parcours complet non testé |
| [SEC-014](../Findings/AcceptedRisks/SEC-014.md) | Yann conserve les conditions de suppression et leur effet global sur les autres rôles | Ne pas demander de nouveau ce choix ni étendre les contrôles de suppression |
| [SEC-015](../Findings/UnderReview/SEC-015.md) | Nouvelle piste : réglages d'inscription pouvant transmettre des permissions non détenues | Priorité de confirmation : R/G non ROOT, acteur SPACE_ADMIN sans P, création d'un compte contrôlé ; scénario dans la fiche |
| [SEC-016](../Findings/UnderReview/SEC-016.md) | Nouvelle piste : détachement du parent et retrait de droits hérités ; parentId omis devient 0 dans l'action | Qualifier le contrat de retrait puis confirmer WF/action ; scénario dans la fiche |
| [SEC-017](../Findings/UnderReview/SEC-017.md) | Nouvelle piste : contrôle ROOT non verrouillé avant attribution automatique d'un rôle | Concurrence avec conversion par un ROOT ; préconditions/verrous SQL explicités, pas de reproduction |

Une fiche UnderReview n'est pas une faille confirmée. Garder la nature des
preuves et les protections limitant l'impact. Aucun déplacement en Confirmed
sur la seule base d'un niveau de confiance ou d'un test simulant le contrôle
manquant. Les tests de SEC-013 caractérisent l'autorisation indésirable et
restent hors suite normale ; ne pas en faire des tests d'acceptation conformes.

## Recherche effectuée et compléments différés

- Révocations/caches : lus dans AclHelper, WFRole/WFUserGroup,
  RegistryActionDispatcher, McpCodeRunner et JobWorker. La fenêtre par
  requête/tick est distinguée d'une autorisation durable ; aucun maintien
  inter-requêtes démontré. Les variantes bloqué/cache restent dans SEC-013.
- E-mails déjà enfilés : fabriques sans principal/identité, défaut none ;
  le blocage de l'auteur ne suspend pas ces effets déjà acceptés. La politique
  d'annulation des pending n'est pas décidée. Détails et sources dans SEC-013.
- Attributions automatiques : ROOT déjà présent refusé ; chemin des groupes
  verrouillé ; rôles directs lus sans verrou, piste SEC-017. Attention aux
  verrous de FK/jointure vers spaces : ils peuvent réfuter une course naïve.
- Contenu : collage/sauvegarde, aperçus/canevas, historique, parents/ordre des
  menus et déplacement média lus. Pas de nouvel accès inter-Space établi ;
  le rapport détaille les protections et les limites par chemin.

Les confirmations SQL, concurrence, orchestration HTTP/CRON et l'hébergement
restent non vérifiés. Ne pas les lancer pour finir artificiellement une phase D.
Le passage ciblé terminé ne clôture ni les fiches ni le lot de sécurité entier.

## Résultats 05-D / 06-D et reprise immédiate

SEC-018 est enregistré : récupération globale utilisant SMTP/modèle/domaine
du Space demandeur, administrable localement. Chaîne statique suivie, aucun
message ni changement de mot de passe effectué. Priorité à sa confirmation
dans une autre session, avec transport en mémoire et comptes factices.

SEC-019 suit la persistance session → e-mail → récupération ; SEC-020 la
limitation des échecs de connexion non repérée ; SEC-021 la révocation après
changement administratif du mot de passe ; SEC-022 la modification d'e-mail
sous USERS_CRUD pouvant permettre une récupération sans USERS_ADMIN.
La synthèse Mon compte / jetons est terminée dans LOT-05. Ordre de confirmation
proposé : SEC-018 puis SEC-022, SEC-021, SEC-019 et SEC-020. Toutes ces pistes
restent UnderReview, sans test actif ni décision de correction.

Le [lot 06](LOT-06.md) a suivi les gestionnaires SQL/PHP, l'identité HTTP,
la rotation et la révocation, RunSession et l'état navigateur des scénarios.
[SEC-023](../Findings/UnderReview/SEC-023.md) est une nouvelle piste : une ligne
SQL inactive est chargée et rafraîchie avant sa purge ; clé déjà connue et ligne
encore présente nécessaires. Aucune réutilisation SQL effectuée. Les variantes
PHP/compte bloqué et changement administratif restent SEC-013/021.

Le [lot 12-MCP](LOT-12-MCP.md) couvre l'identité, les outils, les protections
au dispatch, les effets SQL/SMTP/médias, le quota et la trace d'exécution.
SEC-024 (échéance des jetons), SEC-025 (bienvenue synchrone) et SEC-026
(fichiers hors rollback) restent UnderReview. Ne pas répéter ces lectures.
Suivre ensuite les trois déclencheurs du worker, les principaux, la
réservation et la reprise depuis [JOBS](../../../JOBS.md) et le périmètre
12-jobs du plan. Rapprocher les notifications enfilées par un run MCP au
lot 13 et les accès réseau iCal au lot 11.
Les sessions PHP effectives, la concurrence et le navigateur restent non vérifiés.

La référence Evidence/LOT-05/detection-sources.json était absente du dépôt ;
ne pas supposer ces empreintes disponibles. Le lot 06 a son propre relevé de
sources ; aucune preuve antérieure n'a été reconstituée. Les contrôles finaux
de cohérence documentaire de cette reprise sont consignés dans LOT-06.

## Repères utiles

- Cadrage : 414 déclarations HTTP, dont 263 candidates hors Matrix/Test sous
  réserve d'activation, 2019 fichiers à la révision de cadrage ; voir
  [CURRENT.json](../Inventories/CURRENT.json). Routes de menus, hooks, jobs et
  moteurs autonomes sont suivis séparément.
- Sources complémentaires de la reprise : [sources JSON](../Evidence/LOT-04/detection-sources.json).
  Il s'agit des empreintes des fichiers centraux des nouvelles pistes, pas d'une
  preuve de lecture intégrale ni d'un inventaire renouvelé de tout le dépôt.
- [Preuves existantes](../Evidence/LOT-04/README.md) : 30 tests/146 assertions
  et sonde SEC-013 3 tests/14 assertions sur PHP hôte 8.5.4, avant cette reprise.
  Docker inaccessible (socket refusé). Aucun SQL réel, navigateur ou production.
- Le Space du jeton MCP est un **défaut d'exécution**, pas un confinement ;
  le cadrage a été corrigé selon MCP_AGENTIQUE.md. Les WF doivent autoriser
  les ressources sur leur Space réel.
- Notifications : audience à émission, permission de canal à configuration ;
  pas de révocation systématique à livraison selon le contrat existant.
- TyCatalog : observation fonctionnelle de DateTimeZone sans import dans
  `TyCatalogTokenHelper::authenticate()`, à reprendre au lot 14 ; aucun bypass
  d'authentification montré. L'identité du créateur d'un jeton peut être une
  trace, pas forcément une autorisation à revérifier : contrat à qualifier.
- Lots 02/03 : SEC-006 (picomatch), SEC-009 (logout GET), SEC-010 (Host/proxy)
  et DOC-003 restent ouverts sur leur périmètre. DOC-002/004/005 sont dans la
  [cartographie](../CARTOGRAPHIE.md#écarts-entre-documentation-et-code).

## Périmètre et garde-fous

L'installation de Yann est la seule production connue, y compris
`tests.yanntassy.fr` : aucun scan, charge, reset ou essai actif sur cet hébergement.
Les essais visuels simples sont confiés à Yann ; lui demander de l'aide avant
une vérification complexe. Aucun changement de dépendance, clé ou configuration
locale pour poursuivre la détection. Ne jamais copier de secrets dans les fiches.

Après 12-MCP-D, l'ordre proposé reste 12-jobs et 08-Form, puis 14-catalogues
et 13-notifications/11-réseau.
Ce repère ne clôture pas le lot courant et ne lance pas automatiquement les
suivants. [PLAN.md](../PLAN.md) définit leurs phases D/C/R.

`DERNIER_AUDIT` reste « aucun » : ni le cadrage ni une détection partielle ne
constituent une référence d'audit complet pour le workflow automatique.
