# Plan d'audit par lots

L'état courant des lots est dans [le suivi](SUIVI.md) ; le cadrage du lot 01 est
réalisé et son [rapport](LOT-01.md) est disponible. Les descriptions ci-dessous
fixent le périmètre de chaque lot, pas leurs résultats. Les priorités
expriment l'ordre d'examen conseillé, sans préjuger de la gravité des constats.
Les profils S, A et A+ sont définis dans [les réglages](MODELES.md).

Après le cadrage, traiter d'abord les accès et les comptes, puis les entrées
et sorties, les moteurs internes et la chaîne de distribution. Avancer un lot
si le cadrage révèle une exposition plus urgente. Découper un lot trop large
en sous-lots numérotés, avec leur couverture dans le suivi.

Le cadrage courant est décrit dans [CURRENT.json](Inventories/CURRENT.json).
Il ne relance aucun lot : les preuves 02/03 restent limitées à leur révision.
Ordre conseillé pour la reprise, à décider avec Yann lors de son lancement :

1. **04 puis 05 ciblé comptes de service** : droits, délégation, Space réel et
   cycle de vie des jetons utilisés par les nouveaux consommateurs.
2. **12-MCP / 12-jobs et 08-formulaires** : exécution de code déléguée,
   principal système, soumission publique, rejouements et captcha.
3. **14-catalogues**, avec 10/11 : installation de PHP, signatures/archives,
   publication distante, mises à jour et désinstallation.
4. **13-notifications/journaux et 11-réseau**, avec 09 : audiences,
   connexions privées, corps SMTP, SSRF, iCal/Google et HTML de scénario.
5. Reprendre 02/03 sur les dépendances et exceptions actuelles, puis les lots
   restants et la revue croisée. Avancer un contrôle transverse si les lots
   précédents en dépendent ; les priorités ne sont pas un classement de failles.

| Lot | Sujet | But principal | Profil |
| --- | --- | --- | --- |
| 01 | Cartographie et modèle de menace | Définir actifs, attaquants, routes, frontières et couverture attendue. | A |
| 02 | Dépendances et secrets exposés | Identifier les versions réellement embarquées et les secrets accidentellement livrés. | S, élevé |
| 03 | HTTP, routage, CSRF et protections navigateur | Vérifier les protections transverses et leurs exceptions. | A |
| 04 | ACL, ROOT et isolation des Spaces | Rechercher les lectures et écritures sans droit et l'escalade de privilèges. | A+ |
| 05 | Connexion, inscription, récupération et Mon compte | Examiner les prises de compte et les opérations sensibles. | A |
| 06 | Sessions | Vérifier création, renouvellement, expiration et révocation. | A |
| 07 | SSO et OAuth | Vérifier les identités, les retours externes et les jetons. | A+ |
| 08 | Entrées serveur, formulaires utilisateurs, SQL et persistance | Examiner soumissions publiques, captcha, versions et invariants, injections et transactions. | A |
| 09 | HTML, Vue et contenus éditoriaux | Rechercher les XSS et les sorties de l'isolation des aperçus. | A |
| 10 | Médias et système de fichiers | Rechercher traversées, fichiers actifs et accès indus. | A |
| 11 | Appels externes, IA et e-mails | Examiner SSRF, fuite de données, outils IA et abus de services. | A |
| 12 | Automatisation, MCP, jobs, webhooks et cron | Vérifier les principaux, les déclencheurs et l'exécution différée/transitoire, avec leurs budgets. | A+ |
| 13 | Chiffrement, journal, notifications et confidentialité | Examiner secrets, audiences, livraisons et divulgation dans les sorties et erreurs. | A |
| 14 | Build, distribution et extensions | Examiner la chaîne de confiance jusqu'au paquet installé. | A+ |
| 15 | Updater, migrations, sauvegarde et restauration | Vérifier les opérations autonomes privilégiées et les états interrompus. | A+ |
| 16 | Configuration et préparation du déploiement | Auditer les configurations versionnées et préparer la revue de l'hébergement avec Yann. | S, élevé ; A si ambiguïté |
| 17 | Revue croisée et bilan | Rechercher les attaques combinées et fermer les trous de couverture. | A+ |

## Phases de chaque lot

Appliquer [la méthode D/C/R](README.md#méthode-par-sujet--trois-phases-séparées) :
**D détection seule** est le mode courant ; C confirmation et R correction
sont des reprises distinctes. Les matrices négatives, essais et « tests de
départ » ci-dessous décrivent les vérifications à transmettre à C/R. Ne pas
les lancer ni en développer pendant D. Maintenir une couverture par bloc et
un point de reprise ; une fiche `UnderReview` n'empêche pas de poursuivre D.

Pour le lot 04 : **04-D** passage ciblé statique ACL/Spaces terminé ; **04-C**
file de confirmation des fiches suspectes (non lancée dans cette reprise) ;
**04-R** corrections décidées séparément (aucune en cours).

## 01 — Cartographie et modèle de menace

- Partir de `src/public/index.php`, du bootstrap de release, de `Application`,
  des contrôleurs de toutes les extensions et des entrées autonomes.
- Inventorier routes publiques/admin, méthodes HTTP, authentification,
  CSRF/exemptions, WF, permissions, Space réel, effets et limites de taille.
  Inclure les routes de menu construites dynamiquement et les appels internes.
- Définir les profils : invité, membre, éditeur, administrateur de Space,
  ROOT, fournisseur externe, auteur de scénario et service d'automatisation.
- Clarifier les données qui doivent rester privées, notamment médias et HLS,
  et les extensions effectivement activées en production, à confirmer avec Yann.
- Produire les matrices routes/contrôles et exigences ASVS ; lister chaque
  dossier ou artefact restant à examiner, avec propriétaire de lot.

## 02 — Dépendances et secrets exposés

- Examiner `src/releases/vdev/composer.json` et son lockfile, ainsi que les
  manifestes/lockfiles de `src/ria`, `src/tools/mermaid` et du frontend LMS.
- Inventorier aussi le JavaScript/CSS embarqué sous `src/public`, l'updater,
  les bibliothèques copiées sans gestionnaire, les images Docker et outils SQL.
- Consulter les avis actuels avec les versions exactes. Distinguer dépendance
  de build et code livré ; vérifier l'applicabilité d'un avis avant classement.
- Rechercher les secrets dans les fichiers suivis, exemples, artefacts et
  historique Git local disponible, en ne rapportant que les emplacements et types.
  Un historique absent ou incomplet limite explicitement cette couverture.
- Utiliser les audits Composer/npm si disponibles, sans installation, scripts
  de paquet ni correction automatique ; conserver l'état des bases d'avis et
  signaler une vérification réseau impossible. Ne pas conclure à l'absence
  de vulnérabilité à partir du seul résultat de ces outils.

## 03 — HTTP, routage, CSRF et protections navigateur

- Lire `framework/Request`, `Routing`, `ApplicationRouteRunner.php`, les
  attributs de contrôleur et les clients API Vue.
- Vérifier normalisation, paramètres dupliqués, corps JSON/formulaires,
  Host/proxy, redirections, types de contenu, verbes et réponses d'erreur.
- Recenser tous les GET à effet de bord, routes non API et `withoutCsrf` ;
  démontrer leur protection explicite. Le CSRF du runner ne couvre pas tout.
- Examiner CSP, CORS, cache de réponses privées, framing et exemptions WAF,
  y compris erreurs précoces et fichiers servis directement par Apache.
- Tests de départ : `Routing/CsrfTest.php`, `RouterTest.php`,
  `Request/WebRequestTest.php` et `Plugins/Security` dans les tests unitaires.

## 04 — ACL, ROOT et isolation des Spaces

- Partir de `Core/Helper/Acl/AclHelper.php`, des WF, des permissions, modèles
  ORM, rôles/groupes et attributions ; examiner aussi pages, langues et menus.
- Relever pour chaque opération l'objet relu au serveur et son Space réel.
  Vérifier lectures, listes, recherches, aperçus, copie/déplacement, délégation
  et appels depuis l'automatisation ou une extension.
- Examiner héritage parent/enfant, droits d'instance, invalidation du cache
  ACL et protection de ROOT lors des modifications et retraits d'attributions.
- Matrice négative : même rôle/autre Space, même Space/autre objet,
  compte bloqué, droit retiré et changement d'identité dans la requête.
- Tests de départ : `AclHelperTest`, `ObjectAclDelegationTest`,
  `RootPermissionPolicyTest`, `RoleSecurityIntegrationTest` et
  `ObjectAclIntegrationTest`, sous `src/tests`.
- Inclure les nouveaux consommateurs : formulaires/réponses et hôtes,
  journal par Space, boîtes et connexions personnelles, sources/catalogues,
  jobs sous principal `user`/`system`, MCP et préparation/rendu de scénario.
  Vérifier notamment le retrait de droit entre publication/enfilement et usage.

## 05 — Connexion, inscription, récupération et Mon compte

- Lire les guides Authentication via [l'architecture](../../ARCHITECTURE.md),
  [Inscription](../../REGISTRATION.md), [Récupération](../../PASSWORD_RESET.md)
  et [Mon compte](../../MY_ACCOUNT.md), puis les contrôleurs, WF et helpers.
- Vérifier mots de passe, comptes bloqués, énumération, brute force, quotas,
  anti-abus des e-mails, unicité et concurrence, jetons expirés/consommés.
- Examiner modification d'e-mail, liaison/déliaison d'identité, dernier moyen
  de connexion et réauthentification. Présenter séparément les choix produit.
- Inclure `WFServiceAccount`, `ServiceAccountTokenHelper`, `api_tokens` et
  l'administration ROOT : compte `service` sans connexion interactive,
  génération/hachage, secret visible à la création seulement, portée de Space,
  expiration/révocation et refus du compte bloqué ou supprimé. Distinguer ces
  jetons d'API des comptes de service Google et des jetons TyCatalog.
- Tests de départ : `LocalPasswordPolicyTest`, `MyAccountTest` et intégrations
  Authentication, Registration, PasswordReset, MyAccount et UserAdmin.

## 06 — Sessions

- Examiner `framework/Session`, les cookies, les gestionnaires PHP/base,
  le stockage, les champs sérialisés et le changement de Space.
- Vérifier fixation, régénération à la connexion, expiration, déconnexion,
  révocation après changement/récupération du mot de passe et blocage du compte.
- Tester plusieurs sessions d'un même compte et les requêtes concurrentes,
  sans présumer que la destruction courante révoque les autres navigateurs.
- Tests de départ : `SessionManagerTest`, `RunSessionTest`, `CsrfTest` et
  les intégrations de connexion/récupération sur base dédiée.

## 07 — SSO et OAuth

- Examiner `WFSso`, `WFOAuthIntegration`, les helpers SSO/OAuth et les callbacks.
- Vérifier `state`, nonce, PKCE selon le flux, issuer, audience, signatures,
  JWKS, dates, identifiant stable, e-mail vérifié et liaison d'un compte existant.
- Examiner URI de retour, rejeu, changement de session pendant le retour,
  politique du Space, chiffrement/renouvellement/révocation des jetons et SSRF.
- Tests de départ : `SsoTest`, `SsoProviderSettingsTest`, `SsoProviderFormTest`.
  Les retours réels OIDC seront exercés avec Yann, sans nouvelle intégration
  externe ni utilisation de secrets de production pour une preuve locale.

## 08 — Entrées serveur, SQL et persistance

- Lire `framework/DB`, l'ORM, `ObjectValidator`, `Forms` et les helpers métier.
- Vérifier paramètres SQL, identifiants/tri dynamiques, listes, pagination,
  affectation de champs non autorisés, JSON, désérialisation, regex et limites.
- Rechercher exécution de code, commandes système, imports, appels dynamiques
  et chemins de configuration ; vérifier leur origine et leur validation.
- Examiner verrous, unicité, doubles soumissions, rollback et effets externes
  avant/après commit ; rapprocher du lot 12 et de l'updater autonome.
- Choisir les tests selon les opérations trouvées ; intégrer MySQL uniquement
  lorsque les garanties de concurrence/persistance l'exigent.

### 08-formulaires — Soumission, réponses et captcha

- Lire [Extensions — Form](../../EXTENSIONS.md#formulaires-utilisateurs-plg_form),
  `Form/WF`, `Form/Definition`, `Form/ExtensionApi/Runtime` et `Core/Captcha`.
  Distinguer `plg_form` des formulaires techniques `framework/Lib/Forms`.
- Suivre publication/preflight/migration des versions, verrous, API des hôtes
  et bindings. Une référence d'hôte ne donne pas un droit de lecture/édition.
- Vérifier signature, expiration et session du jeton public, définition/version
  relues, accès au formulaire, champs inconnus, conditions recalculées et
  `context` serveur. Tester soumission concurrente, unicité et jeton consommé
  après suppression d'une réponse, stockage activé ou désactivé.
- Captcha : création publique bornée et CSRF, purpose/contexte, expiration,
  preuve liée à la soumission et consommation atomique ; examiner les quotas
  sans confondre preuve de travail et autorisation métier.
- Scénarios de préparation/soumission : principaux, patches et divulgation de
  lectures privées, erreurs, conservation des réponses dans les runs ; lot 12.
- Tests à sélectionner : `FormSubmissionTokenTest`, `FormRuntimeEngineTest`,
  `FormConditionFixturesTest`, `PowProofTest`, puis intégrations
  `FormSubmissionIntegrationTest`, `FormCaptchaIntegrationTest`,
  `FormMigrationIntegrationTest` et `FormAdminRefusalIntegrationTest` si nécessaire.

## 09 — HTML, Vue et contenus éditoriaux

- Examiner `framework/Lib/HtmlSanitizer`, `Core/Helper/Page`, composants de page,
  shortcodes, Mermaid, SVG, SCSS, MainTemplate et rendu d'e-mails.
- Suivre sauvegarde, collage, propositions IA, brouillons et anciens formats,
  puis chaque rendu public/admin : échappement HTML/attribut/JSON/URL/CSS.
- Examiner `v-html`, Markdown, DOMPurify, `srcdoc`, sandbox, `postMessage`,
  sérialisation initiale et chargement dynamique d'assets/extensions.
- Suivre `plg_core.custom_js_directory` depuis sa configuration ROOT jusqu'à
  MainTemplate. Vérifier la séparation des fichiers médias, la provenance des
  scripts et l'exclusion des vues administratives, puis les garanties du build
  et du déploiement. [Scripts personnalisés](Reports/LOT-09.md#scripts-javascript-personnalisés)
- Tests de départ : `PageRawHtmlTest`, `PageDocumentTest`, `PageDiagramTest`,
  `PageMermaidTest`, `ShortCodePreviewTest`, `EmailTemplateContentTest` et
  les tests Node `pagePreviewDocument.test.js`, `pageAiTools.test.js`.
- Confier à Yann les essais navigateur précis que les tests ne représentent pas.
- Inclure historique de pages, réponses riches des formulaires, texte des
  notifications, corps SMTP affichés en iframe, et `core.automation-html` :
  sortie `print`/`return`, purification finale, budgets au rendu et confidentialité
  des lectures. Une exécution sans historique peut encore exposer des données.

## 10 — Médias et système de fichiers

- Lire `WFMedia`, `MediaHelper`, `SecureVideoHelper`, `SecureVideoController`,
  gestion des polices et `src/public/.htaccess`.
- Vérifier chemins réels, liens symboliques, encodages de traversée, écrasement,
  MIME/extension, SVG/HTML actifs, fichiers polyglottes et exécution PHP côté web.
- Examiner quotas, édition de texte, renommage du dossier d'un Space,
  téléchargement de polices et serveurs tiers ; archives aux lots 14/15.
- Distinguer droit d'utiliser le gestionnaire et confidentialité de l'URL
  publique. Décider du besoin de médias privés avant toute nouvelle architecture.
- Tests de départ : `MediaHelperTest`, `SpaceMediasRootTest`, `SecureVideoTest`,
  `FontHelperTest` et `FontLibraryIntegrationTest`.

## 11 — Appels externes, IA et e-mails

- Inventorier tous les clients HTTP/SMTP : IA, OIDC, polices, notifications,
  catalogues, distribution et éventuels téléchargements de médias.
- Vérifier URL, DNS IPv4/IPv6, adresses privées/réservées, redirections,
  rebinding DNS, TLS, proxy, délais, taille/décompression des réponses et quotas.
- Examiner données envoyées aux fournisseurs, réponses non fiables, erreurs,
  confirmations des outils IA, ACL au moment de l'action et injection de prompt.
- Vérifier destinataires/en-têtes d'e-mail, modèles, abus d'envoi et coût des
  appels IA ; rapprocher les notifications du lot 12.
- Inclure `Core/Notification/Transport` (ntfy/webhook générique et profils de
  scénario), `PublicUrlGuard`, `IcalFetcher`/`IcalEventReader` et les SDK
  Google Sheets/Agenda. Vérifier DNS épinglé, compression/taille, HTTP/HTTPS
  selon le contrat, expansion des récurrences, permissions de publication et
  données envoyées. Examiner les URL de catalogues et de ZIP au lot 14.
- Tests de départ : `AiGatewayTest`, `AiWorkflowTest`, `MailHelperTest`,
  `EmailRendererTest` et tests Node des outils IA.

## 12 — Automatisation, MCP, jobs, webhooks et cron

- Inclure tout `core_extensions/Automation`, les actions Core, les boutons de
  page et les appels `emit`/`triggerNow`. Ne pas se limiter aux éléments des guides.
- Vérifier validation/interpréteur, capacités accessibles, principal auteur/
  service/utilisateur, permissions actuelles et publication des versions.
- Examiner jetons de bouton, webhook et cron, signature, expiration/rejeu,
  URL à secret, exemptions CSRF/WAF et authentification avant toute action.
- Examiner déduplication, transactions/outbox, boucles, quotas concurrents,
  budgets CPU/mémoire, notifications et nettoyage des données d'exécution.
- Tests de départ : suites unitaires `Core/Automation`, `AutomationPluginTest`,
  `RunSessionTest` et tests Node d'automatisation. Inventorier les scénarios
  d'intégration effectivement disponibles avant de conclure à leur couverture.

### 12-MCP — Code éphémère et comptes de service

- Partir de `AutomationMcpController`, `WFAutomationMcp`, `McpProtocol`,
  `McpToolCatalog`, `McpCodeRunner` et `ServiceAccountTokenHelper`.
- Distinguer le POST authentifié par Bearer des GET documentaires acceptant
  aussi ROOT ; contrôler le principal et les droits sur la ressource réelle.
  Le Space du jeton est un défaut d'exécution ; un autre Space reste accessible
  si le compte y possède les droits, selon le contrat MCP existant.
- Vérifier tous les outils JSON-RPC, la restriction `external` dans le catalogue
  **et** au dispatch, les bornes du langage/payload, les appels directs et
  l'injection de contenu hostile. Examiner `mcp_executions`, les erreurs et la
  révocation après ouverture d'un client ; la session HTTP ne doit pas élargir
  les droits du compte de service.
- Tests disponibles : `McpToolCatalogTest`, `ServiceAccountTokenHelperTest`,
  `AutomationMcpIntegrationTest`, `AutomationMcpDocumentsTest`.

### 12-jobs — Exécution différée et principal système

- Lire [JOBS](../../JOBS.md), `Core/JobQueue`, `ExtensionApi/Job`, les trois
  chemins de déclenchement (worker secret, ping anonyme, exécution admin ROOT),
  les producteurs et handlers Mail/Notification.
- Vérifier secret distinct du CRON, `NoTransaction`, budgets et verrous,
  réservation/bail/reprise, retry/cancel et idempotence des effets externes.
- Examiner les principaux none/user/system, le compte réservé ID 2, le Space
  réel et les droits retirés entre enfilement et exécution. Le ping public
  doit seulement drainer du travail dû ; mesurer ses bornes côté serveur.
- Vérifier payload sans secret ni classe arbitraire, destinataires des handlers,
  atomicité de l'enfilement et du commit métier ; notifications au lot 13.
- Tests disponibles : unités `src/tests/Unit/Job`, `MailJobHandlersTest`,
  intégrations `JobQueueIntegrationTest` et `JobAdminIntegrationTest`.

### 12-transitoire — Rendu public et préparation de formulaire

- Suivre `AutomationTransientRunner`, `PageScenarioHtmlHelper` et
  `FormPublicRuntime` : auteur/Space explicites, sélection des effets permis,
  limites, absence de run/outbox et comportement des erreurs.
- Vérifier qu'une page/formulaire public ne divulgue pas une lecture privée
  du principal auteur ; les deux parcours transitoires autorisent les actions
  pures ou de lecture et excluent écriture/appels externes.
- Inclure les actions de session navigateur : espace de noms par Space,
  valeurs bornées et refus d'écriture sur exécution différée.
- Tests disponibles : `PageAutomationHtmlTest`, `FormPublicRuntimeTest`,
  `PageAutomationHtmlIntegrationTest`, `FormPreparationIntegrationTest`.

## 13 — Chiffrement, journaux et confidentialité

- Lire [Chiffrement](../../CRYPTO.md), [Journaux](../../LOGGING.md),
  `CryptHelper`, les modèles `Hidden`/ACL et les sérialisations API.
- Vérifier génération/stockage des secrets, usages distincts, authentification
  du chiffrement, aléas et comparaisons ; ne pas inventer de cryptographie.
- Examiner rotation/récupération des clés, permissions disque, backups et
  divulgations dans logs, erreurs, URL, HTML, JSON, caches et données de run.
- Lire aussi les sorties autonomes de l'updater et du serveur de distribution,
  non couvertes par le runner principal.
- Tests de départ : `CryptHelperTest`, `LogsTest` et `Framework/LoggingTest`.

### 13-notifications — Audiences, connexions et conservation

- Lire [NOTIFICATIONS](../../NOTIFICATIONS.md), [MAIL](../../MAIL.md),
  `Core/Event`, `AclUserResolver`, `Core/Notification`, `WFAdminJournal`,
  `WFNotification`, `WFNotificationPreferences` et `WFMailLog`.
- Vérifier contenu minimal du journal, audiences bornées et résolution inverse,
  `SYS_EVENT_READ` au Space réel, propriétaire des connexions/préférences,
  permission du webhook, retrait de droit avant fan-out/livraison et comptes
  bloqués/service exclus selon le contrat.
- Vérifier chiffrement des connexions, masquage, essais d'envoi, garde SSRF,
  placeholders et liens, corps SMTP/erreurs privés, rétention/purge et données
  potentiellement personnelles dans les runs. Le mode de formulaire sans
  stockage ne suffit pas à garantir l'absence de copie des réponses.
- Tests disponibles : unités `Core/Notification`, `EventJournalListenerTest`,
  `MailLogHelperTest` ; intégrations Journal, Notification et MailLog selon
  le contrat ciblé, sans appel SMTP/HTTP réel.

### 13-tracking — Collecte d'audience, rétention et géolocalisation

- Suivre collecte au rendu, cookie de refus, événements navigateur et capacités
  de session jusqu'au stockage et à la purge par Space.
- Examiner la provenance de l'IP, les réglages ROOT, la licence et le cycle de
  mise à jour GeoLite2, le chargement du script et ses effets sur le cache.
- Suivre les données d'audience fournies à DataViz. Rattachements 03, 04, 08,
  09, 11, 12, 14 et 16.
  [Périmètre et entrées](Reports/LOT-13-TRACKING-DATAVIZ.md#tracking)

### 13-dataviz — Requêtes et diffusion de tableaux de bord

- Suivre les permissions et le Space des datasets, graphiques et dashboards,
  les conditions de création de SQL libre et les limites de lecture seule.
- Vérifier la visibilité au rendu, les rôles, les jetons de page, le
  rafraîchissement et les sorties Vue/ECharts jusqu'au navigateur.
- Comparer les droits et les données renvoyées dans le catalogue administratif,
  les aperçus et les pages publiées. Rattachements 03, 04, 06, 08, 09 et 16.
  [Périmètre et entrées](Reports/LOT-13-TRACKING-DATAVIZ.md#dataviz)

## 14 — Build, distribution et extensions

- Examiner `build`, `build_extensions`, `update_server`, leurs protocoles,
  l'autoload et le chargement des extensions système/installées.
- Vérifier inclusion/exclusion des fichiers sensibles, bibliothèques réellement
  livrées, provenance, signature Ed25519, liaison manifeste/ZIP, versions,
  compatibilités, taille, chemins, liens et collisions des archives.
- Examiner accès publication/lecture, limites d'upload, rotation/révocation des
  clés, anti-rejeu et possibilité de retour à une version ancienne selon contrat.
- Une extension PHP s'exécute avec les droits de l'application : sa signature
  prouve sa provenance, pas l'innocuité de son code.
- Vérifications ciblées proposées : `php update_server/tests/run.php`,
  `php build_extensions/test.php` et lecture des contrôles de `build/test.php`.
  Les exécuter seulement dans l'environnement requis, avec clés/paquets factices.

### 14-catalogues — Serveur TyCatalog et client d'installation Core

- Lire [EXTENSIONS](../../EXTENSIONS.md), `TyCatalog/Controller`, WF/helpers,
  `Core/WF/Admin/WFExtensionSource`, `WFExtensions` et `Core/Helper/Extension`.
- Publication distante : capacités du jeton par catalogue, portée de l'identité
  du créateur (trace ou autorisation à préciser), HTTPS, ZIP référencé ou uploadé, licence, canal, retrait/réactivation
  et rétention. Distribution : brouillons/versions retirées, notes et archive.
- Client ROOT : sources et clés de confiance, signatures liant manifeste/ZIP,
  compatibilité/dépendances, réseau, chemins/liens/collisions, fichiers privés,
  migration, activation/finalisation/rollback et reprise interrompue.
- Désinstallation : origine catalogue, identité réelle, hook PHP et effets
  fichiers/SQL. Une signature ne confine pas le hook ni le code installé.
- Tests disponibles : unités `Core/ExtensionCatalog` et `Core/TyCatalog`,
  `TyCatalogSchemaTest` ; compléter seulement par les fixtures isolées utiles.

## 15 — Updater, migrations, sauvegarde et restauration

- Examiner `Core/Helper/SystemUpdate`, `src/updater`, le bootstrap de release,
  les états sous `src/var` et la bibliothèque MariaDBBackup.
- Vérifier autorisation ROOT en préparation, portée/secret/révocation du lien
  autonome, CSRF/cookies, contrôle des étapes, verrous et double exécution.
- Examiner extraction/copie/configuration, maintenance, activation, opérations
  interrompues, backup privé, restauration, SQL privilégié et nettoyage.
- Vérifier le parcours depuis un état livré sur fixtures isolées et le risque
  de corruption/perte de données, en plus de la confidentialité et de l'intégrité.
- Tests de départ : unités `Updater`, `SystemUpdateTest`,
  `SystemUpdatePackageTest`, `SystemUpdateResetTest` et intégrations `Updater`.
  Aucune activation ni restauration réelle sur l'installation hébergée.

## 16 — Configuration et préparation du déploiement

- Examiner les valeurs par défaut/exemples, `docker/dev`, `docker/build`,
  Apache/PHP, Adminer/phpMyAdmin/Mailpit/Vite et la séparation DEV/production.
- Vérifier racine HTTP unique, répertoires privés, outils/debug interdits en
  production, erreurs affichées, cookies, contraintes de versions et permissions.
- Préparer une liste courte à vérifier avec Yann sur l'hébergement : TLS/HSTS,
  modules Apache/AllowOverride, droits disque/SQL, comptes SSH/admin, secrets,
  sauvegardes externes et essai de restauration, supervision et conservation.
- La première partie peut être conclue localement ; la seconde reste en attente
  tant que l'hébergement réel n'a pas été examiné avec Yann.

## 17 — Revue croisée et bilan

- Reprendre matrices des lots 01/04 et toutes les fiches ; confronter la
  révision initiale aux changements intervenus pendant l'audit.
- Réexaminer les parcours combinés : XSS vers ROOT, changement d'e-mail vers
  récupération, permission retirée vers automatisation, lecture de logs vers
  secret d'updater, SSRF vers service interne et paquet vers exécution PHP.
- Vérifier corrections, régressions, reports et risques acceptés, sans rouvrir
  des tests coûteux sans raison précise.
- Livrer couverture réelle, limites, priorités résiduelles et mesures de
  prévention récurrentes. Séparer bilan local et validation de l'hébergement.

## Instructions réutilisables pour lancer le travail

Pour actualiser de nouveau le cadrage :

> Actualise le cadrage de Docs/IA/Security à partir du dépôt courant : extensions,
> routes, fichiers, frontières et priorités. Remplace les états dépassés sans
> créer d'historique documentaire ; conserve les preuves utiles aux constats.
> Aucun nouvel audit complet, correctif applicatif ni test de production.

Pour un autre sujet :

> Lance le lot NN de Docs/IA/Security/PLAN.md. Lis le suivi et les décisions
> existantes, analyse le code et ses appels en phase D uniquement. Documente
> les pistes
> UnderReview, les protections et les étapes minimales de confirmation à
> transmettre. Ne crée ni ne lance de tests ou sondes pendant cette détection.
> Ne modifie pas le code applicatif avant ma décision.

Pour confirmer une fiche dans une autre session :

> Reprends SEC-NNN en phase C. Lis sa fiche, la méthode et les décisions. Vérifie
> d'abord les protections qui pourraient invalider l'hypothèse ; utilise ensuite
> le contrôle minimal isolé proposé si nécessaire. Documente preuve et limites,
> puis classe Confirmed ou Dismissed avec motif, ou garde UnderReview si les
> éléments manquent. Ne corrige pas et ne touche pas la production.

Pour une correction décidée :

> Pour SEC-NNN, je retiens l'option X [avec ces précisions]. Réalise la
> correction, les vérifications utiles et les mises à jour documentaires,
> puis indique les risques et essais manuels restants.

Pour commencer la reprise prioritaire :

> Poursuis le lot 04-D de Docs/IA/Security/PLAN.md en détection seule. Lis SUIVI.md,
> Reports/CONTINUATION.md et les inventaires courants ; relève la révision.
> Inclue Form, comptes de service/MCP, jobs, notifications/journal et catalogues.
> Suis les ressources vers leur Space réel et les appels internes différés ou
> transitoires. Documente pistes, protections et contrôles à transmettre sans
> créer ni lancer de tests, ni corriger le code ou les dépendances. Aucun accès
> actif à la production ni banc navigateur complexe.
