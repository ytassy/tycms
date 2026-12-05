# Lot 12-jobs — File de jobs et principal système

Passage ciblé de détection terminé sur la révision
`46d3fe9b285a4f349c8a8c5bf57e9b7d7aad28b9`. Le diff de `src` depuis le
sous-lot MCP est vide. Confirmation et correction différées.

| Fiche | Piste | Limite de la preuve |
| --- | --- | --- |
| [SEC-027](../Findings/UnderReview/SEC-027.md) | Le serveur accepte le ping même quand le trafic est désactivé | Passage borné et travail déjà dû. Limites de l'hébergeur inconnues. |
| [SEC-028](../Findings/UnderReview/SEC-028.md) | La reprise de bail ignore l'annulation et le nombre de tentatives consommées | Suppose un traitement interrompu avant sa finalisation. L'effet dépend du handler. |
| [SEC-029](../Findings/UnderReview/SEC-029.md) | Le worker peut conserver un diagnostic de transport non masqué | Lecture réservée à ROOT. Contenu sensible effectif non observé. |

## Déclencheurs et limites

- `QueueWorkerController` vérifie le secret dédié avant le worker. Le garde
  `TokenGuard` refuse l'absence de configuration, les sources applicatives
  ambiguës et le secret invalide. Basic reste possible avec le même secret.
  La route CRON système utilise un autre champ. Le déploiement doit conserver
  des valeurs distinctes et examiner les journaux d'accès si un secret
  circule dans l'URL.
- `JobPingController` n'exige aucune identité. Il choisit le budget trafic
  et ne renvoie que le nombre de jobs démarrés. Le WAF reste applicable.
  Le throttling de cinq secondes est dans le script client. Le garde
  Fetch Metadata n'est pas une limitation de débit serveur. Le script
  n'apparaît qu'avec un job dû, mais le contrôleur peut aussi déclencher
  un passage sans job dû. SEC-027 traite le réglage de désactivation ignoré.
- `AdminJobsController` délègue à `WFJobs`. Le WF exige ROOT pour la liste,
  le détail, la relance, l'annulation, la purge et le lancement. Les POST
  administratifs gardent le CSRF du runner. Le type et le Space filtrés
  sont des valeurs SQL paramétrées. L'identifiant de réservation n'est
  pas exposé dans la projection.
- Les trois lancements du worker sont sans transaction de route. La
  réservation s'effectue sur sa connexion. Chaque handler gère au besoin
  sa propre transaction. Le budget de tick est un contrôle d'admission,
  avec un verrou nommé non bloquant et au plus 200 démarrages. Un handler
  bloqué peut garder le verrou jusqu'à la fin de la requête.

## Identité, Space et enfilement

`JobQueue::enqueue()` est un point PHP pour producteurs de confiance. La
ligne de file utilise la transaction de l'appelant, sans commit interne.
Le type doit être enregistré et le worker prend sa classe dans le registre.
Le payload JSON est borné en octets à l'écriture et en profondeur à la
lecture. Le passage de `TEXT` à `MEDIUMTEXT` est couvert par la migration
`Mig_1_1_13`. L'interdiction de placer des secrets dans le payload appartient
au contrat des producteurs. Le format JSON seul n'impose pas cette règle.

Le principal vient des colonnes de la file. Une RunSession sépare le job de
la session HTTP. Pour le principal `user`, un compte absent ou bloqué
est refusé lors de la création de l'Application. Une Application déjà en
cache pour le même principal et le même Space est réutilisée avant ce
contrôle. Cette fenêtre reste dans
[SEC-013](../Findings/Confirmed/SEC-013.md). Le retrait après enfilement de
droits d'un job `user` dépend aussi du WF appelé par son handler.
La clé étrangère retire l'identité d'un utilisateur supprimé, ce qui
fait échouer un job `user` qui ne l'avait pas encore chargée.

Le compte système d'ID 2 est réservé et protégé contre la suppression.
`SystemAccount` vérifie son type, peut recréer la ligne et rétablit le
groupe Super Admin. ROOT peut créer un jeton API pour ce compte via
`WFServiceAccount`. Le blocage reste vérifié par MCP et le worker.
Vérifier la politique souhaitée pour cette identité réservée et ses
jetons privilégiés, sans qualifier l'opération ROOT de contournement ACL.
Les cinq fabriques Core lues utilisent le principal `none`.

## Réservation, reprise et effets

`JobWorker::claim()` passe conditionnellement une ligne due de `pending`
à `processing`, crée un identifiant de réservation et incrémente le
compteur. Les écritures finales exigent le même identifiant. Le verrou
global sérialise les workers qui partagent la base. SEC-028 porte sur la
reprise après une interruption, avec deux gardes ignorées. La relance
manuelle est conditionnée à `failed` ou `cancelled`, mais peut conserver
un ancien `cancel_requested`. Le défaut de synchronisation possible entre
la lecture de ce drapeau et l'écriture de l'échec mérite un contrôle
distinct en concurrence.

- Les e-mails HTML et par modèle partent selon le travail déjà accepté par
  les actions. Les handlers valident l'adresse, le Space ou le modèle selon
  le type. Le HTML libre est à nouveau purifié avant envoi. La bienvenue
  relit l'adresse actuelle et le modèle autorisé. Le secret initial du
  compte créé par un administrateur suit le parcours synchrone.
- Un effet SMTP peut avoir été accepté avant que le job soit marqué fini.
  Le guide accepte le risque de doublon après reprise. Une clé de
  déduplication d'enfilement prévient les lignes concurrentes de même clé
  pendant leur durée de conservation. Elle ne rend pas un transport idempotent.
- Le fan-out est enfilé dans la transaction du journal métier. Il vérifie
  ensuite le Space et l'événement avant de créer les notifications et
  leurs livraisons. La livraison vérifie les Spaces et revendique
  `notification_deliveries` séparément avant transport. En cas d'interruption,
  elle refuse un nouvel envoi même en état `processing`, conformément à
  la politique d'un seul essai. La purge par date couvre cet état.
  L'éligibilité des canaux et de l'audience reste à examiner au lot 13.

## Écarts entre code et documentation

Le guide mentionne cinq minutes par onglet pour le ping alors que le script
utilise cinq secondes, et annonce un déclenchement uniquement par CRON
après désactivation du trafic alors que la porte d'entrée publique
reste active. Le commentaire du contrôleur traite le ping comme une route
sans session. Le bootstrap HTTP initialise le gestionnaire de session avant
la route, même si le script omet les cookies. La charge exacte dépend du
gestionnaire et de l'hébergement. La persistance des diagnostics de job
mérite le rapprochement avec le contrat de confidentialité du guide.

## Vérifications et reprise

Lecture statique du worker, des trois contrôleurs, du WF administrateur,
du garde CRON, des migrations, des fabriques et des handlers Core concernés.
Les tests existants couvrent notamment le verrou, la reprise d'un bail
ordinaire, l'épuisement lors d'un échec normal, l'annulation d'un job en
attente et l'absence du script quand le trafic est désactivé. Les contrôles
de reprise avec annulation ou plafond atteint, et de désactivation côté
serveur, restent à faire. Aucun test applicatif, base SQL, envoi, scan ni
requête de production effectué dans ce passage.

Le prochain passage porte sur 08-Form (soumission publique, captcha,
versions et frontières de lecture). Garder ouverts les déclencheurs
d'automatisation, les rendus transitoires et les limites de ce rapport.
