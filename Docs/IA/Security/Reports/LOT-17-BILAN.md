# Lot 17 — Revue croisée et bilan local

Revue statique à la révision `41b34e13cf75b0fc944f1aff5683ad6f3279ff33`.
Le dernier commit reprend le lot 16 et touche uniquement le dossier d'audit.
Le bilan rassemble les résultats de la détection locale. La confirmation des
pistes, les décisions de correction et la validation de l'hébergement restent
ouvertes.

## Registre et révisions

| État | Fiches | Portée |
| --- | ---: | --- |
| UnderReview | 76 | Causes ou conditions d'exposition à qualifier. |
| Confirmed | 2 | SEC-009 (déconnexion GET) et SEC-013 (autorisation de scénario sous un compte auteur bloqué), confirmés localement sur leurs périmètres respectifs. |
| Resolved | 9 | SEC-001 à SEC-005, SEC-007, SEC-008, SEC-011 et SEC-012. Les validations restent attachées aux sources et périmètres des preuves historiques. |
| AcceptedRisks | 1 | SEC-014, effet global de la suppression d'un compte accepté par Yann. L'acceptation couvre les conditions de suppression actuelles. |
| Dismissed | 1 | SEC-006, limitée à l'avis retiré sur picomatch. |

Les 89 fiches ont chacune une entrée unique dans le registre. Aucun
classement ni acceptation n'a changé dans cette revue.
[Registre](../SUIVI.md#registre-des-constats) · [SEC-013](../Findings/Confirmed/SEC-013.md) · [SEC-014](../Findings/AcceptedRisks/SEC-014.md)

| Référence | Rapprochement avec la révision actuelle |
| --- | --- |
| Cadrage du lot 01 (`c1fe3c6`) | Les **414 déclarations HTTP** et **2 019 fichiers** restent les mesures de ce cadrage. Le diff sur `src`, les outils de build/distribution, Docker et `version.json` donne **146 fichiers**, dont 116 ajouts et 30 modifications. Les principales évolutions sont Tracking, DataViz, le droit de configuration des extensions et le JS personnalisé. |
| Compléments Tracking et DataViz (`0d83f07`) | Les compléments inventorient 24 déclarations HTTP et 125 chemins uniques en comptant les intégrations et tests. Parmi ces chemins, seul le menu d'administration a changé depuis cette révision. Son entrée Extensions exige désormais ROOT. La migration Core `1.1.21` retire l'ancien droit sans élever les rôles qui le détenaient. Son application sur la base de production reste à établir. |
| ACL et Spaces (`9e6a389`) | Parmi les 41 chemins répertoriés dans les preuves du lot 04, seul `Permissions.php` a changé. La signature d'édition d'extension par défaut et la migration sont traitées dans le complément ROOT du lot 04. Les preuves ACL existantes restent bornées aux WF et aux fixtures qu'elles exerçaient. |
| JS personnalisé (`c05a8c6`) | Aucun changement hors dossier d'audit depuis ce commit. L'exclusion de l'administration (SEC-078) et la conservation du dossier pendant les mises à jour (SEC-082) restent ouvertes. |
| Verrous du lot 02 | Le verrou Composer ajoute quatre paquets liés à GeoIP depuis le cadrage. Le verrou RIA ajoute CodeMirror SQL, ECharts, zrender et tslib. Les versions existantes de ces deux verrous sont conservées dans le diff. Les verrous npm de LMS et Mermaid sont inchangés. Le relevé de versions ne qualifie ni les nouveaux avis ni le contenu des artefacts livrés. |

[Lot 01](../LOT-01.md) · [Lot 02](LOT-02.md#verrous-et-build-courants) · [Lot 04](LOT-04.md#configuration-des-extensions) · [41 chemins du lot 04](../Evidence/LOT-04/detection-sources.json) · [Tracking et DataViz](LOT-13-TRACKING-DATAVIZ.md) · [JS personnalisé](LOT-09.md#scripts-javascript-personnalisés)

## Chaînes combinées

| Chaîne revue | Limite établie et contrôle restant |
| --- | --- |
| Contenu actif et session ROOT | Le renommage média reste soumis au contrôle du Space, et le `.htaccess` prévoit une CSP pour les SVG. La validation du contenu à l'arrivée sous ce format et les en-têtes réellement appliqués restent à qualifier. Le JS personnalisé relève d'une configuration ROOT, avec un cas d'exclusion de l'administration encore ouvert. Aucune exécution dans une session ROOT n'a été établie. [SEC-056](../Findings/UnderReview/SEC-056.md) · [SEC-078](../Findings/UnderReview/SEC-078.md) |
| Changement d'e-mail et récupération | Les changements en session et administratifs ont des contrôles distincts. Le parcours administratif protège les comptes ROOT. La récupération utilise le SMTP du Space demandeur pour un compte global éligible. La séparation des droits sur le profil et sur la récupération ainsi que la provenance du canal de récupération restent à confirmer. [SEC-018](../Findings/UnderReview/SEC-018.md) · [SEC-019](../Findings/UnderReview/SEC-019.md) · [SEC-022](../Findings/UnderReview/SEC-022.md) |
| Blocage, retrait d'un droit et automatisation | La preuve existante sur l'exécution auteur montre un refus après retrait de la permission et une autorisation conservée après blocage du compte. Le dispatch vérifie les permissions dans son contexte d'exécution. Les caches des jobs et les effets déjà enfilés imposent de distinguer les nouvelles exécutions, la réutilisation d'un contexte et les livraisons en attente. [SEC-013](../Findings/Confirmed/SEC-013.md) · [SEC-028](../Findings/UnderReview/SEC-028.md) · [SEC-040](../Findings/UnderReview/SEC-040.md) |
| Lecture de journaux et lien Updater | Le WF des logs techniques exige ROOT. Les traces d'exception excluent les messages et masquent les chemins des points d'entrée secrets. Les journaux d'accès du frontal et du proxy relèvent de l'hébergement. La réponse de migration du moteur autonome soulève un risque distinct de divulgation. [WFLogs](../../../../src/releases/vdev/core_extensions/Core/WF/WFLogs.php) · [Projection des logs](../../../../src/releases/vdev/framework/Logging/LogRecord.php) · [SEC-080](../Findings/UnderReview/SEC-080.md) · [Lot 16](LOT-16-DEPLOIEMENT.md#vérifications-dhébergement-à-faire-avec-yann) |
| Appels sortants et services internes | Les clients qui valident puis épinglent la résolution ont une protection conditionnée au trajet réseau réel. Le test SMTP et le pilote OAuth générique relèvent de politiques distinctes. Les destinations et la résolution du proxy sortant restent à qualifier. Aucun accès à un service interne n'a été établi. [SEC-042](../Findings/UnderReview/SEC-042.md) · [SEC-043](../Findings/UnderReview/SEC-043.md) · [SEC-053](../Findings/UnderReview/SEC-053.md) |
| Paquet distribué et exécution PHP | La signature et l'empreinte lient le paquet aux clés de confiance configurées. Le code PHP installé s'exécute avec les droits de l'application. L'association à la source installée, les limites des hooks et la reprise après échec restent à qualifier pour les extensions et les releases. [SEC-033](../Findings/UnderReview/SEC-033.md) · [SEC-034](../Findings/UnderReview/SEC-034.md) · [Lot 15](LOT-15-UPDATER.md) |

## Couverture restante

Les exports du lot 01 et les compléments d'extension restent attachés à leur
révision. Le CSV ASVS contient **345 exigences non vérifiées**, dont 63 avec
des références à des preuves partielles des lots 02/03. La revue conserve
ces statuts. Les rapports des autres lots documentent les contrôles lus et
les refus ciblés au niveau des parcours.
[Périmètre](../PERIMETRE.csv) · [Routes](../ROUTES.csv) · [Matrice ASVS](../ASVS.csv) · [Couverture](../COUVERTURE.md)

| Périmètre à reprendre | Limite et motif |
| --- | --- |
| Entrées HTTP, ACL, données et concurrence | Les tests de frontières locaux couvrent des WF choisis. Le routage issu des menus, les branches de persistance hors Form/DataViz et les accès SQL réels nécessitent des fixtures représentatives et des refus ciblés. [Lots 03](LOT-03.md), [04](LOT-04.md) et [08](LOT-08-FORM.md) |
| Automatisation transitoire et traitements différés | Les frontières des principals et plusieurs actions ont été lues. L'inventaire des effets du catalogue complet, les cumuls de budget et les reprises concurrentes restent incomplets. [Lot 12 du plan](../PLAN.md#12--automatisation-mcp-jobs-webhooks-et-cron) |
| Contenus, confidentialité et intégrations | Les tests de navigateur, les usages SSO et IA complets, la confidentialité des données de Tracking/DataViz et la rotation des secrets restent partiels. Certaines conclusions dépendent d'une configuration ou d'un acteur réel encore non attestés. [Lots 07](LOT-07.md), [09](LOT-09.md), [11](LOT-11-RESEAU.md) et [13](LOT-13-TRACKING-DATAVIZ.md) |
| Dépendances, publication et restauration | Les versions et chaînes de vérification ont été rapprochées des sources. Le ZIP effectivement livré, les bibliothèques copiées, les images exécutées et la restauration complète restent à établir. La reprise SQL requiert un environnement isolé représentatif. [Lots 02](LOT-02.md), [14](LOT-14-CATALOGUES.md) et [15](LOT-15-UPDATER.md) |
| Hébergement | La release déployée, les réglages, TLS/proxy, permissions, cache, accès aux logs et récupération externe restent à vérifier avec Yann à partir de la liste préparée. [Lot 16](LOT-16-DEPLOIEMENT.md) |

## Priorités de reprise

1. **Défaut confirmé SEC-013.** Yann demande déjà l'arrêt des exécutions sous
   un compte bloqué. Définir la portée de la correction pour les nouveaux
   runs, les contextes réutilisés et les effets déjà acceptés dans la file.
   SEC-009 reste une décision distincte sur la déconnexion.
2. **Compte ROOT et secrets.** Qualifier SEC-087 et SEC-088 avant l'exposition
   d'une nouvelle installation. Pour les sites existants, attester le
   remplacement des valeurs livrées et qualifier SEC-018 (canal de
   récupération), SEC-040 (révocation) et SEC-041 (secret SMTP).
3. **Séparation des droits.** Confirmer les refus attendus pour SEC-015
   (délégation), SEC-056 (contenu SVG) et SEC-066/067 (publication DataViz).
   Rapprocher SEC-010, SEC-075 et SEC-089 des réglages de déploiement.
4. **Récupération.** Qualifier SEC-083 à SEC-086 en environnement isolé et
   vérifier avec Yann l'existence d'une sauvegarde externe exploitable.

À chaque livraison qui modifie une frontière d'accès, vérifier le refus sur
le Space réel, le retrait du droit et le parcours légitime correspondant.
Lors d'un changement des verrous ou du build, rapprocher les dépendances
livrées du ZIP produit. Lors d'un changement de l'Updater ou de
l'hébergement, revoir la confidentialité du lien et la capacité de restaurer
une sauvegarde externe en environnement isolé.

## Vérifications et clôture

Registre, états des fiches, différences Git, inventaires, verrous et chaînes
ciblées relus. Liens et diff documentaire contrôlés. Aucun test applicatif,
scan, installation de dépendances, build ou accès à l'hébergement dans ce
passage. `DERNIER_AUDIT` reste à `aucun` tant qu'un audit complet de
référence n'est pas établi.
[Couverture](../COUVERTURE.md) · [Point de reprise](CONTINUATION.md)
