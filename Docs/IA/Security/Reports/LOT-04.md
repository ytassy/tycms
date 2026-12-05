# Lot 04 — ACL, ROOT et isolation des Spaces

État : **04-D détection partielle en cours ; confirmation séparée**.
Révision de cette reprise : `362761f69ff3e567525b683edfdbb3609643a521`.
Les sources applicatives sont identiques à `592753b396ca5170d97b48ee92e8e476735ae532`,
révision des premières preuves ; le commit intermédiaire ajoute documentation
et tests. Aucune correction applicative ni opération sur la production.

## Organisation et couverture

Yann réserve désormais cette session à la recherche. Les nouvelles pistes vont
dans UnderReview avec les contrôles à transmettre ; **aucun nouveau test,
sonde ou environnement de confirmation n'est créé ou lancé dans cette reprise**.
Les tests déjà produits sont conservés. Une lecture sans anomalie repérée
ne constitue pas une confirmation de sécurité du bloc.

| Phase | État | Reprise |
| --- | --- | --- |
| 04-D — Détection | Partielle ; chaîne ACL et nouveaux consommateurs lus, deux pistes supplémentaires | Approfondir les opérations indirectes et révocations indiquées ci-dessous |
| 04-C — Confirmation | Non lancée dans cette reprise ; preuves antérieures conservées | SEC-015 puis SEC-016, une fiche à la fois, dans une session dédiée |
| 04-R — Correction | Aucune en cours | Décision distincte avant implémentation ; SEC-013 reste ouvert |

| Bloc | Lecture et éléments disponibles | Limites / suite |
| --- | --- | --- |
| Socle | AclHelper, héritage, instances, cache, délégation, politique ROOT ; tests existants | SQL réel, invalidation entre plusieurs actions et concurrence non éprouvés |
| Administration | WFRole, WFUserGroup, WFAdminUser, protection ROOT ; relations et suppression | SEC-014 accepté ; SEC-016 à qualifier pour les retraits hérités |
| Inscription et droits automatiques | WFSpace → formulaire revalidé → réglages → création/enroll → MEMBER | SEC-015 : possible contournement de la délégation hors ROOT ; pas de reproduction |
| Contenu | Pages/historique, menus, langues, médias : ressource stockée et Space contrôlés sur les chemins lus | Pas de matrice exhaustive copie/déplacement/aperçu ni SQL réel |
| Form | Définitions, réponses, hôte de page, signature et préparation ; tests de frontières conservés | Orchestration publique, conditions, rejeu et concurrence au lot 08 |
| Principaux internes | RunSession auteur, MCP et jobs ; droits au dispatch et compte actif selon le chemin | SEC-013 ouvert ; cache des Applications dans un tick à approfondir au lot 12 |
| Journal / notifications | Journal : Space réel ; notifications/connexions : propriétaire ; audience à émission, compte actif au fan-out/livraison | Pas de réévaluation systématique des ACL à livraison par contrat ; transports et confidentialité aux lots 11/13 |
| Catalogues | Catalogue réel et permissions séparées ; sources/installations Core réservées ROOT ; capacités Bearer distinctes | Chaîne de confiance et archives au lot 14 ; autorité du créateur d'un jeton à qualifier |

## Constats et priorités

| Fiche | Conclusion actuelle | Travail restant |
| --- | --- | --- |
| [SEC-013](../Findings/Confirmed/SEC-013.md) | Compte auteur bloqué encore autorisé ; Yann exige la suspension | Correction distincte puis orchestration complète ; sessions PHP et cache des jobs à traiter selon périmètre décidé |
| [SEC-014](../Findings/AcceptedRisks/SEC-014.md) | Suppression globale conservée explicitement, même pour des rôles hors Spaces MEMBER | Aucun correctif demandé ; la cascade SQL reste décrite statiquement |
| [SEC-015](../Findings/UnderReview/SEC-015.md) | Réglages d'inscription pouvant transmettre des permissions non détenues par l'administrateur | Confirmation prioritaire : rôle/groupe non ROOT, création administrative, refus manuel témoin |
| [SEC-016](../Findings/UnderReview/SEC-016.md) | Détachement d'un groupe pouvant retirer des droits hérités hors délégation ; parentId omis devient 0 dans l'action | Qualifier règle de retrait et confirmer WF/action ; ROOT est protégé |

SEC-015 et SEC-016 sont des **hypothèses étayées statiquement**, pas des
vulnérabilités confirmées. Leurs fiches contiennent acteur, préconditions,
protections, fichiers/méthodes et critères de confirmation/réfutation.

## Frontières et contrats repérés

- ROOT est reconnu par permission globale sur le Space 1 ; il ne complète pas
  automatiquement toutes les autres permissions. Les droits d'instance ne
  deviennent pas des permissions globales.
- Les WF de délégation relisent les rôles et leurs permissions, contrôlent
  ajout et retrait ; la piste SEC-016 vise le retrait indirect par parent.
  L'inscription reste une voie distincte, analysée dans SEC-015.
- Les WF Form relisent le Space de la définition/réponse. Les permissions de
  réponse sont séparées de VIEW/EDIT/PUBLISH. Le composant public vérifie son
  hôte et signe formulaire/version/hôte/session. La soumission reconstruit ces
  identités ; les autres propriétés de ce protocole restent au lot 08.
- MCP : le Space du jeton est **un Space par défaut**, sans confinement au
  seul Space du jeton. Les droits sur les ressources réelles restent requis.
  Le cadrage a été aligné sur ce contrat existant de MCP_AGENTIQUE.md.
- Les destinataires de notifications sont déterminés à l'émission. La permission
  d'un canal est contrôlée à sa configuration, sans révocation systématique
  à chaque livraison : ne pas déclarer un défaut sur l'hypothèse inverse.
- `RoleAdminHelper::assertRootAssignmentAllowed()` lit sans verrou pour éviter
  un blocage entre connexions MCP. Les WF examinés verrouillent leurs définitions
  en amont ; le contrat général de ROLES.md reste à confronter aux appelants
  automatiques. Aucune course n'a été démontrée.
- Observation fonctionnelle au lot 14 : `TyCatalogTokenHelper::authenticate()`
  utilise `new DateTimeZone('UTC')` sans import de DateTimeZone dans son namespace.
  La classe locale est absente selon le contrôle antérieur. Cela semble faire
  échouer l'authentification ; aucun contournement ACL n'est établi. À reprendre
  séparément de la qualification de sécurité, sans correction dans ce lot.

## Preuves déjà acquises et limites

Avant le passage en détection seule, sur PHP hôte 8.5.4 :

- `AuthorizationBoundaryTest.php` : **30 tests / 146 assertions**, sans échec.
  Refus inter-Space Form/réponses et détail de journal, témoin positif journal,
  refus direct non ROOT des opérations privilégiées. Vrais WF et helpers de
  lecture, stockage et calcul de droits de fixture simulés.
- `Evidence/LOT-04/BlockedPrincipalAuditTest.php` : **3 tests / 14 assertions**,
  sans échec ; sonde de caractérisation SEC-013 hors suite normale. Elle constate
  l'autorisation indésirable ; ses cas d'acceptation devront être inversés lors
  de la correction. Elle ne prouve pas l'orchestration complète d'un run.

Ces résultats ne sont **pas réexécutés dans cette reprise**. Docker était
inaccessible (socket refusé) ; aucun environnement n'a été démarré pour le
contourner. Aucun test SQL réel, navigateur, hébergement, transport HTTP/CRON ou
production. Les [preuves et commandes à reprendre](../Evidence/LOT-04/README.md)
sont séparées de la phase D.

## Reprise de la détection

1. Suivre les révocations pendant une séquence de plusieurs actions : cache
   de rôles/groupes et Application réutilisée par un worker ; distinguer la
   fenêtre de requête documentée d'un maintien durable de privilèges.
2. Approfondir les attributions automatiques lors d'une évolution ultérieure
   des rôles/groupes et les protections de concurrence, par lecture seule.
3. Compléter les chemins de copie/déplacement et aperçus de contenu, puis
   rapprocher la couverture des entrées sensibles inventoriées du lot 04.

Ne pas relancer les blocs déjà lus sans changement ou hypothèse précise.
Mettre à jour [CONTINUATION.md](CONTINUATION.md) et les fiches à chaque piste.
