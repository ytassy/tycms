# Point de reprise de l'audit

## Instruction active

**Mode : détection seule. Les passages ciblés 05-D et 06-D sont terminés** ;
lire [LOT-05](LOT-05.md) et [LOT-06](LOT-06.md) pour la couverture et les limites.
La demande courante est de poursuivre l'audit et de maintenir les documents
au fil du travail pour permettre une reprise en cas de coupure de quota.
Le passage ciblé **12-MCP-D est terminé**, avec couverture consignée dans
[LOT-12-MCP](LOT-12-MCP.md). Le passage ciblé **12-jobs-D est terminé**
dans [LOT-12-JOBS](LOT-12-JOBS.md). Le passage ciblé **08-Form-D est terminé**
dans [LOT-08-FORM](LOT-08-FORM.md). Le passage ciblé **14-catalogues-D**
est terminé dans [LOT-14-CATALOGUES](LOT-14-CATALOGUES.md).
Le passage ciblé **13-notifications-D** est terminé dans
[LOT-13-NOTIFICATIONS](LOT-13-NOTIFICATIONS.md). **11-réseau-D est terminé**
dans [LOT-11-RESEAU](LOT-11-RESEAU.md).
La confirmation reste une session distincte que Yann peut confier à une autre IA.
Le correctif distinct de SEC-013 est vérifié unitairement. Les liens et les
limites de ces vérifications figurent dans sa fiche.

Ne pas écrire ni lancer de nouveaux tests, sondes ou environnements pendant D.
Lire les contrats et suivre les protections avant de créer une piste ; fournir
les étapes minimales pour la confirmer ou la réfuter. Les preuves acquises
restent conservées. Pas de correction ni accès actif à la production.

Révision de cadrage de Tracking et DataViz `0d83f07eff4e926986361b552fc06dc37f4e454b`.
Le premier passage D a suivi la diffusion des datasets et la réception des
événements à la révision `a8d184bb44494a1f4e7f2def10094c0ae8a8aa6b`.
Le passage suivant a suivi la concurrence et la rétention Tracking à la
révision `6bf989f726cdce20caff11bf54c4fbacde5e7fa3`. L'édition et l'exécution
SQL DataViz ont été relues à la révision `a2dd43effb37782d35250c897e1e0005fc2ee351`.
Le passage IP et GeoLite2 a été relu sur `0a2d4797adeccb8c3aa088cf9a700edd0d239bc0`.
Le passage sur les alias SQL et le rendu DataViz a été relu sur
`68192e7024f19b72e250b8cadb25588f1a33f9dd`. SEC-066 à SEC-077 et SEC-079 sont
UnderReview. Le périmètre lu et les limites figurent dans le
[rapport 13-tracking / 13-dataviz](LOT-13-TRACKING-DATAVIZ.md).
Les rapports et preuves existants restent attachés à leur révision.
Les rapports précisent les blocs déjà lus ; ne pas tout relire ni réexécuter
les anciennes preuves pour reprendre. Voir aussi les limites du lot 04.

Le [lot 04](LOT-04.md#configuration-des-extensions) intègre le passage à
`plg_core__ROOT` par défaut pour les paramètres d'extension. Tenir compte du
contrat actuel pour les réglages Tracking et des permissions dédiées pour les
templates et Automation. La migration Core `1.1.21` supprime le droit
historique. Son état en déploiement relève du lot 16.

Le commit `c05a8c6` introduit les scripts JavaScript personnalisés. Leur
lecture et SEC-078 figurent dans le
[lot 09](LOT-09.md#scripts-javascript-personnalisés). Le relevé du verrou RIA
et de l'avis ECharts figure au [lot 02](LOT-02.md#echarts-dans-le-verrou-ria-courant).

## Décisions et file de confirmation

| Fiche | État à respecter | Action suivante |
| --- | --- | --- |
| [SEC-013](../Findings/Resolved/SEC-013.md) | Correctif vérifié unitairement. Les e-mails déjà mis en file suivent leur livraison habituelle. | Orchestration HTTP/CRON complète et concurrence SQL à vérifier en environnement isolé |
| [SEC-014](../Findings/AcceptedRisks/SEC-014.md) | Yann conserve les conditions de suppression et leur effet global sur les autres rôles | Ne pas demander de nouveau ce choix ni étendre les contrôles de suppression |
| [SEC-015](../Findings/UnderReview/SEC-015.md) | Nouvelle piste : réglages d'inscription pouvant transmettre des permissions non détenues | Priorité de confirmation : R/G non ROOT, acteur SPACE_ADMIN sans P, création d'un compte contrôlé ; scénario dans la fiche |
| [SEC-016](../Findings/UnderReview/SEC-016.md) | Nouvelle piste : détachement du parent et retrait de droits hérités ; parentId omis devient 0 dans l'action | Qualifier le contrat de retrait puis confirmer WF/action ; scénario dans la fiche |
| [SEC-017](../Findings/UnderReview/SEC-017.md) | Nouvelle piste : contrôle ROOT non verrouillé avant attribution automatique d'un rôle | Concurrence avec conversion par un ROOT ; préconditions/verrous SQL explicités, pas de reproduction |

Une fiche UnderReview n'est pas une faille confirmée. Garder la nature des
preuves et les protections limitant l'impact. Aucun déplacement en Confirmed
sur la seule base d'un niveau de confiance ou d'un test simulant le contrôle
manquant. La sonde historique de SEC-013 reste hors suite normale. Les tests
de régression du correctif sont dans le groupe PHPUnit `SEC-013`.

## Recherche effectuée et compléments différés

- Révocations/caches : lus dans AclHelper, WFRole/WFUserGroup,
  RegistryActionDispatcher, McpCodeRunner et JobWorker. La fenêtre par
  requête/tick est distinguée d'une autorisation durable ; aucun maintien
  inter-requêtes démontré. Les variantes bloqué/cache restent dans SEC-013.
- E-mails déjà enfilés : fabriques sans principal/identité, défaut none.
  Ces effets déjà acceptés suivent leur traitement habituel, conformément
  au périmètre du correctif SEC-013.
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
Le [lot 12-jobs](LOT-12-JOBS.md) couvre les trois déclencheurs, les
principaux, la réservation, la reprise et les handlers Core. SEC-027
(désactivation du ping), SEC-028 (reprise de bail) et SEC-029 (diagnostics
de transport) restent UnderReview. Les notifications enfilées par un run
MCP restent à rapprocher du lot 13 et les accès réseau iCal du lot 11.

Le [lot 08-Form](LOT-08-FORM.md) a suivi l'instance publiée, la soumission,
le captcha, l'anti-rejeu, les versions et les permissions de réponses.
SEC-030 (retrait d'instance), SEC-031 (détail du run) et SEC-032 (sortie
masquée côté interface) restent UnderReview. Garder ouverts les hôtes
tiers, la concurrence et les rendus/préparations de scénario.

Vérifications des deux passages : diff sans erreur, 176 liens locaux
existants et six fiches uniques dans le registre. Aucun fichier sous
`src` modifié.

Le [lot 14-catalogues](LOT-14-CATALOGUES.md) a suivi la signature, les
sources, le réseau, le cycle du paquet et son installation. SEC-033
(provenance), SEC-034 (restauration), SEC-035 (publication concurrente)
et SEC-036 (licence après changement d'origine) restent UnderReview.

Le [lot 13-notifications](LOT-13-NOTIFICATIONS.md) couvre le journal,
les audiences, les préférences et la livraison. SEC-037 (préférences),
SEC-038 (destination du secret), SEC-039 (nombre de livraisons)
et SEC-040 (révocation des jetons annulée par le journal)
restent UnderReview. **SEC-040 est prioritaire pour confirmation**.
Les constats sur les traces de Form et de jobs restent SEC-031 et SEC-029.

Le [lot 11-réseau](LOT-11-RESEAU.md) suit les clients SMTP, iCal, IA,
notifications et catalogues. SEC-041 (mot de passe SMTP), SEC-042
(relais SMTP), SEC-043 (proxy), SEC-044 (erreur distante) et SEC-045
(clé IA après changement d'hôte) restent UnderReview. Prioriser
SEC-041 pour la confirmation, avec SEC-018 et SEC-040, dans la phase
distincte. Le SDK Google, la politique réseau effective et les autres
clients du lot restent ouverts.

La [reprise ciblée du lot 02](LOT-02.md#verrous-et-build-courants) est
terminée. Composer signale huit avis PHPMailer et un avis Symfony
HtmlSanitizer. SEC-046/047 distinguent deux trajets PHPMailer à qualifier.
Les trois audits npm aboutissent sans avis actif et SEC-006 est écartée
sur le périmètre de l'avis GitHub retiré. L'inspection d'un ZIP produit
et des images réelles reste ouverte.

La [reprise ciblée du lot 03](LOT-03.md#exceptions-http-et-téléchargements-courants)
est terminée. SEC-009 reste confirmée, SEC-010 et DOC-003 restent ouverts.
SEC-048 (cache des documents), SEC-049 (lecture du corps) et SEC-050
(contrôle d'origine MCP) restent UnderReview. Les limites serveur,
la confiance du proxy et la politique de cache effective attendent le
lot 16. Aucune nouvelle preuve navigateur ou session PHP réelle.

Le [passage ciblé du lot 07](LOT-07.md) est terminé. SEC-051
(identité liée), SEC-052 (secrets et renouvellement), SEC-053
(destination réseau), SEC-054 (configuration du retour) et SEC-055
(rattachement d'un compte global) restent UnderReview. Prioriser la
qualification de SEC-051 et SEC-055. Revenir aux retours réels avec
Yann dans une phase distincte, sans réutiliser de secrets de production.

Le [passage ciblé du lot 09](LOT-09.md) est terminé. SEC-056
(renommage SVG), SEC-057 (validation SVG), SEC-058 (choix du scénario),
SEC-059 (budget cumulé) et SEC-060 (CSS public) restent UnderReview.
Prioriser SEC-056 pour la confirmation distincte. La diffusion
statique et les comportements navigateur restent à vérifier.

Le [passage ciblé du lot 10](LOT-10.md) est terminé. SEC-061
(racine média), SEC-062 (écrasement concurrent), SEC-063
(renommage du dossier d'un Space), SEC-064 (règles Apache des
polices) et SEC-065 (lecture des clés HLS) restent UnderReview.
SEC-056 reste prioritaire pour la confirmation distincte.
Les règles statiques et les limites déployées restent au lot 16.

Le [premier passage du lot 15](LOT-15-UPDATER.md) couvre le paquet vérifié,
le lien autonome, la publication, l'activation et les scripts publics locaux
à la révision `ee60eae094cf4cf711ff4b7dc75b61ba12b9d9dc`. Le
[passage SQL](LOT-15-UPDATER.md#détection-d--sauvegardes-et-récupération-sql)
suit les sauvegardes, migrations et restaurations à la révision
`d351d3a55883cd6551fac91564c19c5c974a3e9b`. SEC-080 à SEC-086 restent
UnderReview.

Le [passage local du lot 16](LOT-16-DEPLOIEMENT.md) est terminé à la révision
`b7ab724928e27b4b44a51114c8a82fab956c01e2`. SEC-087 à SEC-089 restent
UnderReview. Les deux valeurs d'exemple utilisées en production par
héritage sont prioritaires à qualifier sur les installations neuves. La
vérification de l'hébergement est distincte et reste à faire avec Yann.

Le [lot 17](LOT-17-BILAN.md) clôt la revue croisée locale de la phase D à
la révision `41b34e13cf75b0fc944f1aff5683ad6f3279ff33`. Les 89 fiches
conservent leurs états. La couverture ASVS reste non vérifiée par exigence.
La prochaine reprise dépend du chantier choisi avec Yann. Après le correctif
SEC-013, les priorités de confirmation figurent dans le
[bilan](LOT-17-BILAN.md#priorités-de-reprise).
La [vérification de l'hébergement](LOT-16-DEPLOIEMENT.md#vérifications-dhébergement-à-faire-avec-yann)
reste ouverte.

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
- TyCatalog : le lot 14-catalogues a retrouvé le défaut de disponibilité
  dû à `DateTimeZone` sans import dans `TyCatalogTokenHelper::authenticate()`.
  Le créateur du jeton sert à l'attribution de l'opération. Son éventuel rôle
  dans la révocation reste à qualifier. Les essais distants restent à faire.
- Lot 03 : SEC-009 (logout GET), SEC-010 (Host/proxy)
  et DOC-003 restent ouverts sur leur périmètre. DOC-002/004/005 sont dans la
  [cartographie](../CARTOGRAPHIE.md#écarts-entre-documentation-et-code).

## Périmètre et garde-fous

L'installation de Yann est la seule production connue, y compris
`tests.yanntassy.fr` : aucun scan, charge, reset ou essai actif sur cet hébergement.
Les essais visuels simples sont confiés à Yann ; lui demander de l'aide avant
une vérification complexe. Aucun changement de dépendance, clé ou configuration
locale pour poursuivre la détection. Ne jamais copier de secrets dans les fiches.

[PLAN.md](../PLAN.md) définit les phases D/C/R et les conditions de clôture.

`DERNIER_AUDIT` reste « aucun » : ni le cadrage ni une détection partielle ne
constituent une référence d'audit complet pour le workflow automatique.
