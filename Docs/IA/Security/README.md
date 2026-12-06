# Audit de sécurité du projet

## Périmètre et état courant

Périmètre retenu avec Yann : **dépôt complet et essais locaux isolés**,
comprenant le framework, les extensions présentes, le frontend, les dépendances,
les outils, les builds, la distribution, l'updater et les configurations
versionnées. L'hébergement réel sera contrôlé ensuite avec lui.

Le cadrage décrit les sources de la révision
`c1fe3c6fb31f7a50238a162deac0d79a85dffa70`. Il comprend Form et son captcha,
les comptes de service/MCP, les jobs, le journal et les notifications, TyCatalog
et le client d'installation, les intégrations Google/iCal et les rendus de
scénarios. [Les inventaires](Inventories/CURRENT.json) recensent **414 déclarations
de routes dans 52 classes** et **2019 fichiers**. Les 263 déclarations hors
Matrix/Test sont des candidates conditionnées au chargement des extensions,
pas les routes observées sur l'installation hébergée.

Les extensions Core Tracking et DataViz ont un cadrage complémentaire sur la
révision `0d83f07`. Il recense leurs fichiers et 24 déclarations HTTP, et situe
la frontière entre collecte d'audience, requêtes et diffusion de tableaux de
bord. Un premier passage de détection documente SEC-066 à SEC-068 sur la
révocation de la visibilité des pages, la diffusion des datasets SQL et
l'application du refus ou de l'inactivité à la réception des événements.
Le passage suivant documente SEC-069 à SEC-071 sur les plafonds concurrents,
la cohérence des temps de visite et la reprise de la purge Tracking.
La lecture du moteur SQL DataViz documente SEC-072 à SEC-074 sur le contexte
des paramètres, les transactions de rendu et le coût cumulé des dashboards.
SEC-075 à SEC-077 couvrent la confiance donnée aux en-têtes proxy de Tracking,
les redirections GeoLite2 et le remplacement de sa base locale.
SEC-079 documente la construction SQL des alias de graphique.
[Cadrage et détection Tracking/DataViz](Reports/LOT-13-TRACKING-DATAVIZ.md)

Le code des scripts JavaScript personnalisés a été intégré à la cartographie
et relu. SEC-078 couvre l'exclusion de l'administration lorsqu'une entrée
d'accueil change de type. [Passage du lot 09](Reports/LOT-09.md#scripts-javascript-personnalisés)

Le [premier passage sur l'Updater](Reports/LOT-15-UPDATER.md) couvre le lien
autonome, la préparation, l'activation et les fichiers publics locaux.
Le second passage suit les sauvegardes, migrations et restaurations SQL.
SEC-080 à SEC-086 restent à confirmer.

Le [passage local sur le déploiement](Reports/LOT-16-DEPLOIEMENT.md) couvre
la configuration livrée, le build, Apache et la séparation DEV/production.
SEC-087 à SEC-089 portent sur le premier compte ROOT, le secret
d'installation et le HTTPS de l'Updater. L'hébergement reste à vérifier
avec Yann.

Le [bilan local du lot 17](Reports/LOT-17-BILAN.md) rapproche les 89 fiches
des changements depuis le cadrage et indique les priorités de confirmation.
La matrice ASVS reste non vérifiée à l'échelle de chaque exigence.

Le cadrage remplace les descriptions dépassées ; Git conserve leur historique.
Les preuves utiles restent liées à leur révision. Le [lot 04](Reports/LOT-04.md)
a terminé son passage ciblé de détection locale ; SEC-013 est confirmé sur
son périmètre, SEC-014 accepté et SEC-015/016/017 restent à confirmer. Les
limites de couverture et les confirmations différées restent explicites. Les lots 02/03
conservent leurs preuves limitées ; ils ne valident pas les sources modifiées
depuis. Le [lot 05](Reports/LOT-05.md) a aussi terminé un passage ciblé de détection :
SEC-018 à SEC-022 sont à confirmer, en priorité la récupération ROOT via SMTP
d'un autre Space. Le [lot 06](Reports/LOT-06.md) a terminé un passage ciblé
sur les sessions : SEC-023 (expiration SQL) reste à confirmer ; les limites
de révocation suivent SEC-013/021. Le [sous-lot 12-MCP](Reports/LOT-12-MCP.md)
a terminé un passage ciblé de détection. SEC-024 à SEC-026 restent à confirmer.
Le [sous-lot 12-jobs](Reports/LOT-12-JOBS.md) a documenté SEC-027 à SEC-029.
Le [sous-lot 08-Form](Reports/LOT-08-FORM.md) a documenté SEC-030 à SEC-032.
Le [sous-lot 14-catalogues](Reports/LOT-14-CATALOGUES.md) a documenté
SEC-033 à SEC-036. Le [sous-lot 13-notifications](Reports/LOT-13-NOTIFICATIONS.md)
a documenté SEC-037 à SEC-040, dont la révocation des jetons de service à
confirmer en priorité. Le [sous-lot 11-réseau](Reports/LOT-11-RESEAU.md)
a documenté SEC-041 à SEC-045, dont la réutilisation du mot de passe SMTP
à confirmer en priorité. La [reprise du lot 02](Reports/LOT-02.md#verrous-et-build-courants)
a actualisé les avis sur les verrous et ajouté SEC-046/047. Le
[passage ciblé du lot 03](Reports/LOT-03.md#exceptions-http-et-téléchargements-courants)
a documenté SEC-048/049/050 sur les exceptions HTTP. Le
[lot 07](Reports/LOT-07.md) a documenté SEC-051 à SEC-055 sur les
identités fédérées, le transport et les autorisations OAuth. Le
[lot 09](Reports/LOT-09.md) a documenté SEC-056 à SEC-060 sur les SVG,
les scénarios de rendu et les styles publics. Le
[lot 10](Reports/LOT-10.md) a documenté SEC-061 à SEC-065 sur les
chemins, les écritures média, la livraison des polices et le flux HLS.
Les lots 16 et 17 et les parties restantes des lots 08 et 11 à 15 restent à
étudier.
**Aucune conclusion de sécurité globale n'est acquise.**

Yann indique que sa propre installation est la seule production actuelle.
Sa composition exacte reste à rapprocher du dépôt avec lui ;
`tests.yanntassy.fr` reste une production à préserver. Le cadrage n'autorise
aucun scan ni essai actif sur cet hébergement.

## Audit automatique différentiel

Un workflow analyse les changements de `security_X` depuis un **SHA de
référence** consigné dans [`DERNIER_AUDIT`](DERNIER_AUDIT) : il publie un rapport
daté sous `Reports/` puis avance cette référence. Il ne corrige rien ; les
constats remontent dans `dev_X_Y` par un merge décidé par Yann.

L'objet de l'analyse est le **dépôt dans son état actuel**, pas le patch : les
changements indiquent où regarder, et l'agent lit le code complet autour d'eux,
puis trace les **impacts hors des zones modifiées** — appelants d'un helper
partagé, nouveaux points d'entrée, droits élargis, données relues ailleurs. Le
rapport consigne l'état analysé et le périmètre d'impact réellement examiné.

L'agent rédige une **fiche par constat** dans
[`Findings/Auto/`](Findings/README.md) (`AUTO-NNN.md`), au fil de la découverte,
et sa réponse finale n'est qu'un index. Ces fiches sont conservées et poussées
pour être traitées en développement ; tout le reste de ce qu'il écrit est
abandonné (retour au commit de départ).

`Auto/` reste séparé de `UnderReview`, `Confirmed` et `Resolved` : un constat
automatique n'est pas qualifié. Les identifiants `AUTO-NNN` ne recouvrent jamais
les `SEC-NNN` du registre. Les identifiants Git sont retirés pendant l'analyse,
et la publication reprend la main sur une branche désignée explicitement. Un
audit raté se jette : supprimer la branche et la recréer suffit.

Sans SHA valide, **aucune analyse n'est lancée** : comparer à `dev_X_Y` ne
montrerait rien, les deux branches ayant le même contenu après un merge. Le
workflow l'annonce explicitement au lieu de laisser croire à un audit réussi.

Les remarques qui ne sont pas des vulnérabilités — cohérence d'un guide avec
le code, code mort, test manquant, dette — sont rangées dans un fichier
compagnon `Reports/AUTO-<date>-<sha>-observations.md`. Elles ne reçoivent ni
identifiant ni gravité et ne figurent pas au registre des constats.

Cet audit **ne remplace pas** les lots ci-dessous : il part des changements
pour suivre leurs impacts, alors que les lots couvrent aussi les domaines
inchangés à travers les routes, les ACL et les Spaces. Il
signale les régressions nouvelles ; il ne produit pas de conclusion globale.

| Document | Rôle |
| --- | --- |
| [Plan des lots](PLAN.md) | Ordre conseillé, points d'entrée, vérifications et commandes de lancement en conversation. |
| [Cartographie courante](CARTOGRAPHIE.md) | Actifs, frontières de confiance, limites connues et écarts entre guides et code. |
| [Suivi](SUIVI.md) | État actuel des lots, registre des constats et modèle de fiche. |
| [Modèles et effort](MODELES.md) | Réglages proposés selon la difficulté et le budget. |
| [Cadrage du lot 01](LOT-01.md) | Périmètre courant, décisions et limites de l'inventaire. |
| [Rapport du lot 02](Reports/LOT-02.md), [point de reprise](Reports/CONTINUATION.md) | Résultats des dépendances, corrections vérifiées et compléments ouverts ; point de reprise courant partagé avec le lot 03. |
| [Rapport du lot 03](Reports/LOT-03.md), [preuves](Evidence/LOT-03/README.md) | Preuves HTTP locales, trois corrections vérifiées et points ouverts à réexaminer avec les nouveaux usages. |
| [Rapport du lot 04](Reports/LOT-04.md), [reprise](Reports/CONTINUATION.md) | Détection ACL/Spaces, pistes à confirmer et preuves locales déjà acquises. |
| [Rapport du lot 05](Reports/LOT-05.md) | Détection comptes/authentification, récupération ROOT/SMTP, changements d'e-mail, anti-abus et révocation ; cinq pistes à confirmer. |
| [Rapport du lot 06](Reports/LOT-06.md), [sources](Evidence/LOT-06/detection-sources.json) | Détection sessions SQL/PHP, expiration, rotation, révocation et isolation RunSession ; SEC-023 à confirmer. |
| [Rapport du lot 12-MCP](Reports/LOT-12-MCP.md) | Jetons de service, dispatch, effets et audit des exécutions. SEC-024 à SEC-026 à confirmer. |
| [Rapport du lot 12-jobs](Reports/LOT-12-JOBS.md) | Déclencheurs, principaux, réservation et reprise, SMTP et notifications. SEC-027 à SEC-029 à confirmer. |
| [Rapport du lot 08-Form](Reports/LOT-08-FORM.md) | Soumission publique, captcha, anti-rejeu et réponses. SEC-030 à SEC-032 à confirmer. |
| [Rapport du lot 14-catalogues](Reports/LOT-14-CATALOGUES.md) | Confiance, publication, ZIP, installation, mise à jour et désinstallation. SEC-033 à SEC-036 à confirmer. |
| [Rapport du lot 13-notifications](Reports/LOT-13-NOTIFICATIONS.md) | Audiences, préférences, transports, journal et confidentialité. SEC-037 à SEC-040 à confirmer. |
| [Rapport du lot 11-réseau](Reports/LOT-11-RESEAU.md) | SMTP, destinations HTTP, iCal, SDK Google et fournisseurs IA. SEC-041 à SEC-045 à confirmer. |
| [Constats](Findings/README.md) | Fiches par cause, classées selon leur état ; un avis amont n'est pas une exploitation applicative démontrée. |
| [Preuves du lot 02](Evidence/LOT-02/README.md), [inventaire initial](Inventories/DEPENDANCES-LOT-02.csv) | Audits, sondes et empreintes avant/après ; inventaire figé avant correction, pas une SBOM du déploiement. |
| [Actualisation Composer du lot 02](Evidence/LOT-02/ComposerRefresh/README.md), [inventaire de cette analyse](Inventories/COMPOSER-CURRENT-LOT-02.csv) | Preuves liées au lot 02 ; malgré son nom, ce CSV n'est pas l'inventaire du verrou actuel. |
| [Entrées et contrôles](ENTREES.md), [routes](ROUTES.csv) | Entrées HTTP, dynamiques et autonomes, cibles et protections à éprouver. |
| [Métadonnées des inventaires](Inventories/CURRENT.json) | Révision source, méthode d'extraction, comptes et empreintes des CSV courants. |
| [Modèle de menace](MENACES.md) | Actifs, acteurs, frontières de confiance et scénarios d'abus. |
| [Couverture](COUVERTURE.md), [ASVS](ASVS.csv), [périmètre](PERIMETRE.csv) | Exigences et fichiers affectés aux lots, avec preuves restant à établir. |

Les [guides techniques](../../README.md) restent la source des contrats.
Ce dossier conserve l'état de l'audit, ses preuves et les décisions en attente ;
les décisions techniques durables vont ensuite dans les guides concernés.
Ne pas accumuler de journal daté : remplacer les états devenus obsolètes.

Le classement retenu est `Findings/{UnderReview,Confirmed,Resolved,AcceptedRisks,Dismissed}`,
`Reports`, `Evidence` et `Inventories`. Les catégories vides sont décrites dans
l'index des constats et seront créées à leur première fiche. Les matrices du
lot 01 restent à leur emplacement actuel pour préserver leurs références.

## Méthode par sujet : trois phases séparées

Le mode courant demandé par Yann est **la détection seule** : réserver cette
session à la recherche et au raisonnement de sécurité. La confirmation pourra
être reprise avec une autre IA ou par Yann. Ne pas écrire ni lancer de nouveaux
tests, sondes, campagnes ou environnements pour confirmer les pistes pendant
cette phase. Les preuves et tests déjà produits restent disponibles.

| Phase | Travail et livrable | Limite |
| --- | --- | --- |
| D — Détection | Lire les contrats et le code, suivre entrée → contrôles → effet, rechercher les protections en aval et créer une fiche `UnderReview` exploitable. Consigner fichiers lus, révision, incertitudes et contrôle minimal à reprendre. | Une suspicion n'est pas une vulnérabilité confirmée. Pas de correction ni de reproduction active. |
| C — Confirmation | Sur demande distincte, reprendre une fiche, tenter de l'invalider, préciser l'exposition et réaliser le contrôle minimal utile. Déplacer vers `Confirmed` si la preuve suffit, ou `Dismissed` si elle est réfutée. | Un résultat de test simulé ne prouve pas l'orchestration complète ni l'exposition en production. Une analyse statique complète peut suffire : la nature de la preuve doit être explicite. |
| R — Correction et vérification | Après décision de Yann sur le périmètre, corriger, vérifier le refus de l'abus et le parcours légitime, mettre à jour le contrat puis classer `Resolved` sur le périmètre vérifié. | Confirmer un défaut ou choisir un comportement n'autorise pas implicitement son implémentation. |

Chaque lot indique séparément ses phases D/C/R. La détection peut avancer
pendant que des fiches attendent confirmation ; une phase D terminée ne clôt
pas la sécurité du lot. Les tests cités dans le plan sont des pistes pour C/R,
pas des commandes à exécuter automatiquement en D.

Rechercher invité, compte bloqué, autre utilisateur ou Space, héritage,
permission retirée, appel direct, concurrence et rejeu. Ne pas accumuler des
alertes sur une simple absence de contrôle local sans suivre l'appelant et les
protections en aval. Distinguer une hypothèse exploitable, une limite volontaire
et une observation technique sans impact de sécurité établi.

Une faiblesse grave crédible est signalée immédiatement, avec son incertitude.
Les décisions fonctionnelles restent à Yann ; sa disponibilité n'impose pas de
l'interrompre pour qualifier chaque piste. Aucune mesure de confinement ni
correction applicative n'est autorisée par la seule détection.

## Ce que doit livrer chaque analyse

- Une conclusion courte, les fichiers examinés et les éléments non couverts.
- Des constats ordonnés par risque, avec identifiant stable, emplacement précis,
  acteur, préconditions, impact, preuve et niveau de confiance.
- Les protections déjà présentes et les raisons qui limitent l'exploitation.
- Les choix à trancher, les conséquences fonctionnelles et la recommandation.
- Les vérifications réellement réalisées et celles proposées à Yann.
- La mise à jour du suivi, sans déclarer une correction vérifiée sur la seule
  base d'une modification de code.

La gravité et la certitude sont distinctes. Une conséquence grave supposée
ne devient pas une vulnérabilité démontrée. Une limite volontaire peut demander
une décision produit sans constituer un défaut d'implémentation.

## Vérifications proportionnées

En phase D, privilégier la lecture ciblée et noter les contrôles à confier
à la phase C, sans les exécuter. En C/R, suivre le [guide de vérification](../VERIFICATION.md)
et choisir des tests proportionnés sur fixtures isolées. Les contrôles légers
de cohérence des documents restent possibles pendant D.

La production, y compris `tests.yanntassy.fr`, n'est jamais une base de test.
Ne pas lancer de reset SQL, d'updater, de charge ou de scan sur l'hébergement.
Ne pas installer de dépendances, mettre à jour les lockfiles ou exécuter un
script de paquet simplement pour inventorier les versions.

Les recherches de secrets devront éviter d'en afficher les valeurs. Les fiches
ne contiendront ni jeton, clé privée, cookie, lien secret d'updater, contenu
utilisateur ni configuration locale brute. Les exemples utilisent des données
factices. Si le dépôt est partagé, contrôler aussi qui peut lire ce dossier.

Demander l'aide de Yann avant un banc navigateur complexe ou une vérification
externe. Pour les essais visuels simples, lui fournir les étapes, le profil
requis et le résultat attendu. Une vérification nécessitant l'environnement
réel reste « non vérifiée » tant que son résultat n'est pas connu.

## Référentiel et clôture

Utiliser [OWASP ASVS 5.0.0](https://asvs.owasp.org/) comme grille de couverture,
avec le niveau 2 comme point de départ proposé pour cette application à comptes
et Spaces. [La couverture](COUVERTURE.md) définit les exigences à examiner et
les renforcements retenus sur ROOT, les secrets et l'exécution de code. Cela ne constitue
ni une certification ni une conformité ASVS déjà vérifiée.

La matrice [ASVS.csv](ASVS.csv) contient les identifiants versionnés, les lots
responsables et les preuves attendues ; l'applicabilité reste à qualifier. Chaque
exigence devra finir couverte, reportée ou non applicable avec justification.

La clôture exige de rapprocher cette matrice, l'inventaire des routes et
composants, les corrections et les risques résiduels. Un lot terminé peut
conserver des risques acceptés : « analysé » ne signifie pas « sans risque ».
L'audit local ne clôture pas les contrôles de l'hébergement réel.
