# Matrice de couverture de l'audit

## Référentiel et états

La matrice [ASVS.csv](ASVS.csv) référence les **345 exigences** du
[CSV officiel OWASP ASVS 5.0.0](https://raw.githubusercontent.com/OWASP/ASVS/v5.0.0/5.0/docs_en/OWASP_Application_Security_Verification_Standard_5.0.0_en.csv),
publié par le projet [OWASP ASVS](https://asvs.owasp.org/).
Le texte normatif reste dans cette source ; l'export local contient les
identifiants versionnés, l'affectation aux lots et nos preuves attendues.

Empreinte SHA-256 du CSV source utilisé :
`98c8fe911b9edb403af8ee05d3ce8201ecac2659e313b053890a62847cdcf680`.

Le socle de travail comprend les 253 exigences L1/L2. Parmi les 92 L3,
13 renforcements sont retenus pour les frontières de privilèges, les secrets
et l'exécution. Les autres restent identifiés comme complémentaires ou
conditionnels. **Toutes les lignes sont « non vérifiée »** : leur affectation
ne vaut ni conformité, ni acceptation d'un risque, ni décision de correction.
Les lignes rattachées au lot 03 pointent désormais vers ses preuves locales
partielles et ses constats, y compris les corrections ciblées SEC-008/011/012
vérifiées localement ; aucune conformité complète n’en est déduite.

L'applicabilité est provisoire lorsque l'exigence dépend d'une technologie,
d'un rôle OAuth ou d'une politique d'authentification. Aucun contrôle n'a été
retiré pour la seule raison que son mécanisme n'est pas implémenté.

| État de périmètre de l'exigence | Nombre | Traitement attendu |
| --- | --- | --- |
| Socle L1/L2 à examiner | 205 | Prouver le contrôle ou documenter l'écart dans le lot responsable. |
| Technologie à confirmer absente | 7 | Vérifier aussi les dépendances avant une éventuelle exclusion motivée. |
| Rôle/protocole actif non identifié | 44 | Confirmer le rôle exercé et les extensions avant toute exclusion. |
| Politique MFA/IdP à préciser | 16 | Distinguer mécanisme local et contrôle confié à l'IdP ; décision aux lots 05/07. |
| Renforcement L3 retenu | 13 | Examiner explicitement dans les lots affectés. |
| L3 complémentaire à arbitrer | 60 | Décider selon les menaces, sans transformer un report en conformité. |

Les lignes conditionnelles peuvent appartenir à L1/L2 ou à L3 ; les catégories
ci-dessus sont disjointes mais ne constituent pas une ventilation par niveau.
Le niveau original est conservé dans chaque ligne CSV.

## Renforcements retenus

| Identifiant versionné | Point de contrôle propre au projet | Lots principaux |
| --- | --- | --- |
| `v5.0.0-1.3.12` | Regex de routage/WAF et entrées coûteuses. | 03, 08, 12 |
| `v5.0.0-1.5.3` | Accord des parseurs URL/JSON/XML et normalisation entre couches. | 08, 11 |
| `v5.0.0-7.5.3` | Preuve récente d'identité pour actions particulièrement sensibles. | 06, 05, 07 |
| `v5.0.0-8.3.2` | Droits retirés, caches ACL et exécutions différées. | 04, 12 |
| `v5.0.0-8.3.3` | Identité d'origine et intermédiaires auteur/service/action. | 04, 12 |
| `v5.0.0-11.2.4` | Comparaisons et opérations cryptographiques adaptées aux secrets. | 13, 07, 12 |
| `v5.0.0-11.2.5` | Échecs cryptographiques sans divulgation exploitable. | 13, 15 |
| `v5.0.0-11.3.4` | Nonces et données d'initialisation du chiffrement. | 13 |
| `v5.0.0-11.5.2` | Génération de secrets/tokens, y compris appels répétés. | 13, 05, 12 |
| `v5.0.0-13.3.4` | Politique de rotation et récupération des secrets. | 13, 15, 16 |
| `v5.0.0-15.4.2` | Atomicité entre vérification et usage des fichiers/permissions/états. | 08, 04, 12, 15 |
| `v5.0.0-15.4.3` | Cohérence des verrous et récupération d'opérations. | 08, 12, 15 |
| `v5.0.0-16.5.4` | Dernier gestionnaire d'erreurs, entrées autonomes comprises. | 13, 15 |

Cette sélection renforce le cadrage local ; elle ne revendique pas un audit L3.
La décision de réaliser une évolution découverte ici appartient toujours à Yann.

## Apport du lot 02

Le [rapport](Reports/LOT-02.md) et ses [preuves](Evidence/LOT-02/README.md)
rattachent les versions/avis, les sondes et la recherche heuristique de secrets
à la révision du lot 02. L'inventaire des dépendances est figé avant correction ;
les empreintes finales et le rapport identifient précisément les mises à jour.

La ligne principale `v5.0.0-3.6.1` et les lignes associées au lot 02 des
chapitres 13.1–13.4 et 15.2 ne sont pas déclarées conformes : images/outils,
artefacts distribués, transitives et contrôles complets des autres lots manquent.
**Les 345 statuts ASVS restent non vérifiés.** Une correction locale vérifiée
dans une fiche SEC ne vérifie pas à elle seule une exigence ASVS entière.

Les matrices [ROUTES.csv](ROUTES.csv) et [PERIMETRE.csv](PERIMETRE.csv)
décrivent le cadrage courant, identifié par [CURRENT.json](Inventories/CURRENT.json).
Leur actualisation ne renouvelle ni les avis de dépendances ni les validations
des lots 02/03. Les preuves conservées dans `Evidence` restent attachées à leur
révision ; les nouvelles surfaces sont inventoriées ; leur examen local partiel au lot 04
est détaillé dans son rapport, sans validation globale.

## Apport du passage ciblé du lot 04

Le [rapport LOT-04](Reports/LOT-04.md) sépare D (détection), C (confirmation)
et R (correction). Les premières preuves unitaires sont conservées ; le passage
ciblé de détection est terminé, avec des limites explicites et sans clôture de
sécurité globale. Le correctif SEC-013 est vérifié unitairement, SEC-014 reste accepté
explicitement ; SEC-015/016/017 sont des pistes à confirmer.
Aucun de ces états ne vérifie une exigence ASVS entière. Le cadrage ASVS et
ses statuts non vérifiés restent inchangés.

## Apport du passage ciblé du lot 05

Le [rapport LOT-05](Reports/LOT-05.md) couvre la lecture des parcours locaux,
de récupération, Mon compte, administration du profil/mot de passe et jetons
de comptes de service. SEC-018 à SEC-022 restent UnderReview, sans test actif
ni prise de compte démontrée. La confirmation de SEC-018 doit inclure un ROOT
factice et le SMTP d'un autre Space, selon le scénario précisé par Yann.
Les sessions complètes, SSO/OIDC et la protection de l'hébergement restent aux
lots 06/07/16 ; les statuts ASVS restent non vérifiés.

## Apport du passage ciblé du lot 06

Le [rapport LOT-06](Reports/LOT-06.md) couvre les gestionnaires de sessions
SQL/PHP, l'identité HTTP, rotation/révocation et les points d'isolation RunSession.
SEC-023 reste UnderReview : rafraîchissement SQL avant purge d'inactivité,
sans SQL réel ni rejeu de cookie. SEC-013/021 conservent leurs preuves et limites.
Le stockage/GC PHP effectif, la concurrence, le navigateur et l'hébergement
restent non vérifiés. Aucune exigence ASVS entière n'est validée par ce passage ;
les statuts de la matrice restent inchangés.

## Apport du passage ciblé 12-MCP

Le [rapport LOT-12-MCP](Reports/LOT-12-MCP.md) couvre le transport, le jeton,
le principal, les contrôles du registre et les effets observés sur comptes et
médias. SEC-024 à SEC-026 restent UnderReview. Le quota sous concurrence,
la rétention des traces, les effets différés et les autres actions restent à
examiner dans leurs lots. Les statuts ASVS restent inchangés.

## Apport du passage ciblé 12-jobs

Le [rapport LOT-12-JOBS](Reports/LOT-12-JOBS.md) couvre les déclencheurs,
le principal, le verrou, la reprise de bail et les handlers Core.
SEC-027 à SEC-029 restent UnderReview. Le cache de principal reste suivi
dans SEC-013. Concurrence réelle et transports non exercés. Les statuts
ASVS restent inchangés.

## Apport du passage ciblé 08-Form

Le [rapport LOT-08-FORM](Reports/LOT-08-FORM.md) couvre le formulaire
public, le jeton, le captcha, la persistance et les frontières de lecture.
SEC-030 à SEC-032 restent UnderReview. Les hôtes tiers, la concurrence
et les garanties d'hébergement restent à examiner. La matrice ASVS
conserve ses états.

## Apport du passage ciblé 14-catalogues

Le [rapport LOT-14-CATALOGUES](Reports/LOT-14-CATALOGUES.md) suit la
confiance, la publication, la distribution et l'installation d'une
extension. SEC-033 à SEC-036 restent UnderReview. La concurrence et
les interruptions, la configuration réseau et web et le reste de la
chaîne de build et de distribution restent à examiner. La matrice ASVS
conserve ses états.

## Apport du passage ciblé 13-notifications

Le [rapport LOT-13-NOTIFICATIONS](Reports/LOT-13-NOTIFICATIONS.md) suit les
audiences, les journaux, les connexions et la livraison. SEC-037 à SEC-040
restent UnderReview, avec priorité à la révocation des jetons. La
rotation des clés et la rétention effective restent à vérifier.
Les états ASVS restent inchangés.

## Apport du passage ciblé 11-réseau

Le [rapport LOT-11-RESEAU](Reports/LOT-11-RESEAU.md) suit les clients
SMTP, iCal, notifications, catalogues et IA, ainsi que les adaptateurs
Google et MaxMind. SEC-041 à SEC-045 restent UnderReview. Les règles
réseau en déploiement, le SDK Google, les effets des outils IA et les autres
clients sortants restent à examiner. La couverture ASVS reste partielle.

## Cadrage complémentaire de Tracking et DataViz

Les inventaires [Tracking](Inventories/TRACKING.csv) et
[DataViz](Inventories/DATAVIZ.csv) relèvent les sources à la révision `0d83f07`.
Ils complètent les inventaires historiques. Le
[cadrage](Reports/LOT-13-TRACKING-DATAVIZ.md) relie les entrées HTTP, hooks,
datasets et sorties publiques aux lots 03, 04, 06, 08, 09, 11 à 14 et 16.
Le [passage de détection](Reports/LOT-13-TRACKING-DATAVIZ.md#détection-d--diffusion-et-réception-des-événements)
couvre le parcours des datasets natifs et SQL jusqu'aux tableaux de bord et la
réception des événements navigateur. La [relecture de la concurrence et de la rétention](Reports/LOT-13-TRACKING-DATAVIZ.md#détection-d--concurrence-et-rétention-tracking)
complète la lecture du cycle de vie des données Tracking. Le
[passage SQL DataViz](Reports/LOT-13-TRACKING-DATAVIZ.md#détection-d--édition-et-exécution-sql-dataviz)
couvre le déverrouillage, la compilation, les transactions et les budgets.
Le [passage IP et GeoLite2](Reports/LOT-13-TRACKING-DATAVIZ.md#détection-d--ip-et-geolite2-tracking)
couvre le résolveur, le téléchargement et la publication du fichier.
Le [passage sur les sorties DataViz](Reports/LOT-13-TRACKING-DATAVIZ.md#détection-d--sorties-publiques-dataviz)
suit les alias SQL, l'encodage du rendu et les usages du verrou ECharts.
SEC-066 à SEC-077 et SEC-079 restent UnderReview. Les limites effectives du
déploiement, le navigateur et les garanties du stockage restent à examiner.

## Scripts JavaScript personnalisés

Le [passage du lot 09](Reports/LOT-09.md#scripts-javascript-personnalisés)
couvre le réglage de Core, la sélection des fichiers publics et les vues qui
les chargent. SEC-078 reste UnderReview. Les droits disque, le service des
fichiers et leur préservation lors d'une mise à jour restent aux lots 15 et
16. L'inventaire historique des routes conserve sa révision de cadrage.

## Passages ciblés du lot 15

Le [rapport Updater](Reports/LOT-15-UPDATER.md) suit le paquet signé, le lien
autonome, la copie, l'activation et le nettoyage des dossiers. Le
[passage SQL](Reports/LOT-15-UPDATER.md#détection-d--sauvegardes-et-récupération-sql)
couvre le périmètre des sauvegardes, la fidélité de la restauration, l'identité
de la base et la récupération après erreur. SEC-080 à SEC-086 restent
UnderReview. Les migrations particulières des extensions et les garanties
de déploiement restent à qualifier.

## Passage local du lot 16

Le [rapport de déploiement](Reports/LOT-16-DEPLOIEMENT.md) couvre les valeurs
héritées, le build, la séparation DEV/production et la frontière HTTP.
SEC-087 à SEC-089 restent UnderReview. Les contrôles du serveur réel, des
accès, du transport SQL et de la reprise sont préparés pour la vérification
avec Yann.

## Surfaces à examiner et responsabilité

Chaque fichier présent suivi ou non ignoré hors `Docs/IA/Security` est affecté
dans [PERIMETRE.csv](PERIMETRE.csv). Les regroupements ci-dessous précisent les
responsabilités transverses. Les tests sont inventoriés comme support de preuve ;
leur adéquation au domaine devra être établie, pas déduite de leur nom.

| Surface / artefacts | Lots responsables | Preuve à produire |
| --- | --- | --- |
| Bootstrap, Request, Router, runner, réponses et `.htaccess` | 03, 08, 15, 16 | Entrées/refus et comportement avant/après contrôles transverses. |
| ACL, permissions, rôles/groupes, attributions, ORM sérialisé | 04, 08, 13 | Matrice négative acteur/objet/Space ; interdiction de délégation indue. |
| Comptes, inscription, récupération et Mon compte | 05, 06, 07 | Scénarios de prise de compte, anti-abus et opérations sensibles. |
| Sessions PHP/SQL et RunSession | 06, 05, 12 | Fixation/renouvellement, expiration, révocation et identité interne. |
| SSO/OAuth/JWT et clients OIDC | 07, 11, 13 | Flux, validation d'identité, secrets et rejeu. |
| SQL/ORM, Forms, ObjectValidator et helpers | 08, 04 | Paramétrage, champs autorisés, invariants, rollback et concurrence. |
| Form utilisateurs, versions, réponses, bindings et captcha PoW Core | 08, 04, 03, 09, 12, 13 | Jeton/session, contexte serveur, conditions recalculées, migration, anti-rejeu même après suppression, consommation atomique, quotas et confidentialité des réponses. |
| Pages, composants, ancien HTML, SCSS, shortcodes et SVG | 09, 04, 08 | Entrées/rendus sûrs, brouillons et appels IA compris. |
| Vue, stores, `v-html`, previews, Mermaid et bibliothèques publiées | 09, 03, 02 | Isolation navigateur, messages, DOM et versions effectivement livrées. |
| Médias, HLS, polices et répertoires | 10, 04, 11, 16 | Chemins, types actifs, écriture et exposition web ; lecture publique assumée. |
| IA, SMTP, polices distantes, notifications et HTTP | 11, 07, 10, 12, 14 | Destinations, TLS, réponses, coûts et confidentialité. |
| Automatisation entière, actions Core et bouton de page | 12, 04, 08, 13 | Principaux, permissions actuelles, authentification, budgets et transactions. |
| Comptes de service, api_tokens et MCP | 05, 12, 04, 08, 13 | Expiration/révocation, compte actif, Space par défaut et autorisation sur la ressource réelle, actions autorisées au dispatch, budgets et confidentialité de mcp_executions. |
| Rendu HTML de scénario, préparation Form et actions de session | 09, 12, 04, 13 | Effets permis, principal auteur, confidentialité des lectures, patches, purification, namespace de session et absence d'écriture sur run différé. |
| File de jobs, worker secret, ping public, admin ROOT et handlers | 12, 04, 08, 11, 13 | Principal none/user/system, droits actuels, payload sans secret, bail/reprise/idempotence, budgets et bornes serveur des déclencheurs. |
| Journal métier, audiences, fan-out et notifications personnelles | 13, 04, 08, 12 | Permission par Space, destinataires bornés, propriétaire, compte bloqué/service et retrait des droits entre événement et livraison. |
| Connexions personnelles, ntfy/webhook et journaux SMTP | 11, 13, 04, 09, 12 | URL publique épinglée, permission du canal, chiffrement, secrets masqués, HTML isolé et rétention des données personnelles. |
| Google Sheets/Agenda et lecture iCal | 11, 12, 13, 02 | Identifiants chiffrés, droits de publication/action, données externes non fiables, SSRF, taille/décompression et expansion des récurrences. |
| Security : politique, en-têtes, WAF et exemptions | 03, 04, 09 | Défauts, modes effectifs et absence de confiance excessive dans le WAF. |
| CryptHelper, secrets fournisseurs, logs et erreurs | 13, 02, 07, 12, 15 | Confidentialité de bout en bout, crypto, rotation et diagnostics. |
| Composer, npm, Mermaid, LMS et bibliothèques copiées | 02, 09, 14 | Inventaire des versions embarquées et avis applicables. |
| Build système/extension, publication, distribution et signatures | 14, 02, 15 | Chaîne de confiance, paquets altérés, exclusions et clés. |
| TyCatalog serveur et client Core d'installation/mise à jour/désinstallation | 14, 04, 10, 11, 13 | Capacités Bearer, catalogue/version/licence/canal réels, signature du paquet, compatibilité, extraction, rollback et hook PHP. |
| Chargement des extensions, Tools, TyCatalog, Automation, Form, LMS, Matrix dormant, Test | 14, 16, 04, 02 | Conditions d'activation et réaudit obligatoire de toute nouvelle exposition. |
| Updater, états, backup MariaDB et migrations | 15, 13, 08 | États/verrous, actions autonomes, interruption et récupération isolée. |
| Docker, outils SQL, exemples de configuration et commandes | 16, 02, 14 | Séparation DEV/production et conditions requises par le déploiement. |
| Hébergement, proxy, droits SQL/disque, TLS et sauvegardes externes | 16 avec Yann | Preuves de configuration réelle ; non observées dans cet audit local. |
| Tests/fixtures, guides et métadonnées | Lot métier concerné puis 17 | Fiabilité des preuves, cohérence des contrats et absence de trou de couverture. |

## Rattachement des nouvelles surfaces à ASVS

Les identifiants restent ceux d'ASVS 5.0.0 ; aucun référentiel nouveau n'est
ajouté et aucun statut n'est validé par le cadrage. La colonne `preuve_attendue`
du CSV précise les nouvelles surfaces pour les groupes concernés :

| Frontière | Groupes du CSV à examiner | Lots |
| --- | --- | --- |
| Formulaires, conditions, captcha et rejeu | 2.2 (logique métier), 4 (API), 8 (autorisation), 15.4 (concurrence) | 08, 03, 04 |
| Comptes de service/MCP, jobs et contexte transitoire | 4 (API), 8 (autorisation), 13.3 (secrets), 15.4 (concurrence) | 05, 12, 04, 13 |
| Audiences, connexions, corps SMTP et traces | 8 (autorisation), 13.3–13.4 (secrets/configuration), 14 (données), 16 (journalisation) | 13, 04, 11 |
| Réseau iCal/notifications/catalogues et paquets PHP | 1 (encodage/assainissement), 3.6 (dépendances), 12 (communications), 15.2 (architecture) | 11, 14, 02, 09 |

Ce rattachement guide les analyses ; l'applicabilité exacte de chaque exigence
reste à qualifier dans son lot. Ne pas déduire d'un test nommé « sécurité »
qu'une exigence entière ou tous ses consommateurs sont couverts.

## Conditions de clôture de la couverture

Chaque lot doit renseigner ses preuves et écarts pour les routes, fichiers et
exigences dont il est responsable. Remplacer le statut courant au lieu d'ajouter
une chronologie de résultats. Distinguer : vérifiée, écart constaté, non applicable
justifiée, reportée avec motif, et non vérifiée faute de preuve.

Le [bilan du lot 17](Reports/LOT-17-BILAN.md#couverture-restante) rapproche les
inventaires, les preuves ACL et le registre de la révision actuelle. Il indique
les familles encore partielles et les vérifications qu'elles requièrent.
Les 345 statuts ASVS restent non vérifiés, avec 63 entrées qui référencent
des preuves locales partielles. SEC-014 reste la seule acceptation explicite
de risque du registre.
