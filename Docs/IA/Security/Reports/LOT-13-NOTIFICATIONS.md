# Lot 13-notifications — Audiences, connexions et journaux

Passage ciblé de détection terminé sur la révision
`a3529eb83df9abdc2f79397a95bdc8bd6aa63909`. Le diff de `src` depuis
14-catalogues est vide. Confirmation et correction différées.

| Fiche | Piste | Limite de la preuve |
| --- | --- | --- |
| [SEC-040](../Findings/UnderReview/SEC-040.md) | La construction de l'événement peut annuler la révocation ou la création d'un jeton de service | Analyse statique du workflow, du validateur et du runner. Priorité à la révocation d'un jeton encore valide. |
| [SEC-037](../Findings/UnderReview/SEC-037.md) | La livraison peut ignorer une préférence révoquée lorsque l'acteur manque | Livraison déjà enfilée et connexion toujours active. |
| [SEC-038](../Findings/UnderReview/SEC-038.md) | Le secret de notification peut suivre une destination modifiée ou rendue dynamiquement | Connexion configurée par son propriétaire. Aucun transfert observé. |
| [SEC-039](../Findings/UnderReview/SEC-039.md) | L'audience est bornée, mais pas le nombre de livraisons par événement | Connexions actives et préférences configurées. Charge non mesurée. |

## Journal et calcul des destinataires

`EventEmitter` résout l'audience et l'écouteur critique écrit l'événement
dans la transaction métier. Les événements portent le Space, l'acteur,
le sujet et une charge JSON bornée. `Event` refuse les noms de clés
associés aux secrets et limite profondeur, nombres, taille et longueur
des chaînes. Le filtrage n'analyse pas les valeurs comme des secrets.
Les émetteurs restent responsables des données qu'ils journalisent.
SEC-040 rapproche ce filtre des métadonnées des jetons de service,
qui utilisent un nom de clé réservé bien qu'elles excluent le secret.

`AclUserResolver` suit les affectations et les héritages de Space et de
groupe. Les requêtes paramètrent les identifiants, excluent les comptes
bloqués et de service et bornent le résultat. Le fan-out refuse
l'audience au-delà du plafond et relit le statut des comptes. Il conserve
l'audience prise au moment de l'émission. La perte d'une permission
métier après émission ne retire pas explicitement un destinataire
du lot. C'est l'instantané documenté, avec les émetteurs et leur choix
d'audience à examiner au cas par cas.

`WFAdminJournal` exige `SYS_EVENT_READ` pour le Space des listes et relit
le Space réel pour le détail. Ses vues exposent des métadonnées, la
charge JSON et le texte de la notification selon le type de lecture.
Les réponses JSON du framework portent `private, no-store`. Les
quotas serveur d'infrastructure et le comportement de la pagination
sous forte volumétrie ne sont pas attestés.

## Boîte de réception, préférences et livraisons

La boîte de réception dérive l'identité de la session et scope les
requêtes à ce destinataire et aux lignes `ui = 1`. Les mutations
personnelles POST gardent le CSRF. Les préférences relisent le compte et
refusent les comptes bloqués, absents ou de service. Le cas d'une session
PHP existante après blocage reste lié à SEC-013.

Les connexions sont liées au propriétaire. Les permissions des canaux
sont vérifiées sur le Space principal à l'enregistrement. Le retrait
n'est pas revérifié au fan-out ou à l'envoi normal, conformément au
contrat de configuration. Ouvrir les préférences nettoie les connexions
devenues interdites. Le test d'envoi vérifie le propriétaire, ignore
l'état et les préférences de la connexion et utilise un texte neutre.
Il n'effectue pas de contrôle distinct de la permission de configuration.
Qualifier séparément si un retrait de droit doit aussi arrêter un
test explicite ou une livraison déjà admise.

Le handler rapproche les Spaces de la livraison, de la notification
et du job, puis réserve la livraison par mise à jour conditionnelle.
Il relit le compte, le propriétaire de la connexion et son état.
SEC-037 concerne la relecture des préférences au moment de l'envoi.
L'absence de nouvelle tentative après état `processing` ambigu est
documentée et préserve la garantie d'un seul envoi. Le plafond
d'audience ne borne pas le travail par connexion, d'où SEC-039.

## Transport, chiffrement et conservation

- Les secrets des connexions sont chiffrés avec un usage dédié de
  `CryptHelper` (AES-256-GCM et dérivation HKDF). Les vues de préférence
  séparent paramètres de connexion et champs secrets. Chiffrer le secret
  au repos ne le lie pas à l'origine HTTPS de l'envoi, d'où SEC-038.
  Sauvegarde, rotation et exposition de la clé de configuration restent
  au périmètre général du lot 13 et du déploiement.
- Pour ntfy et le webhook générique, la garde partagée impose HTTPS et
  des adresses publiques et le transport épingle le DNS. Le transport
  vérifie TLS, refuse les redirections, borne la réponse et renvoie des
  codes d'échec stables. Les corps de réponses distantes ne sont pas
  conservés par ce transport. Les garanties des URL libres et de
  l'environnement réseau restent à examiner au lot 11.
- Les trois rétentions SQL (événements, notifications et livraisons)
  se configurent par Space. Une notification peut survivre à la purge
  de son événement. Sa suppression entraîne celle des livraisons.
  Le journal des mails suit une rétention distincte avec accès ROOT,
  liste de métadonnées et détail du corps. Le masquage s'appuie sur
  les secrets fournis par l'appelant, pas sur une détection générale.
  La copie de texte brut d'exception dans les jobs reste suivie dans
  SEC-029, et les entrées de run contenant des réponses dans SEC-031.
- L'aperçu des mails est rendu en iframe sandboxée avec CSP et politique
  sans référent. Il affiche les images distantes conformément au guide.
  Leur éventuel appel réseau à l'ouverture du détail reste un choix
  d'affichage à rapprocher du lot 09 et de l'environnement réel.
  `WFLogs` réserve l'accès aux journaux techniques à ROOT sur le Space 1.
  Leur stockage, leurs rotations et les outils autonomes restent hors
  de ce passage ciblé.

## Vérifications et reprise

Lecture statique du journal, de l'émetteur d'événements, des permissions,
de l'API personnelle, du fan-out et de la livraison, des helpers de
connexion, du chiffrement et des transports, puis des sorties de journal.
Tests existants inventoriés sur résolution d'audience, journal critique,
préférences, propriété de connexion, livraison, rétention, chiffrement
et masquage. Aucun test applicatif, réseau, SMTP, SQL ni production
sollicité. Les pistes restent à confirmer et le lot 13 général reste ouvert.

Les contrôles documentaires ont validé le diff, les 209 liens locaux
et l'unicité des quatre fiches. Aucun fichier applicatif modifié.

La suite prévue est 11-réseau. Reprendre les garde-fous de destination
communs, l'iCal, les clients de catalogues et les chemins SMTP déjà
repérés. SEC-040 reste prioritaire pour la phase de confirmation distincte.
