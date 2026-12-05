# Point de reprise de l'audit

## Instruction active

**Poursuivre 04-D en détection seule.** Yann réserve cette session à la recherche
de problèmes ; la confirmation pourra être réalisée par une autre IA moins
coûteuse. Ne pas écrire ni lancer de nouveaux tests, sondes ou environnements.
Lire les contrats et suivre les protections avant de créer une piste ; fournir
les étapes minimales pour la confirmer ou la réfuter. Les preuves déjà acquises
restent conservées. Pas de correction applicative ni accès actif à la production.

Révision de reprise : `362761f69ff3e567525b683edfdbb3609643a521` ; code applicatif
identique à `592753b`, seules documentation et preuves/tests ont changé entre
ces commits. Le [rapport LOT-04](LOT-04.md) précise les blocs déjà lus et les
limites. Ne pas tout relire ni réexécuter les tests pour reprendre.

## Décisions et file de confirmation

| Fiche | État à respecter | Action suivante |
| --- | --- | --- |
| [SEC-013](../Findings/Confirmed/SEC-013.md) | Défaut déjà étayé : le blocage doit suspendre les scénarios auteur ; aucun correctif | À traiter dans une phase de correction distincte ; parcours complet non testé |
| [SEC-014](../Findings/AcceptedRisks/SEC-014.md) | Yann conserve les conditions de suppression et leur effet global sur les autres rôles | Ne pas demander de nouveau ce choix ni étendre les contrôles de suppression |
| [SEC-015](../Findings/UnderReview/SEC-015.md) | Nouvelle piste : réglages d'inscription pouvant transmettre des permissions non détenues | Priorité de confirmation : R/G non ROOT, acteur SPACE_ADMIN sans P, création d'un compte contrôlé ; scénario dans la fiche |
| [SEC-016](../Findings/UnderReview/SEC-016.md) | Nouvelle piste : détachement du parent et retrait de droits hérités ; parentId omis devient 0 dans l'action | Qualifier le contrat de retrait puis confirmer WF/action ; scénario dans la fiche |

Une fiche UnderReview n'est pas une faille confirmée. Garder la nature des
preuves et les protections limitant l'impact. Aucun déplacement en Confirmed
sur la seule base d'un niveau de confiance ou d'un test simulant le contrôle
manquant. Les tests de SEC-013 caractérisent l'autorisation indésirable et
restent hors suite normale ; ne pas en faire des tests d'acceptation conformes.

## Reprise immédiate de la recherche

1. Révocations dans une séquence de plusieurs actions : cache des groupes/rôles,
   Application réutilisée par le worker ; distinguer fenêtre de requête et
   autorisation durable. `JobWorker::executionApplication()` et AclHelper à suivre.
2. Attributions automatiques : évolution ultérieure des rôles/groupes déjà
   configurés, verrouillage des rôles lors de `enroll()` ; le helper de protection
   ROOT lit les rôles sans verrou. Ne pas affirmer une course sans sa chaîne.
3. Compléter copies/déplacements/aperçus de contenu et rapprocher la couverture
   du lot 04 des entrées sensibles inventoriées, sans reprendre les blocs déjà lus.

Documenter chaque piste immédiatement, puis actualiser le rapport, le registre
et ce point de reprise. La phase 04-C est une reprise distincte ; aucune
confirmation active n'est en attente d'exécution dans la présente session D.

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

Après la détection du lot 04, l'ordre proposé reste 05 ciblé comptes de service,
12-MCP/12-jobs et 08-Form, puis 14-catalogues et 13-notifications/11-réseau.
Ce repère ne clôture pas le lot courant et ne lance pas automatiquement les
suivants. [PLAN.md](../PLAN.md) définit leurs phases D/C/R.

`DERNIER_AUDIT` reste « aucun » : ni le cadrage ni une détection partielle ne
constituent une référence d'audit complet pour le workflow automatique.
