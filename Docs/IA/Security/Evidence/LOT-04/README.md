# Preuves et reprises du lot 04

Le [rapport](../../Reports/LOT-04.md) distingue détection, confirmation et
correction. **Les commandes ci-dessous ne sont pas à lancer pendant 04-D.**
Elles permettent de reprendre les preuves déjà acquises si une phase C/R le
justifie ; elles ne confirment pas SEC-015, SEC-016 ou SEC-017.

## Preuves antérieures conservées

- [AuthorizationBoundaryTest.php](../../../../../src/tests/Unit/Plugins/Core/AuthorizationBoundaryTest.php) :
  suite normale, 30 tests/146 assertions réussis sur PHP hôte 8.5.4. Refus
  inter-Space Form/réponses et détail de journal, témoin positif journal,
  accès directs non ROOT aux opérations privilégiées.
- [BlockedPrincipalAuditTest.php](BlockedPrincipalAuditTest.php) : hors suite
  normale, 3 tests/14 assertions réussis. Sonde SEC-013 avec comptes actif,
  bloqué et droit retiré ; l'acceptation du compte bloqué constate le défaut,
  elle n'est pas le comportement à préserver lors du correctif.

Les accès DB sont simulés ; aucun de ces tests ne prouve concurrence SQL,
orchestration complète d'un scénario, transport HTTP/CRON ou exposition réelle.
Docker était inaccessible (socket refusé) ; le PHP hôte n'est pas l'image de
référence du projet. Aucun test de production n'a été exécuté.

Depuis la racine du dépôt, commandes de reprise ciblées :

```bash
php src/releases/vdev/vendor/bin/phpunit --configuration src/releases/vdev/phpunit.xml src/tests/Unit/Plugins/Core/AuthorizationBoundaryTest.php --do-not-record-test-run-history
php src/releases/vdev/vendor/bin/phpunit --configuration src/releases/vdev/phpunit.xml Docs/IA/Security/Evidence/LOT-04/BlockedPrincipalAuditTest.php --do-not-record-test-run-history
```

La seconde sonde devra être adaptée à un correctif de SEC-013 ; un résultat
« vert » actuel signifie que le défaut caractérisé est toujours présent dans
le contrat exercé. Ne pas l'intégrer telle quelle à la suite d'acceptation.

## Détection courante

[Empreintes des sources](detection-sources.json) : révision et fichiers centraux
aux pistes SEC-015/016/017 et au complément caches/contenu, pour faciliter une reprise sur du code éventuellement
modifié. Ces empreintes ne certifient pas une revue exhaustive de chaque fichier.
Les étapes de confirmation sont dans les fiches UnderReview ; aucun nouveau
test ou scénario actif n'a été produit/exécuté lors de cette reprise.
