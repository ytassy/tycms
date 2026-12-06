# Lot 04 — ACL, ROOT et isolation des Spaces

État : **04-D passage ciblé terminé ; confirmation différée, limites explicites**.
Révision de cette reprise : `9e6a3892da689785213099a2832c0242d9cb7141`.
Les sources applicatives sont identiques à `592753b396ca5170d97b48ee92e8e476735ae532`,
révision des premières preuves ; les commits intermédiaires changent la
documentation et les tests, pas le code applicatif. Aucune correction applicative ni opération sur la production.

## Organisation et couverture

Yann réserve désormais cette session à la recherche. Les nouvelles pistes vont
dans UnderReview avec les contrôles à transmettre ; **aucun nouveau test,
sonde ou environnement de confirmation n'est créé ou lancé dans cette reprise**.
Les tests déjà produits sont conservés. Une lecture sans anomalie repérée
ne constitue pas une confirmation de sécurité du bloc.

| Phase | État | Reprise |
| --- | --- | --- |
| 04-D — Détection | Passage ciblé terminé sur les blocs décrits ; aucune conclusion exhaustive de sécurité | Poursuivre la détection au lot 05 ; rouvrir 04-D si une confirmation ou un changement révèle un chemin manquant |
| 04-C — Confirmation | Non lancée dans cette reprise ; preuves antérieures conservées | SEC-015, SEC-017 puis SEC-016, une fiche à la fois, dans une session dédiée |
| 04-R — Correction | Aucune en cours | Décision distincte avant implémentation ; SEC-013 reste ouvert |

| Bloc | Lecture et éléments disponibles | Limites / suite |
| --- | --- | --- |
| Socle | AclHelper, héritage, instances, cache, délégation, politique ROOT ; tests existants | SQL réel non éprouvé ; caches lus, fenêtre intra-requête à distinguer d’un maintien durable |
| Administration | WFRole, WFUserGroup, WFAdminUser, protection ROOT ; relations et suppression | SEC-014 accepté ; SEC-016 à qualifier pour les retraits hérités |
| Inscription et droits automatiques | WFSpace → formulaire revalidé → réglages → création/enroll → MEMBER | SEC-015 hors ROOT ; SEC-017 pour une conversion ROOT concurrente ; aucune reproduction |
| Contenu | Pages/historique, menus, langues, médias : ressource stockée et Space contrôlés sur les chemins lus | Collage/sauvegarde, aperçus/canevas, parent/ordre des menus et déplacement média complétés ci-dessous ; essais différés |
| Form | Définitions, réponses, hôte de page, signature et préparation ; tests de frontières conservés | Orchestration publique, conditions, rejeu et concurrence au lot 08 |
| Principaux internes | RunSession auteur, MCP et jobs ; droits au dispatch et compte actif selon le chemin | SEC-013 complété : cache par tick et e-mails déjà enfilés sous principal none ; portée à qualifier |
| Journal / notifications | Journal : Space réel ; notifications/connexions : propriétaire ; audience à émission, compte actif au fan-out/livraison | Pas de réévaluation systématique des ACL à livraison par contrat ; transports et confidentialité aux lots 11/13 |
| Catalogues | Catalogue réel et permissions séparées ; sources/installations Core réservées ROOT ; capacités Bearer distinctes | Chaîne de confiance et archives au lot 14 ; autorité du créateur d'un jeton à qualifier |

## Constats et priorités

| Fiche | Conclusion actuelle | Travail restant |
| --- | --- | --- |
| [SEC-013](../Findings/Confirmed/SEC-013.md) | Compte auteur bloqué encore autorisé ; Yann exige la suspension | Correction distincte puis orchestration complète ; sessions PHP et cache des jobs à traiter selon périmètre décidé |
| [SEC-014](../Findings/AcceptedRisks/SEC-014.md) | Suppression globale conservée explicitement, même pour des rôles hors Spaces MEMBER | Aucun correctif demandé ; la cascade SQL reste décrite statiquement |
| [SEC-015](../Findings/UnderReview/SEC-015.md) | Réglages d'inscription pouvant transmettre des permissions non détenues par l'administrateur | Confirmation prioritaire : rôle/groupe non ROOT, création administrative, refus manuel témoin |
| [SEC-016](../Findings/UnderReview/SEC-016.md) | Détachement d'un groupe pouvant retirer des droits hérités hors délégation ; parentId omis devient 0 dans l'action | Qualifier règle de retrait et confirmer WF/action ; ROOT est protégé |
| [SEC-017](../Findings/UnderReview/SEC-017.md) | Rôle automatique contrôlé sans verrou, conversion concurrente en rôle ROOT possible à étudier | Confirmer ou réfuter avec les FK, verrous de jointure/plage et isolation réels ; préconditions fortes |

SEC-015, SEC-016 et SEC-017 sont des **hypothèses étayées statiquement**, pas des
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
  un blocage entre connexions MCP. Les WF manuels verrouillent en amont ; le
  chemin des rôles directs automatiques ne le fait pas. Cette différence est
  qualifiée dans SEC-017, avec les protections SQL pouvant invalider la course.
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

## Compléments de lecture : révocations et attributions automatiques

`AclHelper` charge le catalogue des permissions à sa construction et met en
cache les groupes/rôles par compte. `invalidateUser()` ne recharge que ce dernier
instantané. WFRole/WFUserGroup ne rechargent pas le catalogue ni tous les comptes
après leur écriture. `RegistryActionDispatcher` revérifie l'ACL à chaque action,
mais dans la même Application ; ce contrôle n'est donc pas nécessairement une
nouvelle lecture des droits en base. Le cache par requête est documenté.
Aucun maintien inter-requêtes ni nouvelle permission acquise n'est établi ici.

`McpCodeRunner` réutilise une Application et une transaction unique pour le code.
Le worker réutilise une Application par principal/Space pendant le tick ; le
retour en cache précède son contrôle blocked. Cette fenêtre rejoint SEC-013 :
la confirmation doit distinguer droit retiré, compte bloqué, durée du tick et
contexte neuf, sans fabriquer une nouvelle vulnérabilité par simple duplication.

Les actions d'e-mail confient leurs effets à `core.mail_html`/`core.mail_template`.
Leurs fabriques ne renseignent pas de principal ni d'identité du créateur ;
la file choisit `none`. Les handlers traitent le message déjà accepté, sans
revérifier les permissions de l'auteur. Les **e-mails déjà enfilés** restent
ainsi indépendants de son blocage ; l'annulation des pending est une portée
fonctionnelle à qualifier, pas une conséquence implicitement décidée du blocage.
Ce point est détaillé dans SEC-013 ; aucun e-mail n'a été envoyé pendant l'audit.

Lors d'une évolution des rôles/groupes déjà configurés à l'inscription, les
listes stockent des références et `enroll()` relit les objets. Un rôle déjà ROOT
est refusé automatiquement ; le parcours des groupes verrouille parents et
rôles. Le changement ultérieur d'un rôle non ROOT en ROOT n'est pas assimilé à
une exploitation en soi : il exige un ROOT. SEC-017 examine seulement la fenêtre
de concurrence avant l'écriture d'un lien automatique, avec ses contre-indications.

## Compléments de lecture : copie, déplacement et aperçu

| Chemin | Contrôles suivis dans le code | Limite |
| --- | --- | --- |
| Collage / duplication de blocs | `pageClipboard.js` produit du JSON ; `WFPage::save()` autorise la cible puis `validatePageDocument()` repasse par PageComponentRegistry, avec rôles, langues et formulaires du Space cible | Pas de route de copie PHP dédiée repérée sur ces chemins ; aucun essai navigateur ; l'utilisateur peut copier du contenu qu'il possède déjà |
| Sauvegarde d'une page existante | `getPageForEdit()` verrouille et autorise le Space stocké ; le helper UPDATE ne modifie pas space_id | Créer une nouvelle page dans un autre Space exige les droits de la cible ; pas de transfert implicite de l'autorisation source |
| Aperçu / canevas / brouillon IA | `preview()`, `canvas()` → `validateDraft()`, `aiEditingSpace()` : page relue, Space réel, égalité de la cible quand requise, droit d'édition ; HTML type 1 ROOT ; composants revalidés | Le canevas ignore volontairement certains rôles de visibilité pour rendre les composants éditables ; ce n'est pas une ACL d'accès administratif contournée |
| Historique | `historyVersion(pageId, versionId)` autorise la page puis demande une version appartenant à cette page | Pas de test SQL réel ; les anciennes versions ne constituent pas une autorisation source pour sauvegarder ailleurs |
| Menus / parents / ordre | `getMenuItemForCrud()` autorise le menu réel ; `getMenuItemEditorForm()` vérifie aussi la correspondance menu/item ; parent imposé au même menu ; ordre limité aux frères de ce menu | La mise à jour ne remplace pas menu_id ; concurrence des opérations à confirmer si un scénario l'exige |
| Affichage public d'une page | `PageController::page()` exige une page publiée dans le Space du menu | Les règles de visibilité des composants restent un contrat distinct ; route CSS limitée au statut publié |
| Déplacement média | `WFMedia::move()` exige les droits du Space relu ; `MediaHelper::move()` résout source et destination sous cette même racine, refuse traversées et liens symboliques intermédiaires | Pas de déplacement inter-Space exposé par cette méthode ; courses de fichiers/exposition publique relèvent des lots 10/16 |

Aucun nouvel accès inter-Space n'est établi sur ces chemins par lecture.
Les médias/HLS publics par URL ne deviennent pas privés par un contrôle d'éditeur.
La revue ne prétend pas couvrir chaque consommateur d'extension ni tout le HTML
et ses effets : lots 09/10/12 et contrôle de l'hébergement restent nécessaires.

## Configuration des extensions

Relecture statique à la révision `089b5bf5ec9d40838cdf96ec364c48129c315766b`,
après le changement `a4c2850`. `BaseExtension::getConfigEditPermissions()`
retourne par défaut `plg_core__ROOT` pour la consultation et la sauvegarde du
formulaire dans `WFExtensions`. ROOT est vérifié sur le Space 1 comme droit de
l'installation. Les autres permissions sont évaluées sur le Space cible selon
l'héritage des ACL. [Permission par défaut](../../../../src/releases/vdev/framework/Extensions/BaseExtension.php#L43) · [ACL dans le workflow](../../../../src/releases/vdev/core_extensions/Core/WF/Admin/WFExtensions.php#L575)

| Contrôle | Effet observé |
| --- | --- |
| Lecture de `GET /administrator/api/ext` | `getDatas()` calcule les Spaces autorisés pour chaque extension et filtre les configurations transmises. `canEditAnyConfiguration()` utilise la même sélection pour exposer l'accès dans la navigation. |
| Écriture de `POST /administrator/api/ext/save` | `saveConfiguration()` exige une extension chargée et une des permissions qu'elle déclare sur le Space demandé, puis applique les contrôles du formulaire et de l'extension. Le runner applique le CSRF du POST. |
| Permissions propres | Security déclare explicitement `plg_core__ROOT`. Les templates déclarent `plg_core__TEMPLATE_EDIT`, dont MainTemplate. Automation déclare `plg_automation__ADMIN`. Une extension peut déclarer une liste dédiée. Les champs HLS de Core conservent leur garde d'écriture `plg_core__SPACE_ADMIN` en plus de l'accès au formulaire. |
| Migration Core `1.1.21` | Supprime dans `acl_permissions` les anciennes lignes `plg_core__EXTENSION_EDIT`. La migration retire le droit historique sans attribuer ROOT aux rôles concernés. |

Le parcours des réglages SMTP utilise `WFSpace` et `AdminSpaceController`.
Il relève des permissions de Space. Les constats SMTP SEC-018, SEC-041 et
SEC-042 restent applicables à leurs préconditions. SEC-068 porte sur une
capacité Tracking déjà émise et sur le refus individuel à la réception. Le
passage à ROOT resserre l'administration de Tracking.
[SEC-018](../Findings/UnderReview/SEC-018.md) · [SEC-041](../Findings/UnderReview/SEC-041.md) · [SEC-042](../Findings/UnderReview/SEC-042.md) · [SEC-068](../Findings/UnderReview/SEC-068.md)

Les tests existants de configuration d'extension ont été relus pour les
permissions par défaut, le filtrage par Space, les refus d'écriture et le
contrôle HLS. Ils n'ont pas été exécutés pendant cette relecture. L'application
de la migration sur les installations déployées reste à vérifier au lot 16.
[Migration](../../../../src/releases/vdev/core_extensions/Core/Migration/Mig_1_1_21.php) · [Tests existants](../../../../src/tests/Unit/Plugins/Core/ExtensionConfigurationPermissionsTest.php)

## Suite et limites de clôture

Ce passage ciblé de 04-D est terminé ; les pistes ne sont pas toutes confirmées
et **le lot de sécurité n'est pas clôturé**. Pour employer la session à la
recherche, poursuivre au lot 05-D (comptes, authentification, comptes de service
et jetons) après prise en compte du périmètre de lancement.

La phase 04-C peut être confiée à une autre session : SEC-015 puis SEC-017 et
SEC-016, avec les scénarios et critères de réfutation des fiches. SEC-013 demande
un correctif distinct ; son extension aux messages pending reste à décider.
SQL réel, concurrence, orchestration HTTP/CRON et hébergement sont non vérifiés.
Ne pas relancer les blocs lus sans changement, résultat de confirmation ou
hypothèse précise. [CONTINUATION.md](CONTINUATION.md) porte la reprise courante.
