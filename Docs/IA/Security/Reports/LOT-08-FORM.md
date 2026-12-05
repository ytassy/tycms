# Lot 08-Form — Soumissions publiques et réponses

Passage ciblé de détection terminé sur la révision
`46d3fe9b285a4f349c8a8c5bf57e9b7d7aad28b9`. Confirmation et correction différées.

| Fiche | Piste | Limite de la preuve |
| --- | --- | --- |
| [SEC-030](../Findings/UnderReview/SEC-030.md) | La page ou le composant n'est pas revalidé après émission du jeton | Jeton encore valide dans la même session, formulaire et version encore ouverts. |
| [SEC-031](../Findings/UnderReview/SEC-031.md) | L'historique Automation peut montrer des réponses avec des droits différents de Form | Scénario de soumission configuré et droit de voir le run dans son Space. |
| [SEC-032](../Findings/UnderReview/SEC-032.md) | Le résultat masqué dans l'interface reste dans la réponse API | Exposition conditionnée aux données effectivement retournées par le scénario. |

## Émission, validation et versions

- `UserForm` vérifie le Space de la définition et le statut de la version.
  Le jeton HMAC, expirant et lié à la session, est émis dans le rendu public.
  L'aperçu ne reçoit pas de jeton. L'hôte signé est conservé comme contexte
  et binding. SEC-030 concerne la réévaluation de son état au POST.
- Le POST hérite du CSRF. `WFFormSubmission` verrouille la définition avec
  le même verrou que la publication et l'archivage, puis relit la version
  et vérifie qu'elle appartient au formulaire. La publication archive
  l'ancienne version, qui cesse d'être recevable au POST. Le préflight
  compare un hash de contenu et la migration revalide sous verrou. Le détail
  de la migration, ses bornes et les courses restent hors de ce passage ciblé.
- Le moteur normalise les types et refuse les clés inconnues. Il recalcule
  les conditions sur le serveur, remplace les valeurs contrôlées et met à
  null les questions masquées. Les options dynamiques sont préparées de
  nouveau pour la soumission. Le flux de données des scénarios auteur,
  leurs lectures privées et leurs effets réseau restent à suivre dans
  12-transitoire et 11.
- L'authentification demandée et la cardinalité sont évaluées à partir de
  la session et des réponses soumises. Le stockage désactivé consomme
  quand même le jeton, mais ne crée pas de réponse. Rapprocher les règles
  de cardinalité du validateur de contenu pour tout nouveau mode sans stockage.

## Captcha, rejeu et budget

La création publique du captcha hérite du CSRF et borne le contexte JSON
plat. Le fournisseur vérifie le format du nonce, l'échéance, le purpose,
le hash de contexte, l'empreinte de session et la preuve. La mise à jour
conditionnelle du challenge interdit une deuxième consommation. La
vérification utilise le contexte dérivé du jeton de soumission. Le challenge
est consommé après validation des réponses sur la connexion de la route.
Des exceptions techniques non converties déclenchent le rollback.

L'empreinte du jeton est insérée dans `form_consumed_tokens` avec unicité.
Elle survit à la suppression de la réponse. Quand le stockage est actif,
la même transaction porte la consommation, la réponse et son binding.
Sans stockage, la consommation précède l'émission de scénario. Un rejeu
peut être refusé par le captcha ou une autre garde avant la réponse de
succès idempotente. Aucune purge de `form_consumed_tokens` n'a été retrouvée.
Ce registre conserve des empreintes et références, pas les réponses.

La soumission utilise un compteur par adresse et formulaire avec incrément
SQL atomique et fenêtre fixe. Le captcha compte puis insère ses défis
par adresse. Ce quota de création n'est pas une réservation atomique
explicite. Son comportement en concurrence et l'adresse réellement
observée derrière le proxy restent à vérifier.

## Permissions et confidentialité

`WFFormResponse` vérifie la permission de lecture, modification ou
suppression sur le Space relu. La lecture et la modification vérifient
aussi la cohérence du formulaire et de la version. Les helpers de l'API
PHP pour hôtes ne remplacent pas le WF de l'hôte. Aucun consommateur
tiers n'a été audité ici.

Le journal d'événement Form contient les références de réponse, tandis
que l'événement et le run Automation reçoivent les valeurs normalisées
quand un scénario est configuré. Le guide précise que « ne pas enregistrer
les réponses » concerne le stockage Form et laisse des traces Automation.
Le détail du run applique les droits Automation, d'où SEC-031. Le POST
renvoie aussi le message ou la sortie scalaire du scénario, même quand
l'interface les masque, d'où SEC-032. Le lot 13 devra rapprocher les
politiques de rétention et les autres lecteurs de traces.

## Écarts et vérifications

- Le guide prévoit une limite de 512 Kio avant décodage. Le contrôleur
  décode les réponses avant que le WF mesure leur représentation JSON.
  La limite de traitement du contenu ne borne donc pas le décodage initial.
  Les bornes HTTP et PHP effectives restent à vérifier au lot 16.
- Le commentaire du limiteur Form parle de fenêtre glissante, alors que
  le code arrondit le temps au début d'une fenêtre fixe. L'empreinte
  inclut la durée de fenêtre et reste stable entre périodes pour la même
  adresse et le même formulaire, distincte de la colonne de temps.
- Les tests existants ont été inventoriés : jeton forgé, rejeu y compris
  après suppression, captcha, conditions, options dynamiques, réponses
  avec ou sans stockage et administration. Aucun test applicatif,
  navigateur, requête SQL ou départ réseau effectué. Le passage porte
  sur le dépôt et laisse ouvertes les vérifications de concurrence,
  d'hôtes tiers et de production.

Prochaine détection ciblée : 14-catalogues. Garder ouverts les lots
12-transitoire et 13 pour les usages des résultats et des traces.
