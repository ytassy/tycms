# Double authentification (MFA)

La double authentification protège un compte global avec un second facteur.
Elle est distincte de « Mon compte » : la page `/mfa` s'intercale après la
preuve primaire, et le composant `core.mfa` permet au propriétaire de gérer ses
moyens.

La conception, les lots et les limites détaillées sont dans le
[archive du chantier MFA](IA/ArchivedWorks/MFA.md).
Le lot Telegram est décrit dans [MFA Telegram](IA/ArchivedWorks/MFA_TELEGRAM.md).

## Moyens

| Type | Transport | Particularité |
| --- | --- | --- |
| `totp` | Application d'authentification (RFC 6238) | SHA-1, 6 chiffres, 30 secondes, fenêtre ±1. Plusieurs applications par compte. |
| `sms` | SMS Factor ou OVH SMS | Code à six chiffres, 10 minutes. Plusieurs numéros par compte. |
| `email` | Canal de sécurité ROOT | Code à six chiffres, 10 minutes. Un seul moyen e-mail par compte. |
| `telegram` | Bot Telegram dédié, configuré par ROOT | Choix d'un numéro parmi trois boutons et un refus ; un seul facteur Telegram par compte. |
| `backup` | Codes de secours | Dix codes `XXXXX-XXXXX`, à usage unique, affichés une seule fois. |

Les secrets TOTP, numéros SMS et identifiants fournisseurs sont chiffrés avec
`CryptHelper` (`mfa-totp:v1`, `mfa-sms:v1`, `mfa-enroll:v1`,
`mfa-sms-factor:v1`, `mfa-sms-ovh:v1`, `mfa-telegram:factor:v1` et
`mfa-telegram:challenge:v1`). Un changement de
`Configuration.secret` rend les moyens illisibles et impose une réinitialisation
administrative.

## Politique d'un Space

Réglages dans **Espace → Connexion et inscription**, réservés à `SPACE_ADMIN` :

| Clé | Effet |
| --- | --- |
| `mfa_required` | Impose un moyen aux comptes dont cet espace est l'espace principal. |
| `mfa_sso_exempt` | N'impose pas l'activation aux connexions SSO. Un moyen déjà activé est quand même demandé. |
| `mfa_methods` | Types autorisés : `totp`, `sms`, `email`, `telegram`. Défaut `['totp']`. |
| `email_validation_enabled` | Envoie un lien de validation à l'inscription et bloque la session tant que l'adresse n'est pas validée. |

La politique est lue dans l'**espace principal** (`users.space_id`), comme la
récupération de mot de passe. Un espace où le compte n'est que membre ne peut
ni imposer ni affaiblir cette politique. `mfa_methods` filtre à la fois les
moyens proposés et ceux acceptés : un moyen existant d'un type retiré n'est plus
utilisé et reste visible dans la gestion du compte pour être supprimé.

`mfa_required` et `mfa_methods` vide sont refusés. Un type dont le transport
ROOT n'est pas configuré (SMS, e-mail ou Telegram) n'est pas proposé.

## Connexion

Après un mot de passe ou un SSO valide :

1. l'adresse e-mail est contrôlée si l'espace principal active sa validation ;
2. la politique MFA de l'espace principal est appliquée ;
3. si un moyen utilisable existe, la session reste **non authentifiée** et
   porte uniquement `mfa_pending` (15 minutes). L'utilisateur est redirigé vers
   `/mfa` ;
4. si l'espace impose le MFA et qu'aucun moyen n'existe, `/mfa` passe en mode
   enrôlement. L'API d'enrôlement vérifie que la session est bien en mode
   `enroll` : une session en mode `verify` ne peut pas ajouter un moyen, même
   par un appel direct ;
5. en cas d'exemption SSO sans moyen, la session s'ouvre normalement.

La session intermédiaire ne pose pas `user_id` : aucune route protégée n'est
accessible avant la validation. Le renouvellement de session a lieu à la
connexion et après la réussite MFA.

### TOTP

Code de six chiffres. Le pas de temps consommé est stocké dans
`user_mfa_factors.last_used_step` : un même code ne peut pas être rejoué. Le pas
est réservé par une écriture conditionnelle atomique
(`last_used_step IS NULL OR last_used_step < pas`), afin que deux sessions
concurrentes ne puissent pas consommer le même pas. La seconde réservation
échoue et le code est refusé.
L'interface propose les liens Android/iPhone vers Google Authenticator,
Microsoft Authenticator, Duo Mobile, FreeOTP, Proton Authenticator et Bitwarden
Authenticator, ainsi qu'un QR code construit localement. Le secret manuel reste
affiché pour les appareils sans scan.

### SMS et e-mail

Un code est envoyé à la demande, jamais au chargement de la page. Il est valable
10 minutes. Le renvoi est espacé de 20 secondes par défaut, avec des plafonds
distincts par canal sur une fenêtre commune de 15 minutes : 5 SMS, 20 e-mails et
5 demandes Telegram par compte, et 50 envois sur 24 heures. Chaque envoi est
journalisé sans code ni numéro complet.

### Telegram

Le bot Telegram est dédié à la MFA et se configure dans la configuration ROOT
du plugin Core, section **Double authentification Telegram** (voir
[Configuration ROOT](#configuration-root)). Le moyen n'est proposé que si les
deux conditions sont réunies : le bot est activé et validé, et `telegram` figure
dans `mfa_methods` de l'espace principal.

Le site affiche un seul numéro à deux chiffres. Telegram envoie trois boutons
numérotés et un bouton « Ce n'est pas moi ». Le numéro cible n'est pas écrit
dans le texte du message. Une seule réponse est acceptée par message : un
mauvais numéro ou un refus ferme le challenge, sans compter comme échec de
blocage du compte ; l'envoi reste compté dans les plafonds anti-spam. La
validation Telegram ne pose qu'un état approuvé : la page interroge le serveur,
qui relève les mises à jour sans session, puis la session qui a créé le
challenge consomme l'approbation et termine sa propre connexion. Il n'y a pas
de webhook : la page doit rester ouverte pendant l'attente, et la relève serveur
est limitée à une fois par seconde pour l'installation.

Pour l'appairage, le site affiche toujours le lien direct `t.me` et la commande
manuelle `/start <jeton>`. Le chat doit être privé. Le bot enregistre une
proposition de chat sans l'associer ; la confirmation explicite se fait sur le
site, qui vérifie le compte et l'identité du chat proposé. Le lien est à usage
unique et expire avec le challenge d'enrôlement (10 minutes). Un compte ne peut
avoir qu'un facteur Telegram ; l'unicité d'un même chat entre plusieurs comptes
n'est pas imposée. Changer de bot rend les facteurs de l'ancien bot
inutilisables : les comptes concernés doivent réassocier leur chat, ou passer
par la réinitialisation administrative du MFA.

### Codes de secours

Dix codes sont générés à la fin de l'enrôlement obligatoire et à la demande
depuis `core.mfa`. Le stockage est un HMAC-SHA-256 lié au compte et au secret de
l'installation. Un code ne sert qu'une fois. L'interface demande
« J'ai bien récupéré mes codes » et recommande de les imprimer ou de les
conserver hors ligne, jamais à côté du mot de passe.

### Plafonds et blocage

- 20 tentatives par challenge pour les codes ; une seule réponse par message
  Telegram (un mauvais numéro ou un refus ferme le challenge) ;
- 30 échecs par compte sur 15 minutes ;
- au-delà, le MFA est bloqué pendant 15 minutes et aucune session ne s'ouvre.

Les compteurs d'échec sont validés même quand l'API renvoie un message
d'erreur : les contrôleurs MFA interceptent l'exception métier et laissent la
transaction se terminer. Les lignes de challenge échouées sont conservées
jusqu'à la purge horaire ; elles portent le compteur de blocage.

## Page `/mfa`

Route technique `GET /mfa`, hors menu. Elle renvoie vers la connexion si aucun
état n'est en attente, et vers la destination si la session est déjà complète.
Réponses `private, no-store`, `Referrer-Policy: no-referrer`,
`X-Robots-Tag: noindex, nofollow`.

En mode vérification, la page propose le moyen par défaut, la liste des autres
moyens, le renvoi SMS/e-mail, le code de secours, le numéro cible Telegram et
l'annulation. En mode
enrôlement, elle propose les types autorisés et disponibles, affiche le QR code
TOTP (construit localement avec `qrcode-generator`, sans service distant), le
lien et la commande Telegram, puis les codes de secours.

Le HTML initial ne contient aucune donnée de compte ; l'état est chargé par les
API de session.

## Composant `core.mfa`

Composant Core, catégorie **Authentification**, libellé **Double
authentification (MFA)**. Il est distinct de `core.my-account`.

Options : `readonly`, `show_totp`, `show_sms`, `show_email`, `show_telegram`,
`show_backup_codes`. Ce sont des options visuelles : l'API personnelle refait
ses propres contrôles.

Le composant liste plusieurs TOTP et plusieurs SMS avec leur libellé, le moyen
e-mail unique, le facteur Telegram unique, les codes de secours restants et
l'état de validation de l'adresse. Une section sans moyen configuré et sans
transport disponible est
masquée ; un moyen existant devenu inutilisable reste affiché pour permettre sa
suppression. Il permet d'ajouter, de supprimer et de régénérer après
réauthentification. Retirer le dernier moyen utilisable est refusé lorsque
l'espace principal impose le MFA. Sans obligation, retirer le dernier moyen
supprime aussi les codes de secours.

Le formulaire d'édition `MfaForm.vue` règle la lecture seule et les sections
visibles.

## API

### Page de connexion

| Méthode | Chemin | Entrée |
| --- | --- | --- |
| `POST` | `/auth/api/mfa/verify` | `method`, `factorId?`, `code` |
| `POST` | `/auth/api/mfa/send` | `method`, `factorId` |
| `POST` | `/auth/api/mfa/telegram/start` | `factorId` ; envoie la demande et renvoie le numéro cible |
| `POST` | `/auth/api/mfa/telegram/poll` | — ; relève Telegram et renvoie l'état du parcours courant |
| `POST` | `/auth/api/mfa/telegram/complete` | — ; consomme l'approbation et termine la connexion |
| `POST` | `/auth/api/mfa/enroll/start` | `method`, `phone?`, `label?` |
| `POST` | `/auth/api/mfa/enroll/confirm` | `method`, `code?`, `label?` ; le code est absent pour Telegram |
| `POST` | `/auth/api/mfa/cancel` | — |

Accessibles uniquement avec un état `mfa_pending`, CSRF et session. `/verify`
et `/enroll/confirm` renvoient `{url, mfa:false}` ; l'enrôlement renvoie aussi
les codes de secours une fois. Telegram n'utilise jamais `/verify` : la relève
ne fait qu'approuver le challenge, et `/telegram/complete` le consomme. Les
routes `telegram/poll` et `mfa/telegram/poll` sont `NoTransaction` et
relèvent les mises à jour pour toute l'installation.

### Compte

| Méthode | Chemin | Entrée |
| --- | --- | --- |
| `GET` | `/account/api/mfa` | — |
| `POST` | `/account/api/mfa/start` | `method`, `phone?`, `label?` |
| `POST` | `/account/api/mfa/confirm` | `method`, `code?`, `label?` ; le code est absent pour Telegram |
| `POST` | `/account/api/mfa/telegram/poll` | — ; relève et renvoie l'appairage ou le chat proposé |
| `POST` | `/account/api/mfa/remove` | `factorId` |
| `POST` | `/account/api/mfa/backup-codes` | — |
| `POST` | `/account/api/reauth` | `method`, `password?`, `factorId?`, `code?` |
| `POST` | `/account/api/reauth/send` | `factorId` |
| `POST` | `/account/api/reauth/telegram/start` | `factorId` |
| `POST` | `/account/api/reauth/telegram/poll` | — ; relève la confirmation de sécurité |
| `POST` | `/account/api/reauth/telegram/complete` | — ; ouvre la fenêtre de réauthentification |
| `POST` | `/account/api/reauth/sso` | `providerId`, `returnPath` |
| `POST` | `/account/api/reauth/logout` | `returnPath` ; renvoie l'URL de reconnexion signée |
| `POST` | `/account/api/email/cancel` | — |

Toutes les réponses sont privées et `no-store`. L'identité vient de la session ;
aucun identifiant de compte n'est accepté du client.

### Administration

`GET /administrator/api/users/read` ajoute `email_verified` et, avec
`USERS_ADMIN`, un résumé `mfa` sans secret. `POST
/administrator/api/users/mfa/reset` exige `USERS_ADMIN`, supprime moyens, codes
de secours, challenges et demande d'e-mail en attente, révoque les sessions et
prévient le compte.

## Réauthentification et actions sensibles

Fenêtre de 10 minutes, ouverte uniquement par une preuve explicite :

| Action | Preuve |
| --- | --- |
| Changer l'e-mail | Code MFA, sinon mot de passe actuel, sinon aller-retour SSO `reauth`. |
| Changer le mot de passe | Mot de passe actuel et, si un moyen est actif, réauthentification MFA. |
| Lier ou retirer une identité SSO | Réauthentification. |
| Ajouter, retirer un moyen MFA | Réauthentification. |
| Régénérer les codes de secours | Réauthentification. |

Une connexion ordinaire n'ouvre pas cette fenêtre. Le flux SSO `reauth` est un
aller-retour OIDC `prompt=login` sur un fournisseur déjà lié ; il ne remplace pas
la session.

Le dialogue de confirmation utilise les mêmes facteurs que la connexion ;
Telegram y est traité par choix de numéro, sans saisie de code.

La modale de confirmation propose aussi **Se reconnecter** : elle détruit la
session et redirige vers la connexion avec un jeton signé de cinq minutes qui
contient la destination locale. Après la connexion et, s'il y a lieu, le MFA,
l'utilisateur revient sur la page initiatrice avec une fenêtre de
réauthentification ouverte. Le jeton est chiffré, lié au compte, limité à une
destination interne validée et ne remplace jamais une preuve primaire.

## Changement d'adresse e-mail

Le changement personnel exige une réauthentification récente et une confirmation
par lien envoyé à la **nouvelle** adresse. L'ancienne adresse reste celle du
compte et de la récupération jusqu'à validation ; elle reçoit ensuite un avis de
sécurité. Le changement invalide les liens de récupération, supprime le moyen
MFA e-mail et marque la nouvelle adresse comme vérifiée.

Le changement administratif exige `USERS_ADMIN`, jamais `USERS_CRUD` seul. Il
est immédiat, marque l'adresse vérifiée par autorité administrative, supprime le
moyen MFA e-mail et la demande personnelle en attente, et prévient l'ancienne
adresse. Voir [Utilisateurs](USERS.md) et [Mon compte](MY_ACCOUNT.md).

## Validation d'adresse par lien

`email_validation_enabled` envoie un lien après une inscription locale ou SSO
lorsque l'adresse n'est pas attestée. Le compte est créé avec
`users.email_verified = 0` ; la connexion est refusée après la preuve primaire
et un nouveau lien est envoyé au plus une fois par minute. Le lien
`/verify-email/{token}` expire en 24 heures et n'ouvre pas de session : après
validation, l'utilisateur se connecte normalement.

En SSO, un claim `email_verified` vrai vaut validation. Un claim faux ou absent
n'empêche l'inscription que si l'option est désactivée ; lorsqu'elle est active,
le compte est créé non vérifié et le lien est envoyé.

## Configuration ROOT

Le canal **Sécurité des comptes** de Core (anciennement « Récupération des
comptes ») porte le SMTP, le domaine et l'expéditeur des messages suivants :
récupération de mot de passe, code MFA e-mail, validation d'adresse,
confirmation de changement d'adresse et avis de sécurité. Il reste réservé à
ROOT et par espace principal.

Le commutateur **Activer le canal de sécurité des comptes**
(`password_reset_mail_enabled`) doit être actif, avec un **Domaine du lien**
distinct du domaine principal du Space, un expéditeur et un SMTP valides.
`localhost:8088` n'est accepté que si `Configuration.dev` est actif. La
configuration globale `mailonline` doit être active.
Pour le code MFA par e-mail uniquement, le commutateur `mfa_email_enabled` doit
aussi être actif ; le changement d'adresse et la validation d'adresse se
contentent du canal. En développement, Mailpit peut servir de SMTP.

Les champs SMS et le commutateur du code e-mail sont dans la même section :

- `mfa_email_enabled` ;
- `mfa_sms_enabled`, `mfa_sms_provider` (`smsfactor`/`ovh`), `mfa_sms_sender` ;
- SMS Factor : jeton API chiffré ;
- OVH : région, clé d'application, secret et consumer key chiffrés, service.

Le bot Telegram de la MFA se configure séparément, dans la section **Double
authentification Telegram** de la configuration ROOT :

- `mfa_telegram_enabled` active le moyen pour l'installation ;
- `mfa_telegram_bot_token` est chiffré avec l'usage `mfa:telegram:bot:v1` et
  n'est jamais réaffiché ;
- le nom et l'identifiant du bot sont conservés en configuration après
  validation.

Un jeton vide conserve le bot enregistré. Un nouveau jeton est validé par
`getMe`, puis `deleteWebhook` prépare la relève périodique ; un échec refuse
l'enregistrement. Un bot déjà utilisé pour les notifications est refusé. Le
changement de bot rend les anciens facteurs Telegram inutilisables.

Un `SPACE_ADMIN` ne peut jamais changer ces transports : un code MFA ne doit pas
pouvoir être détourné par le SMTP, le fournisseur SMS ou le bot Telegram d'un
espace délégué.

## Données

| Table | Rôle |
| --- | --- |
| `user_mfa_factors` | Moyens vérifiés, plusieurs par type sauf e-mail et Telegram, libellé, secret chiffré, dernier pas TOTP. |
| `user_mfa_backup_codes` | Empreintes HMAC des codes de secours et date d'utilisation. |
| `user_mfa_challenges` | Challenges login/enroll/stepup, tentatives, envois, expiration, approbation Telegram (`approved_at`). |
| `mfa_provider_state` | État de relève global par fournisseur (`provider`, `state` JSON). |
| `user_mfa_rate_events` | Envois et échecs datés individuellement pour les fenêtres glissantes. |
| `user_mfa_rate_locks` | Ligne de verrou par compte pour sérialiser la réservation d’un envoi. |
| `user_email_changes` | Demande de changement d'adresse en attente et jeton haché. |
| `user_email_verifications` | Jeton d'activation d'adresse et date de dernier envoi. |

`users.email_verified` vaut `1` par défaut pour ne pas bloquer les comptes
existants. Les politiques restent dans `spaces.params`.
`users.auth_version` vaut `1` par défaut ; il est incrémenté par les
changements de mot de passe, les réinitialisations, le blocage et le reset MFA.
La version est recopiée dans la session MFA en attente et vérifiée à la
consommation.

Les plafonds d’envoi et d’échec sont calculés sur `user_mfa_rate_events.created_at`,
pas sur la date de création du challenge : un événement récent reste compté même
si le challenge est plus ancien. La réservation d’un envoi verrouille la ligne
`user_mfa_rate_locks` du compte, vérifie les deux plafonds et insère l’événement
dans la même transaction. Deux sessions ne peuvent donc pas consommer la même
dernière place. Les événements sont purgés après deux jours.

Le comptage de réservation est une **lecture verrouillée** (`SELECT id ... FOR
UPDATE`), pas un `COUNT` non verrouillé : sous REPEATABLE READ, un simple comptage
resterait sur l’instantané pris avant le verrou, alors que la lecture verrouillée
voit les événements validés après l’attente.

Effets à connaître :

- l’application de la migration `1.2.2` initialise les nouvelles tables à vide ;
  les challenges ouverts avant la migration conservent leurs compteurs de
  challenge mais ne sont pas rétro-alimentés dans les fenêtres de compte ;
- la migration `1.2.3` ajoute `users.auth_version`,
  `user_mfa_challenges.approved_at` et `mfa_provider_state` ; elle ne modifie
  pas les facteurs existants ;
- une réinitialisation administrative supprime les facteurs, challenges, sessions,
  événements de limitation et verrou de compte ; elle remet donc aussi les
  compteurs de compte à zéro.

## Journaux et événements

Codes stables : `MFA_CHALLENGE_FAILED`, `MFA_LOCKED`, `MFA_FACTOR_ENABLED`,
`MFA_FACTOR_DISABLED`, `MFA_RESET`, `MFA_SMS_SEND_FAILED`, `MFA_SMS_NOT_SENT`,
`MFA_SEND_LIMIT`, `EMAIL_CHANGE_REQUESTED`, `EMAIL_CHANGE_CONFIRMED`,
`EMAIL_VERIFIED`, `EMAIL_VERIFICATION_SENT`, `EMAIL_VERIFICATION_MAIL_FAILED`,
`MFA_RESET_NOTICE_FAILED`, `EMAIL_CHANGE_NOTICE_FAILED`,
`MFA_CHALLENGE_SUCCEEDED`, `MFA_REAUTH_SUCCEEDED`, `MFA_TELEGRAM_SEND_FAILED`,
`MFA_TELEGRAM_REPLY_FAILED`, `MFA_TELEGRAM_POLL_FAILED`,
`MFA_TELEGRAM_BOT_INVALID`, `MFA_TELEGRAM_WEBHOOK_CLEAR_FAILED`,
`MFA_TELEGRAM_WEBHOOK_CLEARED`, `MFA_TELEGRAM_APPROVED`,
`MFA_TELEGRAM_REFUSED`, `MFA_TELEGRAM_REJECTED`, `MFA_TELEGRAM_CHAT_MISMATCH`,
`MFA_TELEGRAM_CALLBACK_INVALID`, `MFA_TELEGRAM_CHALLENGE_INVALID`,
`MFA_TELEGRAM_ENROLL_PROPOSED`.

Événements : `core.user.mfa.enabled`, `core.user.mfa.disabled`,
`core.user.mfa.reset`, `core.user.email.changed`. Aucun code, secret, numéro
complet, adresse complète ni réponse distante brute n'est journalisé.
Le jeton du bot, le jeton Telegram du challenge et le `chat_id` complet ne sont
jamais journalisés.
`MFA_SMS_SEND_FAILED` conserve le fournisseur (`provider`), un champ `reason`
limité à un code d'adaptateur stable (`SMS_FACTOR_AUTHENTICATION_FAILED`,
`SMS_FACTOR_INVALID_REQUEST`, `SMS_FACTOR_INSUFFICIENT_CREDITS`,
`SMS_FACTOR_UNKNOWN`, `SMS_FACTOR_REJECTED`, `SMS_FACTOR_HTTP_*`, `SMS_OVH_*`,
`SMS_HTTP_*`, etc.), le statut HTTP `http_status` et, si le fournisseur en
renvoie un, son statut applicatif `sms_status`. Le journal applique une liste
blanche de contexte : les clés inconnues et les messages bruts sont écartés.

## Tests

- `Unit/Plugins/Core/MfaTest.php` : vecteurs RFC 6238, fenêtre TOTP, URI,
  codes de secours, E.164, contrats SMS Factor/OVH.
- `Unit/Plugins/Core/MfaComponentTest.php` : rendu anonyme, catalogue, options,
  absence de secret dans l'aperçu.
- `Integration/MfaIntegrationTest.php` : enrôlement obligatoire, refus de
  l'enrôlement en mode `verify`, connexion, code invalide, TOTP, SMS, e-mail,
  code de secours à usage unique, rejeu TOTP, réservation atomique du pas,
  conservation des compteurs après annulation, fenêtres sur horodatage
  d'événement, verrou de réservation entre deux connexions, refus d'enrôlement
  sous blocage, exemption SSO, plafond d'envoi, blocage après 30 échecs,
  enrôlement Telegram par lien et confirmation, connexion et réauthentification
  Telegram, mauvais numéro, refus, chat distant, groupe, jeton dédié et jeton
  masqué à l'éditeur, compte bloqué et changement de mot de passe pendant une
  session MFA en attente, reconnexion avec retour sur la page initiatrice.
- `Integration/EmailValidationIntegrationTest.php` : inscription non validée,
  lien d'activation, connexion après validation.
- `Integration/MyAccountIntegrationTest.php` : SEC-019, réauthentification et
  confirmation du changement d'adresse.
- `Integration/UserAdminIntegrationTest.php` : SEC-022 et réinitialisation
  administrative du MFA.

## Limites

Les plafonds d'envoi MFA sont configurables par installation :

```php
// configuration.php
public int $mfa_send_window_seconds = 900;       // fenêtre des plafonds SMS/e-mail/Telegram
public int $mfa_sms_send_window_max = 5;         // SMS maximum sur la fenêtre
public int $mfa_email_send_window_max = 20;      // e-mails maximum sur la fenêtre
public int $mfa_telegram_send_window_max = 5;    // demandes Telegram maximum sur la fenêtre
public int $mfa_daily_send_max = 50;             // SMS + e-mail + Telegram sur 24 h
public int $mfa_send_cooldown_seconds = 20;      // délai entre deux envois du même challenge
public int $mfa_challenge_max_attempts = 20;     // tentatives par challenge
public int $mfa_account_max_failures = 30;       // échecs par compte sur la fenêtre
public int $mfa_failure_window_seconds = 900;    // fenêtre des échecs
public int $mfa_reauth_ttl_seconds = 600;        // validité de la réauthentification
public int $mfa_enrollment_ttl_seconds = 600;    // validité d'un challenge d'enrôlement
```

Les valeurs par défaut sont celles ci-dessus. Les tests d'intégration fixent leur
propre configuration pour ne pas dépendre du fichier local.

- Pas de WebAuthn/passkeys ni de clé physique dans ce lot ; c'est le lot F.
- Pas d'appareil de confiance : chaque nouvelle session redemande un moyen.
- Le SMS est plus faible que le TOTP ; l'e-mail dépend de la boîte du compte.
  Aucun moyen n'est résistant au phishing en temps réel ; le choix d'un numéro
  Telegram limite la validation réflexe mais reste plus faible qu'une saisie de
  code.
- Telegram fonctionne par relève périodique, sans webhook : une page Telegram
  doit rester ouverte pour que les mises à jour soient traitées. La relève est
  limitée à une fois par seconde pour toute l'installation.
- Le bot Telegram doit être dédié à la MFA et distinct du bot de notifications.
  Un compte ne peut avoir qu'un facteur Telegram ; un même chat peut être
  associé à plusieurs comptes, chaque message nommant le compte concerné.
- Changer ou désactiver le bot rend les facteurs Telegram existants
  inutilisables. Un compte qui n'a que ce moyen doit passer par la
  réinitialisation administrative du MFA.
- Un ROOT unique qui perd son moyen et ses codes ne peut pas être récupéré par
  un autre ROOT. Prévoir un second ROOT ou un outil local de réinitialisation.
- Le changement d'e-mail personnel exige que le canal de sécurité soit
  configuré ; sinon, seul un administrateur `USERS_ADMIN` peut le faire.
- Le MFA ne remplace pas la limitation des tentatives de connexion par IP
  (SEC-020), qui reste ouverte.
