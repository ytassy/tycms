# MFA Telegram — conception du lot

> **Document archivé.** Le chantier est terminé. Ce document conserve les
> décisions et les lots livrés ; les contrats actifs sont dans les guides et les
> limites restantes dans [Travaux restants](../TRAVAUX_RESTANTS.md).

État : **implémenté dans la version 1.2.3**. Les décisions ci-dessous sont
appliquées. L'essai avec un bot Telegram réel reste à faire par le mainteneur,
avec un jeton saisi dans la configuration ROOT.

Il complète le [guide MFA](../../MFA.md), qui décrit les moyens existants (TOTP,
SMS, e-mail, codes de secours). Le lot Telegram ajoute un moyen `choice`
distinct ; Discord et Web Push restent hors périmètre de cette version, Slack
est abandonné.

## Décisions actées

| Sujet | Décision |
| --- | --- |
| Canal | Telegram est un moyen `choice` : le site affiche **un seul numéro**, Telegram envoie **trois boutons** numérotés et un bouton de refus, l'utilisateur choisit dans Telegram. |
| Bot | Bot **dédié à la MFA**, distinct du bot de notifications. Jeton dans la configuration ROOT, jamais dans le dépôt. |
| Portée | Transport Telegram global ROOT ; politique par espace (`mfa_required`, `mfa_sso_exempt`, `mfa_methods`) ; destination par utilisateur. |
| Appairage | Lien `/start` à usage unique **et confirmation sur le site**. Chat privé uniquement. Un chat par compte. |
| Interface d'appairage | Toujours afficher le lien direct **et** la procédure manuelle. |
| Périmètre v1 | Telegram seul nouveau canal. Discord pourra être ajouté plus tard ; Web Push aussi ; Slack est abandonné. L'option « tous les canaux » a été retirée. |

La relève périodique (polling) a été retenue pour la v1 ; le webhook n'est pas
utilisé.

## Orientation retenue : relève périodique

Le retour d'expérience d'un projet PHP voisin montre que, sur mutualisé, une
relève déclenchée par les appels de la page a été plus fiable qu'un webhook
entrant. La conception retient donc, pour la v1 :

- la page MFA (connexion, enrôlement ou réauthentification) interroge un point
  d'API de même origine ;
- pendant cette requête, le serveur peut relever les mises à jour Telegram avec
  `getUpdates`, au plus une fois par seconde pour toute l'installation ;
- le traitement des mises à jour ne touche **jamais** la session de la requête
  courante : il met seulement un challenge à jour ;
- la session qui a créé le challenge constate l'approbation à sa relève
  suivante, consomme le challenge et termine **sa propre** connexion.

### Pourquoi pas de webhook

- Aucune route publique supplémentaire, aucune exemption CSRF ou WAF, aucun
  en-tête secret à valider.
- Aucun `setWebhook`, aucune dépendance à l'URL HTTPS publique du site, à son
  domaine ou à une IP autorisée par Telegram.
- Un seul bot dédié, un seul consommateur des mises à jour. La configuration
  ne demande pas de maintenir un second canal entrant.
- La page est de toute façon ouverte pendant la connexion, l'enrôlement et la
  réauthentification. Une approbation n'a de sens que si l'utilisateur revient
  sur le site.

Le webhook peut rester une évolution ultérieure si un traitement sans page
ouverte devient nécessaire. Le service de traitement des mises à jour doit
être réutilisable, mais aucune abstraction multi-fournisseurs ni aucun
dispatcher `/callback/{provider}` n'est construit pour la v1.

### Conséquences et limites

- La relève ne tourne que si au moins une page Telegram MFA est ouverte. Ce
  n'est pas gênant pour les trois parcours visés.
- Les boutons d'un message restent utilisables côté Telegram, mais leur
  traitement attend la prochaine relève. Le site affiche un état d'attente et
  propose de recommencer si la demande expire.
- Pas de long polling : `getUpdates` est appelé avec `timeout=0` et des délais
  HTTP courts, pour ne pas immobiliser un processus PHP mutualisé.
- Un même bot ne peut pas être utilisé par deux installations TyCMS : la relève
  d'une installation consommerait les mises à jour de l'autre. Le bot est dédié
  à l'installation.
- La relève ne doit pas être confondue avec la vérification de session. Elle
  est un traitement de fond déclenché par une requête, sans effet de bord de
  session.

## Données et configuration

### Bot Telegram (ROOT)

Réglages d'installation dans la configuration `plg_core` du Space racine,
comme le bot de notifications existant :

| Clé | Rôle |
| --- | --- |
| `mfa_telegram_enabled` | Interrupteur d'activation du moyen à l'échelle de l'installation. |
| `mfa_telegram_bot_token` | Jeton du bot, chiffré avec un usage stable propre à la MFA, par exemple `mfa:telegram:bot:v1`. |
| `mfa_telegram_bot_token_key_version` | Version de clé du jeton. |
| `mfa_telegram_bot_username` | Nom du bot obtenu par `getMe`, non secret, pour construire les liens. |
| `mfa_telegram_bot_id` | Identifiant numérique stable du bot, pour détecter un changement de bot. |

Règles :

- édition réservée au Space racine, comme les réglages de notification ;
- jeton jamais renvoyé à l'éditeur, jamais journalisé, jamais inclus dans une
  URL de journal ou dans un message d'erreur ;
- un champ vide conserve le jeton existant ; l'activation exige un jeton
  valide ;
- l'interrupteur permet de désactiver le moyen sans effacer le jeton ;
  l'écran de configuration peut afficher le nom du bot, la dernière relève et
  un code d'erreur court, jamais le jeton ;
- à l'enregistrement d'un nouveau jeton, appeler `getMe` pour vérifier le
  bot et obtenir son nom, puis `deleteWebhook` pour garantir le mode relève.
  En cas d'échec, refuser l'enregistrement avec un message générique et sans
  journaliser le jeton ;
- refuser le même jeton que le bot de notifications, pour respecter la
  décision « bot dédié » ;
- le changement de bot change son identifiant. Les facteurs Telegram liés à
  l'ancien bot ne peuvent plus recevoir de message tant que le nouvel
  identifiant n'est pas associé. L'interface doit avertir avant un changement
  ou un retrait. Le reset MFA administratif existant reste le recours pour un
  compte qui n'aurait plus de moyen accessible.

Le bot de notifications existant n'est pas modifié.

### Politique par espace

- Ajouter `telegram` à `WFMfa::METHODS`, à la normalisation des méthodes, au
  formulaire d'espace, au schéma `SpaceData` et à `WFSpace::normalizeMfaMethods`.
- Le défaut de `mfa_methods` reste `['totp']`. Les espaces existants ne gagnent
  donc pas Telegram sans décision explicite de leur administrateur.
- `isMethodUsable()` ne rend Telegram disponible que si le bot est activé,
  qu'un jeton est lisible et que le nom du bot est connu. Sans bot configuré,
  Telegram n'est pas proposé et un facteur existant est affiché comme
  inutilisable, avec la même logique que SMS et e-mail.
- Les transports SMS et e-mail existants ne changent pas : ils restent
  configurés dans le canal de sécurité de l'espace principal. Seul le
  transport Telegram est global ROOT.
- Un type présent dans un facteur mais retiré de `mfa_methods` n'est plus
  utilisable. Comme pour les autres moyens, un compte qui n'a que ce facteur
  doit utiliser un autre moyen ou passer par la réinitialisation
  administrative.

### Facteur Telegram

`user_mfa_factors.type` accepte déjà une valeur de seize caractères ;
`telegram` tient dans la colonne existante.

Le facteur contient, dans `secret_data` chiffré :

- l'identifiant du chat (`chat_id`) ;
- l'identifiant du bot qui a établi l'association ;
- le nom et, s'il est disponible, l'identifiant Telegram de l'utilisateur,
  pour l'affichage ;
- éventuellement la date d'association.

Le libellé reste le nom libre du moyen. La destination affichée est le nom ou
le pseudonyme Telegram, jamais le `chat_id`. Un compte ne peut avoir qu'un
seul facteur Telegram : pour changer de chat, il retire l'ancien avant d'en
associer un nouveau.

L'unicité **entre comptes** d'un même chat n'est pas imposée : un même chat
peut servir à plusieurs comptes ; le message d'approbation nomme alors le
compte et le site concernés. Seule l'unicité d'un facteur Telegram par compte
est appliquée.

### Challenge Telegram

La table `user_mfa_challenges` reçoit une colonne `approved_at` nullable. Un
challenge Telegram suit le cycle suivant :

- création avec `method='telegram'`, `context` valant `login`, `enroll` ou
  `stepup` ;
- les données propres à Telegram sont placées dans `secret_data`, chiffré :
  empreinte d'un jeton opaque, numéro cible, choix proposés, index correct,
  identifiant du bot, version d'autorisation du compte, et pour l'enrôlement
  l'état de la proposition de chat ;
- le jeton de session du parcours MFA reste dans la session, avec son empreinte
  dans `challenge_hash` ; il n'est **jamais** placé dans `callback_data` ;
- le jeton Telegram est aléatoire (au moins 128 bits), encodé en base64url et
  stocké haché. Il est distinct du jeton de session ;
- `callback_data` reste sous 64 octets, par exemple
  `tg:<id>:<choix>:<jeton>` ;
- la charge du lien `/start` reste elle aussi sous 64 caractères et ne contient
  que des caractères acceptés par Telegram, par exemple `<id>_<jeton>`.

Une nouvelle demande crée **toujours** un nouveau challenge et ferme l'ancien.
Les boutons d'un ancien message ne peuvent donc pas approuver la nouvelle
demande : un ancien bouton répond « demande expirée ». Le clavier du message
concerné est retiré après une réponse.

Valeurs retenues : nombre cible à deux chiffres, trois boutons numérotés et un
bouton « Ce n'est pas moi », une seule tentative par message, durée de cinq
minutes pour une demande de connexion ou de réauthentification, dix minutes
pour le lien d'enrôlement (durée déjà utilisée par l'enrôlement MFA).

### État des fournisseurs

Le stockage est unifié dès la v1, sans construire de socle multi-fournisseurs :
une table unique porte l'état des canaux externes, avec une ligne par
fournisseur.

```sql
CREATE TABLE IF NOT EXISTS `mfa_provider_state` (
    `provider` varchar(32) NOT NULL,
    `state` json NOT NULL,
    `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    PRIMARY KEY (`provider`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Pour Telegram, `provider='telegram'` et `state` contient par exemple :

```json
{
  "update_offset": 0,
  "last_poll_at": null,
  "last_success_at": null,
  "last_error": null
}
```

`update_offset` est la position confirmée de lecture Telegram ; `last_poll_at`
borne la fréquence d'interrogation ; `last_error` contient un code stable
(`network`, `webhook_active`, `http_401`, etc.), jamais le jeton ni une
description brute de Telegram. La ligne est lue et mise à jour sous verrou,
dans la même transaction que les transitions de challenge. L'absence de ligne
vaut état initial ; la première relève crée la ligne du fournisseur.

Le nom générique et la ligne par fournisseur évitent de renommer ou de migrer
la table lorsqu'un second canal est ajouté. Chaque fournisseur garde son code
spécifique. La configuration ROOT reste elle aussi par fournisseur
(`mfa_telegram_*` aujourd'hui) ; l'état ne contient aucun secret. Le
changement de bot Telegram repart d'un état neuf, offset remis à zéro, dans la
même opération que la configuration.

Cette généralisation du stockage ne signifie pas que Discord ou Slack
utiliseront la relève par la page : Discord s'appuie sur une Gateway
WebSocket ou des interactions HTTP, Slack sur l'Events API ou Socket Mode. Ils
imposeront leur propre mode de livraison (worker permanent ou point d'entrée
public) et pourront utiliser la même table pour leur état propre, ou ne pas
l'utiliser. Aucun dispatcher ni service multi-fournisseurs n'est construit
maintenant.

Une variante sans table, avec un fichier sous `var/` et `flock`, a été utilisée
dans le projet de référence. Elle est moins adaptée ici : l'offset doit être
validé avec les transitions de challenge. Un offset avancé dans un fichier
alors que la transaction SQL a échoué ferait perdre des mises à jour.

## Parcours

### Connexion

1. Après mot de passe ou SSO valide, la session reste en attente et la page
   MFA liste les moyens utilisables. Telegram y figure si le bot est configuré
   et si l'espace principal l'autorise.
2. Si Telegram est choisi, une action dédiée crée un challenge et envoie le
   message. Si Telegram est le **seul** moyen utilisable, la page peut lancer
   la demande automatiquement ; sinon, l'utilisateur la déclenche. Le message
   indique le site, le compte sous forme masquée, la situation et un
   avertissement ; il ne contient pas le numéro cible dans son texte.
3. La page affiche le numéro cible, un décompte et un état d'attente. Elle
   interroge régulièrement le serveur. Elle ne demande jamais de saisir un
   code.
4. La relève traite la réponse Telegram dans un contexte sans session. Un
   numéro correct pose `approved_at` ; un numéro incorrect ou un refus ferme
   le challenge ; un chat qui ne correspond pas au facteur est rejeté.
5. À la relève suivante, la session d'origine constate `approved_at`, vérifie
   à nouveau le compte, le facteur, la politique, le lien de chat et l'état du
   challenge, consomme le challenge puis termine la connexion. La réponse
   contient l'URL finale.
6. Si la page est fermée après l'approbation, la session en attente reste
   utilisable jusqu'à son expiration ; en revenant sur `/mfa`, la relève peut
   terminer la connexion.

En cas d'échec d'envoi : le challenge est fermé, un message générique est
affiché et l'utilisateur peut choisir un autre moyen. Il n'y a pas de bascule
silencieuse vers SMS ou e-mail. Sans autre moyen, la réinitialisation
administrative est le recours.

### Enrôlement

1. L'utilisateur choisit Telegram dans la page MFA (ou dans l'enrôlement
   obligatoire après connexion). Un enrôlement depuis un compte connecté
   exige la réauthentification déjà en place.
2. Le serveur crée le challenge et renvoie :
   - le lien `https://t.me/<bot>?start=<charge>` ;
   - le même jeton sous forme de commande manuelle `/start <charge>` à envoyer
     au bot.
   Le lien et la commande restent toujours affichés ensemble. La page passe en
   attente et interroge le serveur.
3. Quand le bot reçoit `/start <charge>`, il vérifie le jeton, le contexte, la
   durée et l'usage unique. Il n'associe **pas** le chat : il enregistre une
   proposition (chat, nom, pseudonyme) dans le challenge, puis répond que la
   confirmation doit se faire sur le site. Les messages de groupe, les
   messages sans jeton valide et les seconds usages sont ignorés ou reçoivent
   une réponse générique.
4. La page affiche l'identité du chat proposé et demande une confirmation
   explicite. L'utilisateur qui n'attendait pas ce chat peut annuler.
5. La confirmation vérifie la session, le challenge, le jeton, la politique,
   l'unicité du facteur Telegram du compte et l'échéance, puis crée le facteur,
   consomme le challenge et, si le parcours était un enrôlement obligatoire,
   termine la connexion et génère les codes de secours si nécessaire.

Le jeton de démarrage est à usage unique : une fois une proposition
enregistrée, un second `/start` avec le même jeton est refusé. Un échec de
confirmation impose donc de recommencer l'enrôlement.

### Réauthentification et step-up

Retenu : Telegram est pris en charge dans la réauthentification.

- le mécanisme de challenge est le même, avec `context='stepup'` ;
- la modale de réauthentification propose Telegram comme les autres moyens et
  affiche le numéro cible ;
- l'approbation Telegram ne pose qu'un état `approved_at` ; la session
  connectée qui a demandé la preuve vérifie l'état, consomme le challenge et
  ouvre la fenêtre de réauthentification ;
- le message indique qu'il s'agit d'une confirmation de sécurité, pas d'une
  connexion.

Masquer Telegram dans `reauthStatus` aurait été insuffisant :
`reauth('password')` refuse le mot de passe dès qu'un facteur utilisable
existe. Un compte qui n'a que Telegram et aucun code de secours n'aurait alors
plus aucune preuve possible pour une action sensible. Le step-up Telegram est
donc traité dans le même lot.

## Relève, concurrence et transactions

La route de relève ne doit pas dépendre de la transaction automatique de
route : celle-ci n'est validée qu'après le retour du contrôleur. La relève
doit donc être une route `#[NoTransaction]` qui gère elle-même ses
transactions, avec un ordre strict :

1. prendre un verrou non bloquant par fournisseur (par exemple `GET_LOCK`, avec
   un nom dérivé du nom de base et du fournisseur comme le worker de jobs ;
   en v1 il n'y a que Telegram, donc le verrou est global pour l'installation) ;
   si le verrou est déjà pris, ne pas appeler Telegram et se contenter de lire
   l'état local ;
2. vérifier et enregistrer le dernier passage, puis appeler `getUpdates` avec
   l'offset courant, `timeout=0` et `allowed_updates=['message','callback_query']`
   **sans transaction SQL ouverte** ;
3. traiter les mises à jour dans une transaction explicite et y enregistrer
   l'offset avec les transitions de challenge ; valider ;
4. seulement après validation, envoyer les réponses Telegram best-effort
   (`answerCallbackQuery`, retrait du clavier, réponse à `/start`) ;
5. libérer le verrou ;
6. dans une transaction distincte, si la session courante est concernée,
   vérifier et consommer son challenge, puis terminer son parcours.

Pourquoi cet ordre :

- un échec de validation SQL ne doit pas avoir déjà avancé l'offset Telegram ;
  sinon la mise à jour serait perdue ;
- une erreur dans le parcours d'un utilisateur ne doit pas annuler les
  approbations d'autres utilisateurs traitées dans la même relève ;
- les appels réseau ne doivent pas être faits sous transaction ou sous verrou
  SQL long ;
- un doublon de mise à jour est sans effet : l'approbation et la fermeture
  sont des écritures conditionnelles idempotentes.

Le verrou doit être libéré après la validation de la transaction de relève,
pas avant. Si la requête meurt avant la libération, la connexion MySQL libère
le verrou.

Chaque session garde son propre challenge. Il n'y a **pas** de règle « un seul
challenge actif par compte » : elle créerait un déni de service et gênerait
les connexions simultanées sur plusieurs appareils. Une nouvelle demande ferme
le challenge précédent de la même session. Après une connexion réussie, on
peut, en option, fermer les autres challenges `login` Telegram encore
en attente pour ce compte.

La page interroge toutes les deux secondes environ, sans chevauchement, et
s'arrête dès l'expiration ou l'état terminal. Le serveur borne la relève à une
fois par seconde pour toute l'installation. En cas de `409` (webhook actif),
`401` (jeton invalide) ou erreur réseau, il enregistre un code d'erreur court
et laisse la page en attente ; l'administration doit voir l'état et pouvoir
corriger le bot.

## Sécurité du traitement Telegram

Le traitement d'une mise à jour Telegram, surtout pendant une relève déclenchée
par la page d'un autre utilisateur, ne doit jamais :

- lire ou écrire la session de la requête courante ;
- appeler `completeLogin`, `markReauth` ou une méthode de session ;
- ouvrir une session ou consommer un challenge pour le compte de quelqu'un
  d'autre ;
- journaliser le jeton du bot, le jeton du challenge, le `chat_id` complet ou
  le contenu des messages.

Il peut uniquement mettre à jour l'état des challenges et des propositions
d'enrôlement.

### Callback de connexion ou de réauthentification

Avant toute décision :

- la mise à jour contient bien un `callback_query` avec un identifiant et des
  données exploitables ;
- le chat est privé, `from.id` et `chat.id` coïncident, et l'expéditeur n'est
  pas un bot ;
- le challenge existe, son contexte est `login` ou `stepup`, sa méthode est
  `telegram`, il n'est pas expiré, n'est pas consommé, n'est pas déjà approuvé
  et n'est pas marqué en échec ;
- le compte du challenge existe, n'est pas bloqué et n'est pas un compte de
  service ;
- le jeton présent dans `callback_data` correspond à l'empreinte du challenge ;
- le facteur Telegram existe, appartient au compte du challenge, et le chat
  correspond au chat associé à ce facteur (et au bot courant).

Ensuite :

- une réponse correspondant au choix correct pose `approved_at` par une
  écriture conditionnelle (`approved_at IS NULL`, `consumed_at IS NULL`) ;
- une réponse différente du choix correct ferme le challenge et marque
  l'échec ; aucune seconde tentative n'est acceptée sur le même message ;
- un clic « Ce n'est pas moi » ferme le challenge et enregistre un refus ;
- toute réponse à un challenge expiré, déjà traité ou appartenant à un autre
  chat reçoit un message générique, sans révéler le compte ni l'état exact ;
- la réponse Telegram est envoyée après le commit ; le retrait du clavier est
  fait au mieux.

Le clic provenant d'un autre chat est audité. Un challenge approuvé ne peut
être consommé que par la session qui possède son jeton de session ; la
relève d'une autre session ne doit pas pouvoir terminer la connexion.

### Message `/start` d'enrôlement

- Vérifier que le chat est privé et que `from.id === chat.id`.
- Extraire l'identifiant et le jeton ; vérifier l'empreinte, le contexte
  `enroll`, la méthode `telegram`, l'échéance et l'absence de proposition
  déjà enregistrée ; vérifier aussi que le compte du challenge existe, n'est
  pas bloqué et n'est pas un compte de service.
- Ne jamais révéler à un jeton invalide si un compte existe.
- Enregistrer la proposition sans créer de facteur ni ouvrir de session.
- Répondre avec un message générique invitant à confirmer sur le site.
- Un chat de groupe, un message sans commande ou un second usage sont ignorés
  ou reçoivent une réponse générique.

### Revalidation au moment de la consommation

L'approbation Telegram n'est qu'une des conditions. La session qui termine le
parcours doit relire l'utilisateur et le facteur et vérifier :

- le compte n'est pas bloqué et n'est pas un compte de service ;
- l'espace principal autorise toujours Telegram et le transport est
  disponible ;
- le facteur existe toujours, appartient à ce compte et son chat correspond ;
- le bot courant est toujours celui du facteur ;
- le challenge n'est pas expiré et n'a pas été consommé ;
- le jeton de session correspond.

Si l'une de ces conditions a changé entre-temps, la session est refusée ou
renvoyée vers la connexion, sans ouvrir de session.

### Plafonds

Les envois de messages Telegram comptent dans les plafonds de demande par
compte, avec une limite par méthode et le plafond journalier existant. Le
renvoi immédiat d'une demande encore active respecte le délai de renvoi. Le
plafond Telegram est fixé par défaut à cinq demandes par quinze minutes, en
plus du plafond journalier global.

Un numéro incorrect n'est pas une tentative de devinette d'un attaquant : seul
le propriétaire du chat peut appuyer. Le comportement retenu trace l'événement
et ferme le challenge, sans l'ajouter au compteur de blocage du compte, tout en
comptant l'envoi dans les plafonds anti-spam.

## API livrée

Le contrat reste limité aux parcours Telegram, sans dispatcher générique.

### Connexion en attente — `/auth/api/mfa`

| Méthode | Chemin | Rôle |
| --- | --- | --- |
| `POST` | `telegram/start` | Crée et envoie une demande pour un facteur Telegram ; renvoie le numéro cible et l'échéance. |
| `POST` | `telegram/poll` | Fait la relève et renvoie l'état du parcours courant ; ne consomme pas le challenge. |
| `POST` | `telegram/complete` | Consomme l'approbation Telegram et termine la connexion de la session courante. |
| `POST` | `enroll/start` | Avec `method=telegram`, renvoie le lien et la commande manuelle au lieu d'un code. |
| `POST` | `enroll/confirm` | Avec `method=telegram`, confirme la proposition de chat sans code saisi. |
| `POST` | `cancel` | Annule le parcours et détruit la session. |

`verify` et `send` restent inchangés pour TOTP, SMS et e-mail. Aucun appel
Telegram ne doit passer par `verify`.

### Compte connecté — `/account/api`

| Méthode | Chemin | Rôle |
| --- | --- | --- |
| `POST` | `mfa/start` | Avec `method=telegram`, crée le lien d'appairage et la commande manuelle. |
| `POST` | `mfa/telegram/poll` | Relève et renvoie l'état de l'appairage ou le chat proposé. |
| `POST` | `mfa/confirm` | Avec `method=telegram`, confirme le chat proposé et crée le facteur. |
| `POST` | `mfa/remove` | Retire le facteur Telegram, comme les autres moyens. |
| `POST` | `reauth/send` | Refuse Telegram : ce moyen utilise le parcours de confirmation dédié. |
| `POST` | `reauth/telegram/start` | Crée et envoie une confirmation de sécurité Telegram. |
| `POST` | `reauth/telegram/poll` | Relève et renvoie l'état de la confirmation Telegram. |
| `POST` | `reauth/telegram/complete` | Consomme la confirmation Telegram et ouvre la fenêtre de réauthentification. |

Toutes ces routes restent dans les contrôleurs MFA existants, avec session,
CSRF et `Cache-Control: private, no-store`. Les contrôleurs interceptent les
exceptions métier pour que les compteurs restent validés. Les routes de relève
portent `#[NoTransaction]` et le workflow gère ses transactions explicites.
Aucune route `callback/{provider}` n'est créée.

## Interface

- `MfaChallenge.vue` (vérification) : branche Telegram avec le numéro cible,
  l'attente, la relève, l'état refusé ou expiré et la reprise.
  Aucun champ de code n'est affiché pour ce moyen.
- `MfaChallenge.vue` (enrôlement) : étape de configuration sans téléphone,
  étape d'appairage avec le lien et la commande manuelle toujours visibles,
  état d'attente, affichage du chat proposé, confirmation explicite, puis codes
  de secours si le parcours est un enrôlement obligatoire.
- `Mfa.vue` (compte) : section Telegram, ajout après réauthentification,
  affichage du chat associé, retrait. Une section existante reste visible même
  si le bot est devenu indisponible, pour permettre le retrait.
- `MfaForm.vue` et `PageComponents/Mfa.php` : option visuelle `show_telegram`,
  valeur par défaut, schéma des réglages et aperçu de l'éditeur.
- `ReauthDialog.vue` : branche Telegram, avec correction de la mise à jour des
  méthodes à l'ouverture et de la priorité des codes de secours.
- `stores/mfa.js` : actions de démarrage et de relève ; la relève utilise
  `setTimeout` et ignore les réponses d'un parcours abandonné. Elle s'arrête au
  démontage, à l'expiration ou à l'état terminal.

La CSP n'a pas besoin de changer : la relève est de même origine et aucun
script externe n'est chargé. Aucun service worker n'est nécessaire. Le lien
Telegram est une navigation `https://t.me/...` ordinaire. Les données initiales
du HTML ne contiennent ni jeton, ni numéro cible, ni état de compte.

## Constats corrigés

Les points suivants ont été corrigés dans la même livraison :

| Constat | Traitement |
| --- | --- |
| Un compte bloqué pouvait terminer une connexion MFA en cours | `pending()` et la consommation contrôlent désormais `blocked`, le type de compte et la version d'autorisation. La session en attente est invalidée et nettoyée. |
| La session MFA en attente survivait à un changement de mot de passe | `users.auth_version` est ajoutée par `Mig_1_2_3`. La version est enregistrée dans la session intermédiaire et vérifiée à la consommation. Elle est incrémentée par les changements de mot de passe, les réinitialisations, le blocage et le reset MFA. |
| `enrollStart` envoyait un code e-mail pour toute méthode inconnue | Branche `telegram` explicite et branche `email` explicite ; les méthodes inconnues sont refusées. |
| `reauthStatus` et `reauth` exposaient Telegram sans le traiter | Telegram est pris en charge dans le step-up ; `reauth/send` refuse Telegram. Le mot de passe reste refusé dès qu'un facteur utilisable existe. |
| Clé `reauth` écrite deux fois dans `accountState` | Doublon supprimé. |
| Documentation incohérente sur les plafonds | Les valeurs effectives sont celles de `configuration.base.php` : renvoi à 20 secondes, blocage après 30 échecs. `Docs/MFA.md`, le chantier MFA et les constantes de secours du workflow sont alignés. |
| Un facteur Telegram lié à un ancien bot restait proposé | Un facteur Telegram n'est utilisable qu'avec le bot qui l'a associé ; il apparaît sinon comme inutilisable et reste supprimable. |

La réinitialisation administrative du MFA existe déjà (`WFAdminUser::resetMfa`)
et supprime moyens, codes de secours, challenges et compteurs. Elle reste le
recours si le bot est retiré, si un chat est perdu ou si le seul facteur d'un
compte devient inutilisable.

## Mise en œuvre

| Élément | Rôle |
| --- | --- |
| `Core/Migration/Mig_1_2_3.php` | Colonne `users.auth_version`. |
| `Core/Migration/Mig_1_2_3_Telegram.php` | `user_mfa_challenges.approved_at` et table générique `mfa_provider_state`. |
| `Core/Helper/MfaTelegramSettingsHelper.php` | Jeton ROOT chiffré, validation `getMe`/`deleteWebhook`, refus du bot de notifications, masquage à l'éditeur. |
| `Core/Helper/MfaTelegramStateHelper.php` | Lecture/écriture JSON de l'état, verrou `GET_LOCK` par fournisseur. |
| `Core/Mfa/Telegram/TelegramBotClient.php` et `HttpTelegramBotClient.php` | Client HTTPS à hôte fixe, jeton et méthode validés avant tout appel, réponses bornées. |
| `Core/Mfa/Telegram/MfaTelegramService.php` | Préparation des challenges, envoi des messages, traitement des mises à jour et réponses après commit. |
| `Core/WF/TraitMfaTelegram.php` | Parcours du workflow MFA : démarrage, relève, consommation, enrôlement et step-up. `WFMfa` reste le point d'entrée des contrôleurs. |
| `Core/Controllers/MfaApiController.php` | Routes `/auth/api/mfa/telegram/*` et confirmation d'enrôlement sans code. |
| `Core/Controllers/MyAccountController.php` | Relève d'appairage et routes `/account/api/reauth/telegram/*`. |
| `Core/Helper/Config/FormsHelper.php` et `ConfigurationHelper.php` | Section ROOT `mfa_telegram`, champ jeton masqué, section cachée aux descendants. |
| `Core/Helper/Space/FormsHelper.php`, `SpaceData.php` et `WFSpace.php` | `telegram` dans les moyens autorisés ; défaut `['totp']` inchangé. |
| `PageComponents/Mfa.php`, `MfaForm.vue`, `MfaChallenge.vue`, `Mfa.vue`, `ReauthDialog.vue`, `TelegramLink.vue` et `stores/mfa.js` | Interface. |
| `tests/Integration/MfaIntegrationTest.php` | Tests simulés Telegram et sécurité des sessions en attente. |

Aucun webhook, aucun dispatcher multi-fournisseurs, aucun code Discord, Slack
ou Web Push dans ce lot. Les migrations sont enregistrées sous la version 1.2.3.

## Décisions retenues

| Point | Décision |
| --- | --- |
| Relève seule ou webhook | Relève seule ; webhook hors v1. |
| Réauthentification Telegram | Incluse, y compris dans `ReauthDialog`. |
| Bouton de refus | Quatrième bouton « Ce n'est pas moi ». |
| Mauvais numéro | Challenge fermé après une seule réponse, tracé, sans compter dans le blocage du compte ; l'envoi reste compté dans les plafonds. |
| Unicité du chat entre comptes | Un seul facteur Telegram par compte ; unicité inter-comptes non imposée. |
| Changement ou retrait du bot | Autorisé avec avertissement ; les facteurs de l'ancien bot deviennent inutilisables ; le reset MFA administratif reste le recours. |
| Validation à l'enregistrement | `getMe` et `deleteWebhook` exigés, refus en cas d'échec ; un webhook détecté pendant la relève est supprimé. |
| État de relève | Table générique `mfa_provider_state` sous verrou ; pas de fichier d'offset. |
| Durée, boutons, intervalle | Demande de cinq minutes, numéro à deux chiffres, trois boutons plus le refus, relève de la page toutes les deux secondes et une relève serveur par seconde au maximum. |
| Version | 1.2.3 avec `Mig_1_2_3` et `Mig_1_2_3_Telegram`. |

## Tests et vérifications réalisés

- Tests d'intégration MFA sur MariaDB avec faux client Telegram : enrôlement
  par lien `/start` et confirmation sur le site, connexion par numéro,
  réauthentification Telegram, mauvais numéro, refus, chat distant, groupe,
  jeton de bot dédié, jeton masqué à l'éditeur, jeton ou méthode malformés
  refusés avant tout appel réseau.
- Tests des sessions en attente : compte bloqué pendant le parcours,
  changement de mot de passe avec incrément de `auth_version`.
- Tests unitaires MFA et du composant `core.mfa` ; build Vue réussi.
- Non couvert par un test dédié : concurrence réelle de plusieurs relèves,
  expiration ou changement de politique en cours de parcours, second usage du
  même jeton de démarrage (le code le refuse). L'essai réel avec un bot dédié
  et son jeton saisi dans la configuration ROOT reste à faire.
