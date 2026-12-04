# Point de reprise de l'audit

État : **lot 04 en cours**, analyse locale autorisée par Yann, sans correction.
Révision analysée : `592753b396ca5170d97b48ee92e8e476735ae532`.
Le [rapport LOT-04](LOT-04.md) porte la couverture et les limites courantes.
Reprise immédiate : terminer journal/notifications, catalogues, contenu et
relations de comptes. Socle et Form lus ; 59 tests existants/208 assertions et
33 nouveaux cas/134 assertions réussis sur PHP hôte 8.5.4 (30 tests unitaires
normaux, 3 sondes). Docker inaccessible (socket refusé). Dépréciation expliquée :
utiliser `--do-not-record-test-run-history` au lieu de `--do-not-cache-result`.
[SEC-013](../Findings/Confirmed/SEC-013.md) documente le compte auteur bloqué
encore autorisé ; Yann exige sa suspension au blocage, aucune correction réalisée.
[SEC-014](../Findings/UnderReview/SEC-014.md) décrit le retrait indirect de rôles
hors MEMBER par suppression du compte : chaîne statique, politique à décider
et cascade SQL non reproduite.
Le Space du jeton MCP est un défaut, pas un confinement : le cadrage doit être
rectifié suivant le contrat MCP existant. Ne pas en faire un faux constat.
Le cadrage reste celui de `c1fe3c6` ; seul Security a changé depuis.
Lire [le suivi](../SUIVI.md), [le plan](../PLAN.md), [les entrées](../ENTREES.md)
et [les inventaires](../Inventories/CURRENT.json) avant de lancer un lot.

## Périmètre actuel

- 414 déclarations HTTP, dont 263 candidates hors Matrix/Test sous réserve
  d'activation ; 2019 fichiers inventoriés. Routes de menus, hooks, jobs,
  scénarios au rendu et moteurs autonomes sont à suivre séparément.
- Nouveaux parcours à couvrir : Form/PoW, comptes de service/MCP, jobs,
  journal/audiences/notifications, TyCatalog et client d'installation,
  Google/iCal, HTML de scénario et préparation de formulaire.
- Les inventaires remplacent l'ancien cadrage en place. Les rapports et preuves
  02/03 servent aux constats existants ; leurs versions/avis et résultats de
  tests ne constituent pas une validation du dépôt courant.
- L'installation de Yann est la seule production connue ; elle reste à
  préserver, y compris sur `tests.yanntassy.fr`. Aucun essai actif autorisé
  sur cet hébergement par le cadrage.

## Ordre de reprise conseillé

1. Lot 04 et comptes de service du 05 : objets/Space réels, délégation,
   permissions actuelles et jetons. Inclure tous les nouveaux consommateurs.
2. 12-MCP / 12-jobs et 08-formulaires : principaux, code délégué, worker public,
   soumission, conditions, anti-rejeu, captcha et concurrence.
3. 14-catalogues : capacités de publication, chaîne de confiance, signatures,
   archive, installation/mise à jour/désinstallation et interruption.
4. 13-notifications/journaux, 11-réseau et 09 : audiences/destinataires,
   SSRF, secrets, données de réponses/runs/corps SMTP et rendu public transitoire.
5. Compléments 02/03 sur les verrous, builds, routes et exceptions actuels,
   puis lots restants et revue croisée. Avancer un contrôle transverse au besoin.

Cet ordre est une proposition de travail, pas une autorisation de lancer les
analyses ni un classement de vulnérabilités. Le [plan](../PLAN.md) détaille les
points d'entrée et les tests disponibles à sélectionner selon l'hypothèse.

## Constats et écarts à conserver

- [SEC-006](../Findings/UnderReview/SEC-006.md) : applicabilité picomatch à
  réexaminer avec les versions et entrées actuelles ; pas de fix forcé autorisé.
- [SEC-009](../Findings/Confirmed/SEC-009.md) : logout GET confirmé sur son
  périmètre, comportement à décider après réexamen.
- [SEC-010](../Findings/UnderReview/SEC-010.md) : confiance Host/proxy,
  protection de l'hébergement non attestée ; aucun risque accepté implicite.
- SEC-008/011/012 : preuves de refus/correction dans
  [Evidence/LOT-03/Fixes](../Evidence/LOT-03/Fixes/README.md) ; ne réexécuter
  que si les changements ou les nouveaux usages le justifient.
- [DOC-003](../CARTOGRAPHIE.md#résultats-de-lanalyse-http-locale) : en-têtes
  FileResponse, nouveaux usages de téléchargement à examiner aussi.
- DOC-002/004/005 : chemin Forms, conditions Form et effets du HTML de scénario,
  décrits dans [la cartographie](../CARTOGRAPHIE.md#écarts-entre-documentation-et-code).

## Garde-fous de reprise

Analyse locale sujet par sujet, puis choix de correction de Yann. Ne pas
modifier le code, les dépendances ou les clés pour un inventaire. Pas de
valeur sensible dans les preuves. Utiliser des fixtures isolées et des tests
unitaires ciblés ; demander l'aide de Yann avant un banc navigateur complexe
ou une vérification externe. Après deux tentatives infructueuses de démarrage,
suspendre cette partie et proposer un contrôle plus simple.

`DERNIER_AUDIT` reste « aucun » : une actualisation documentaire ne constitue
pas une référence d'audit complet pour le workflow automatique.
