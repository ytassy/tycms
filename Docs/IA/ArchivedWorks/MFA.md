# Chantier MFA — double authentification

> **Document archivé.** Le périmètre initial du chantier MFA (lots A à E) est
> terminé. WebAuthn/passkeys (lot F), l’outil local de récupération ROOT et les
> essais réels des transports SMS et SMTP restent suivis dans
> [Travaux restants](../TRAVAUX_RESTANTS.md).

Conception de la double authentification des comptes TyCMS, de la politique
par Space, de la page de vérification après connexion et du composant de page
« Double authentification ». Ce document fixe les décisions proposées, les
parcours, le schéma et les limites. Il inclut le traitement des constats
d'audit SEC-019 et SEC-022.

Le lot Telegram est décrit dans l’archive du chantier
[MFA Telegram](../ArchivedWorks/MFA_TELEGRAM.md).

## Objectif

- Quatre moyens : application TOTP, SMS (SMS Factor ou OVH SMS), code par
  e-mail et codes de secours.
- Une politique par Space : MFA obligatoire, et obligation facultative pour
  les connexions SSO.
- Une page technique `/mfa`, servie après la validation du mot de passe ou du
  SSO, avant l'ouverture réelle de la session utilisateur.
- Un composant de page `core.mfa` pour que le propriétaire gère ses moyens,
  distinct de « Mon compte ».
- Corriger SEC-019 (changement d'e-mail depuis une session compromise) et
  SEC-022 (changement d'e-mail administratif sous `USERS_CRUD`) dans le même
  lot.

## Décisions structurantes

| Sujet | Décision proposée |
| --- | --- |
| Portée du compte | Le MFA est **global au compte**, pas propre à un Space. Un seul secret TOTP, un seul numéro SMS, un seul jeu de codes de secours. |
| Autorité de la politique | La politique est lue dans l'**espace principal** du compte (`users.space_id`), comme la récupération de mot de passe. Un espace où le compte n'est que membre ne peut ni imposer ni affaiblir la politique de son espace principal. |
| Session intermédiaire | Le mot de passe ou le SSO ne crée **pas** de session authentifiée tant que le MFA est attendu. La session ne porte qu'un état `mfa_pending` à durée courte ; `user_id` reste `null`. Aucune route protégée n'est donc accessible avant la validation. |
| Exemption SSO | `mfa_required=true` + `mfa_sso_exempt=true` supprime l'obligation d'**activer** un moyen pour une connexion SSO. Un moyen déjà activé par l'utilisateur reste demandé, pour ne pas dégrader silencieusement son compte. Voir la question Q1. |
| Moyens à la connexion | Tout moyen vérifié, ou un code de secours, peut satisfaire le contrôle : TOTP, SMS, e-mail, code de secours. Le moyen préféré est TOTP, puis SMS, puis e-mail, puis code de secours. |
| Transport e-mail | Les codes MFA et les messages de sécurité utilisent le **canal de sécurité des comptes réservé à ROOT** (même SMTP que « Mot de passe oublié »), jamais le SMTP administrable du Space. Sinon un `SPACE_ADMIN` pourrait détourner un code, comme dans SEC-018. |
| Transport SMS | Les identifiants SMS Factor / OVH sont dans la configuration de Core, réservée à ROOT, par espace principal. Un administrateur de Space ne peut pas les changer. |
| Changement d'e-mail | Réauthentification explicite obligatoire, puis confirmation par lien envoyé à la **nouvelle** adresse. L'ancienne adresse reste l'adresse de récupération tant que le lien n'est pas validé. L'ancienne adresse est prévenue après le changement. |
| Changement d'e-mail administratif | Réservé à `USERS_ADMIN`, jamais `USERS_CRUD`. L'ancienne adresse est prévenue. `USERS_ADMIN` administre déjà mot de passe et liens SSO : la frontière existante est conservée, sans nouvelle permission. |
| Réauthentification | Fenêtre explicite de 10 minutes, ouverte uniquement par un contrôle de mot de passe, un code MFA ou un aller-retour SSO. Une connexion ordinaire n'ouvre pas cette fenêtre : changer l'e-mail juste après le login demande quand même la preuve. |

## Périmètre et hors périmètre

Dans le périmètre :

- tables, migration et services MFA ;
- page `/mfa` et ses API ;
- composant `core.mfa` et son formulaire d'édition ;
- options d'espace et configuration ROOT des transports ;
- réauthentification des actions sensibles ;
- confirmation du changement d'e-mail ;
- réinitialisation administrative du MFA ;
- journaux, événements, modèles d'e-mail et tests.

Hors périmètre pour cette version :

- WebAuthn, passkeys et clés de sécurité physiques ; ils constituent le lot F, après ce premier lot.
- notifications push et applications mobiles ;
- « se souvenir de cet appareil » et cookies de confiance ;
- SAML ;
- limitation globale des tentatives de connexion par IP (SEC-020) ;
- révocation des sessions après un changement de mot de passe administratif
  (SEC-021) ;
- politique MFA par fournisseur SSO ou par rôle.

## Schéma de données

Migration Core `Mig_1_2_1` (nom à aligner sur la release livrée), quatre tables.

### `user_mfa_factors`

Un moyen vérifié par type et par compte.

```sql
CREATE TABLE IF NOT EXISTS `user_mfa_factors` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `user_id` bigint unsigned NOT NULL,
    `type` varchar(16) NOT NULL,                 -- totp | sms | email
    `label` varchar(100) NOT NULL DEFAULT '',    -- nom libre : « Téléphone », « Ordinateur »
    `secret_data` mediumblob DEFAULT NULL,       -- secret TOTP ou téléphone, chiffré
    `secret_key_version` smallint unsigned NOT NULL DEFAULT 1,
    `verified_at` datetime NOT NULL,
    `last_used_at` datetime DEFAULT NULL,
    `last_used_step` bigint unsigned DEFAULT NULL,
    `created` datetime NOT NULL DEFAULT current_timestamp(),
    `updated` datetime DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_user_mfa_factor_user` (`user_id`, `type`),
    CONSTRAINT `fk_user_mfa_factor_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

- `type='totp'` : `secret_data` contient le secret Base32, chiffré avec
  `CryptHelper` et l'usage `mfa-totp:v1`.
- `type='sms'` : `secret_data` contient le numéro E.164, chiffré avec l'usage
  `mfa-sms:v1`. Le masquage est calculé à la lecture.
- `type='email'` : `secret_data` reste `null`. Le moyen vise l'adresse courante
  `users.email` ; tout changement d'adresse supprime ce moyen.
- `last_used_step` refuse la réutilisation d'un même pas TOTP (rejeu).
- Plusieurs lignes par type : un compte peut avoir plusieurs applications TOTP
  et plusieurs numéros SMS. Le libellé `label` les distingue dans l'interface.
- Le moyen e-mail reste unique par compte (même adresse) ; le WF le garantit.
- Configurer un nouveau moyen ajoute une ligne ; supprimer un moyen cible son
  `id`. Aucune contrainte d'unicité `(user_id, type)`.

### `user_mfa_backup_codes`

```sql
CREATE TABLE IF NOT EXISTS `user_mfa_backup_codes` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `user_id` bigint unsigned NOT NULL,
    `code_hash` binary(32) NOT NULL,             -- HMAC-SHA-256
    `used_at` datetime DEFAULT NULL,
    `created` datetime NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_mfa_backup_hash` (`user_id`, `code_hash`),
    KEY `idx_user_mfa_backup_user` (`user_id`, `used_at`),
    CONSTRAINT `fk_user_mfa_backup_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

- Dix codes générés à la fois, format `XXXXX-XXXXX`, alphabet sans caractères
  ambigus (`23456789ABCDEFGHJKLMNPQRSTUVWXYZ`), soit 50 bits par code.
- Stockage `HMAC-SHA-256(user_id . ':' . code, Configuration.secret)`, jamais le
  code en clair. Comparaison avec `hash_equals`.
- Usage unique : `UPDATE ... SET used_at = now WHERE id = % AND used_at IS NULL`
  et contrôle du nombre de lignes affectées.
- Régénérer supprime tous les anciens codes et en recrée dix.
- Les codes usagés restent jusqu'à la régénération ; le nombre restant est
  calculé par requête.

### `user_mfa_challenges`

État serveur des vérifications, enrôlements et réauthentifications.

```sql
CREATE TABLE IF NOT EXISTS `user_mfa_challenges` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `user_id` bigint unsigned NOT NULL,
    `context` varchar(16) NOT NULL,              -- login | enroll | stepup
    `method` varchar(16) NOT NULL,               -- totp | sms | email | backup
    `factor_id` bigint unsigned DEFAULT NULL,    -- moyen TOTP/SMS/e-mail visé
    `challenge_hash` char(64) NOT NULL,          -- SHA-256 du jeton de session
    `secret_data` mediumblob DEFAULT NULL,       -- secret TOTP ou téléphone en attente
    `secret_key_version` smallint unsigned NOT NULL DEFAULT 1,
    `code_hash` binary(32) DEFAULT NULL,         -- OTP SMS/e-mail, HMAC
    `attempts` tinyint unsigned NOT NULL DEFAULT 0,
    `sends` tinyint unsigned NOT NULL DEFAULT 0,
    `expires_at` datetime NOT NULL,
    `consumed_at` datetime DEFAULT NULL,
    `created` datetime NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`),
    KEY `idx_user_mfa_challenge_user` (`user_id`, `context`, `created`),
    KEY `idx_user_mfa_challenge_factor` (`factor_id`),
    CONSTRAINT `fk_user_mfa_challenge_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_user_mfa_challenge_factor`
        FOREIGN KEY (`factor_id`) REFERENCES `user_mfa_factors` (`id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

- Le jeton brut du challenge n'est que dans la session ; la table n'en garde
  que l'empreinte. L'API ne reçoit jamais un identifiant de challenge du client.
- `secret_data` est chiffré (`mfa-enroll:v1`) : un secret TOTP en attente ou le
  téléphone à vérifier pendant un enrôlement SMS.
- `code_hash` est réservé aux OTP SMS/e-mail ; TOTP, code de secours et
  réauthentification par mot de passe n'en stockent pas.
- `factor_id` désigne le moyen choisi quand plusieurs TOTP ou SMS existent. Il
  reste nul pour un code de secours, une réauthentification par mot de passe ou
  une connexion SSO.
- `attempts` et `sends` portent les plafonds par challenge. Les plafonds par
  compte sur une fenêtre sont calculés sur `created`.
- Un challenge consommé n'est plus utilisable ; le nettoyage horaire supprime
  les lignes expirées de plus de 24 heures.

### `user_email_changes`

Changement d'adresse en attente de confirmation.

```sql
CREATE TABLE IF NOT EXISTS `user_email_changes` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `user_id` bigint unsigned NOT NULL,
    `old_email` varchar(100) NOT NULL,
    `new_email` varchar(100) NOT NULL,
    `token_hash` binary(32) NOT NULL,
    `expires_at` datetime NOT NULL,
    `created` datetime NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_email_change` (`user_id`),
    UNIQUE KEY `uq_email_change_token` (`token_hash`),
    CONSTRAINT `fk_user_email_change_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

- Jeton aléatoire de 32 octets, empreinte `SHA-256('email-change:v1:' . jeton)`,
  expiration une heure, usage unique.
- `old_email` détecte une demande devenue obsolète si l'adresse a changé
  entre-temps.
- Une seule demande par compte ; une nouvelle remplace l'ancienne.

La seule colonne ajoutée à `users` est `email_verified`, décrite dans la
section « Validation des adresses e-mail par lien ». Les politiques restent
dans `spaces.params`, sans migration de données : les valeurs absentes valent
`false`.

## Politique de connexion

Deux booléens dans `spaces.params`, modifiables avec `SPACE_ADMIN` :

| Clé | Libellé | Défaut |
| --- | --- | --- |
| `mfa_required` | Imposer la double authentification | `false` |
| `mfa_sso_exempt` | MFA facultative pour les connexions SSO | `false` |
| `mfa_methods` | Types autorisés : `totp`, `sms`, `email` | `['totp']` |

La politique est lue dans l'espace principal du compte. `mfa_sso_exempt` n'a
d'effet que si `mfa_required` est vrai. `mfa_methods` filtre à la fois les
moyens proposés à l'enrôlement et ceux acceptés à la connexion : un moyen
existant dont le type n'est plus autorisé n'est pas proposé et ne satisfait pas
la politique. Il reste visible dans la gestion du compte pour être supprimé.
`mfa_methods` vide est refusé lorsque `mfa_required` est vrai. Une méthode dont
le transport ROOT n'est pas configuré (SMS ou e-mail) n'est pas proposée.

Matrice appliquée après validation du mot de passe ou du SSO :

| `mfa_required` | Connexion | Moyen vérifié | Résultat |
| --- | --- | --- | --- |
| non | locale ou SSO | non | session ouverte |
| non | locale ou SSO | oui | vérification MFA |
| oui | locale | non | enrôlement obligatoire |
| oui | locale | oui | vérification MFA |
| oui | SSO, `mfa_sso_exempt=false` | non | enrôlement obligatoire |
| oui | SSO, `mfa_sso_exempt=false` | oui | vérification MFA |
| oui | SSO, `mfa_sso_exempt=true` | non | session ouverte |
| oui | SSO, `mfa_sso_exempt=true` | oui | vérification MFA (voir Q1) |

Pseudo-code :

```php
$requiredForLogin = $required && !($method === 'sso' && $ssoExempt);
$allowed = $this->allowedMethods($primarySpace);       // totp, sms, email
$usable = $this->usableFactorTypes($userId, $allowed);  // transport disponible compris
$hasFactor = $usable !== [];

if ($hasFactor) {
    // Tout moyen autorisé et activé reste honoré, y compris après un SSO exempté.
    return $this->beginPending('login', $userId, $method, $space);
}
if ($requiredForLogin) {
    $enrollable = $this->enrollableMethods($primarySpace, $allowed);
    if ($enrollable === []) {
        // Configuration incohérente : refus explicite, journal, pas de session.
        throw new LogEventException('MFA_NO_METHOD_AVAILABLE', 'Aucun moyen MFA disponible.', 'mfa');
    }
    return $this->beginPending('enroll', $userId, $method, $space);
}
return $this->completeLogin($userId, $space, $method);
```

Le compte de service (`users.type='service'`), bloqué ou supprimé est refusé
avant toute décision MFA. Les comptes de service ne peuvent pas se connecter
interactivement et n'ont pas de MFA.

## Parcours de connexion

### Connexion locale

1. `POST /auth/api/login` vérifie le jeton de formulaire, puis
   `WFUser::loginUser()` vérifie le mot de passe, réhash si nécessaire et
   marque `local_password_enabled`.
2. `WFMfa::completePrimaryLogin()` lit la politique de l'espace principal.
3. Sans MFA attendu : rotation de session, `setSpaceId`, `setUser`, journal,
   destination habituelle.
4. Avec MFA attendu : rotation de session, `setSpaceId`, état `mfa_pending`,
   `user_id=null`, challenge en base. La réponse renvoie `{url: '/mfa',
   mfa: true}`.
5. Le composant Login redirige vers l'URL renvoyée par l'API (`/mfa`).

`WFAuthentication::login()` reste le seul appelant de `WFUser::loginUser()` ;
la mise en session quitte `WFUser` pour `WFMfa`.

### Connexion SSO

1. `/sso/callback` résout ou crée le compte comme aujourd'hui.
2. Avant de poser la session, `WFSso::finishLogin()` appelle
   `WFMfa::completePrimaryLogin($userId, 'sso', $space)`.
3. Si un état est en attente, le contrôleur redirige `/mfa` ; sinon il redirige
   la destination habituelle ou le retour de liaison.
4. Le flux de **liaison** SSO reste inchangé : il ne remplace pas la session.
5. Un nouveau flux `reauth` est ajouté pour la réauthentification sensible
   (voir plus bas).

### Inscription locale et SSO

L'inscription ouvre aujourd'hui une session immédiatement. Elle passe désormais
par le même contrôle : un nouvel inscrit dont l'espace principal impose le MFA
arrive sur `/mfa` en mode enrôlement. Le message de bienvenue reste enfilé
après le commit.

### Changement de Space

Aucun contrôle MFA : la session est déjà complète. La politique s'applique à la
connexion, pas à la navigation entre espaces.

### Réinitialisation de mot de passe

Le parcours existant reste inchangé : il ne crée pas de session. Il ne
réinitialise **jamais** le MFA, sinon la compromission d'une boîte e-mail
contournerait le second facteur. Après récupération, la connexion repasse par
le MFA.

## Session intermédiaire

Clé de session `mfa_pending` :

```php
[
    'challenge_id' => 42,
    'challenge_token' => '…',   // brut, comparé à challenge_hash
    'user_id' => 123,
    'space_id' => 2,
    'method' => 'local',        // local | sso
    'mode' => 'verify',         // verify | enroll
    'return_path' => '/fr/mon-compte',
    'created' => 1760000000,
    'expires' => 1760000900,
]
```

- Durée de l'état : 15 minutes. Un challenge TOTP ou d'enrôlement expire au
  plus tard avec l'état ; un OTP SMS/e-mail expire après 10 minutes et peut
  être renvoyé dans la fenêtre restante.
- `user_id` n'est pas posé : toutes les routes protégées restent fermées.
  Aucun filtre global n'est nécessaire.
- La session est renouvelée avant la pose de l'état, puis à la réussite.
- `return_path` vient du serveur, pas d'un paramètre client. Toute valeur
  interne est revalidée avec `AccountReturnPath::validate()`.
- Un nouvel essai de connexion remplace l'état et supprime le challenge
  précédent de la session.
- À l'expiration, le challenge et l'état sont effacés ; `/mfa` renvoie vers la
  connexion avec un message générique.
- `logout` et `cancel` détruisent la session. Le MFA en attente ne peut pas
  accéder aux menus ni aux API privées.

## Page `/mfa`

Route technique `GET /mfa`, hors menu, comme `/login-fb`. Contrôleur mince :

```php
if ($session->getUserId() !== null) {
    return new RedirectResponse($this->coreAuthenticationHelper->destination());
}
if (!$this->wfMfa->hasPendingLogin()) {
    $this->session->initialize();
    $this->session->setSpaceId($this->coreSpaceHelper->getCurrentSpace()->id);
    $this->pendingMessageQueue->warning('Votre vérification a expiré. Reconnectez-vous.');
    return new RedirectResponse($this->coreUserHelper->getLoginUrl());
}
$response = $this->getViewResponse(new Mfa($this));
$response->httpHeaders['Cache-Control'] = 'private, no-store';
$response->httpHeaders['Referrer-Policy'] = 'no-referrer';
$response->httpHeaders['X-Robots-Tag'] = 'noindex, nofollow';
return $response;
```

Props envoyées au composant Vue `core/mfa-challenge`, sans secret :

| Prop | Contenu |
| --- | --- |
| `mode` | `verify` ou `enroll` |
| `email` | adresse masquée (`c•••@exemple.test`) |
| `methods` | moyens disponibles et destination masquée |
| `defaultMethod` | `totp`, `sms`, `email` ou `backup` |
| `enrollMethods` | TOTP, SMS et e-mail disponibles pour l'enrôlement |
| `backupCodesRemaining` | nombre de codes de secours restants |
| `loginUrl`, `cancelUrl` | retour à la connexion, annulation |
| `expiresAt` | échéance de l'état |

Le HTML initial ne contient que « Chargement de la vérification… » et une
explication `noscript`. L'état est chargé par l'API de session.

### Interface de vérification

- Saisie du code à six chiffres, `inputmode="numeric"`,
  `autocomplete="one-time-code"`, collage accepté, autofocus.
- Bouton **Valider**, désactivé pendant l'appel.
- **Utiliser un autre moyen** : liste des moyens vérifiés.
- **Recevoir un code** pour SMS/e-mail, avec compte à rebours de 20 secondes
  et trois envois maximum par challenge.
- **Utiliser un code de secours** pour le format `XXXXX-XXXXX`.
- **Annuler** : détruit la session et revient à la connexion.
- Messages génériques « Code invalide ou expiré. » sans distinguer le moyen.
- Après vingt échecs : état détruit, retour à la connexion et blocage du MFA
  pendant 15 minutes ; les lignes de challenge échouées restent en base pour
  conserver le compteur.

### Interface d'enrôlement

Assistant en trois étapes :

1. Choix du moyen : TOTP recommandé, SMS si le transport est configuré,
   e-mail si le canal de sécurité est configuré.
2. Vérification :
   - TOTP : QR code `otpauth://`, secret manuel de secours, saisie d'un code ;
   - SMS : numéro international, envoi, saisie du code ;
   - e-mail : envoi à l'adresse du compte, saisie du code.
3. Codes de secours : dix codes affichés **une seule fois**, copie et
   téléchargement local, accusé de réception, puis redirection.

Le code TOTP est vérifié en fenêtre ±1 pas de 30 secondes. Le secret et les
codes de secours ne quittent jamais l'état local du composant ; ils ne vont ni
dans Pinia, ni dans le stockage du navigateur, ni dans un journal.

## Gestion du compte — composant `core.mfa`

Classe `Core/PageComponents/Mfa.php`, catégorie **Authentification**, libellé
**Double authentification (MFA)**. Enregistrement dans
`Core\Plugin::coreOnRegisterPageComponents()`, dans `main.js` pour le composant
public et dans `componentRegistry.js` pour le formulaire d'édition.

### Options de l'éditeur

| Propriété | Défaut | Effet |
| --- | --- | --- |
| `readonly` | `false` | Masque toutes les actions de modification |
| `show_totp` | `true` | Affiche la section TOTP |
| `show_sms` | `true` | Affiche la section SMS |
| `show_email` | `true` | Affiche la section e-mail |
| `show_backup_codes` | `true` | Affiche les codes de secours |

Formulaire Vue `MfaForm.vue` enregistré sous `core/mfa`, comme
`MyAccountForm.vue`. `getPropsSchema()` refuse toute propriété inconnue.
Comme pour « Mon compte », ces options sont **visuelles** : elles masquent des
actions, mais l'API personnelle reste accessible au propriétaire et refait ses
propres contrôles. Les modales réutilisent `AppDialogs`, le composant `modal`
commun, les confirmations et les raccourcis `ctrl-s` / `esc`.

### Rendu public

- Visiteur déconnecté : message « Connectez-vous pour gérer votre double
  authentification. ».
- Connecté : conteneur neutre, puis chargement par `GET /account/api/mfa`.
- Aperçu de l'éditeur : exemples fictifs (TOTP actif, SMS non configuré,
  e-mail actif, huit codes de secours), sans donnée personnelle.
- Aucun secret, aucune adresse complète, aucun code dans le HTML.

### Interface

- Bandeau d'état : MFA actif ou inactif ; avertissement si l'espace principal
  l'impose et qu'aucun moyen n'est actif.
- **Applications d'authentification** : liste des TOTP avec libellé, dernière
  utilisation, bouton Ajouter et Supprimer par ligne.
- **SMS** : liste des numéros masqués, libellé, bouton Ajouter et Supprimer par
  ligne.
- **E-mail** : adresse masquée, bouton Activer / Désactiver (un seul moyen).
- **Codes de secours** : nombre restant, bouton Générer de nouveaux codes.
- Les types non autorisés par l'espace principal sont masqués à l'ajout ; un
  moyen existant de type désactivé reste listé avec un avertissement et peut
  être supprimé.
- Toute action sensible ouvre la modale de réauthentification si la fenêtre de
  10 minutes n'est pas ouverte.
- Les codes de secours ne sont affichés qu'une fois, dans la modale, avec
  avertissement et téléchargement `.txt` généré localement.
- Retirer le dernier moyen principal est refusé si l'espace principal impose
  le MFA. Sinon, l'opération supprime aussi les codes de secours et désactive
  le MFA.

## API

### Connexion en attente — `/auth/api/mfa`

Accessible uniquement avec un état `mfa_pending`, CSRF de session, réponses
`private, no-store`.

| Méthode | Chemin | Entrée | Effet |
| --- | --- | --- | --- |
| `POST` | `/verify` | `method`, `factorId?`, `code` | Vérifie TOTP, SMS, e-mail ou code de secours ; ouvre la session |
| `POST` | `/send` | `method`, `factorId?` | Envoie ou renvoie un OTP SMS/e-mail |
| `POST` | `/enroll/start` | `method`, `phone?`, `label?` | Prépare un TOTP ou envoie un OTP d'enrôlement |
| `POST` | `/enroll/confirm` | `method`, `code`, `label?` | Active le moyen, génère les codes de secours au besoin |
| `POST` | `/cancel` | — | Détruit l'état et la session, renvoie l'URL de connexion |

`/verify` et `/enroll/confirm` renvoient `{url, mfa: false, backup_codes?}` en
cas de réussite. Les codes de secours ne figurent que dans la réponse
d'enrôlement ou de régénération, une seule fois.

### Compte connecté — `/account/api/mfa`

Toutes les réponses de ce groupe sont privées et `no-store`. L'identité vient
uniquement de la session ; aucun identifiant de compte n'est accepté du client.

| Méthode | Chemin | Entrée | Effet |
| --- | --- | --- | --- |
| `GET` | `/account/api/mfa` | — | État des moyens, politique, disponibilité, réauthentification |
| `POST` | `/account/api/mfa/start` | `method`, `phone?`, `label?` | Prépare un TOTP ou envoie un OTP |
| `POST` | `/account/api/mfa/confirm` | `method`, `code`, `label?` | Ajoute le moyen |
| `POST` | `/account/api/mfa/remove` | `factorId` | Retire un moyen précis |
| `POST` | `/account/api/mfa/backup-codes` | — | Régénère dix codes, renvoyés une fois |
| `POST` | `/account/api/reauth` | `method`, `password?`, `code?` | Ouvre la fenêtre de 10 minutes |
| `POST` | `/account/api/reauth/sso` | `providerId`, `returnPath` | Lance l'aller-retour SSO de réauthentification |
| `POST` | `/account/api/reauth/logout` | `returnPath` | Détruit la session et renvoie une URL de connexion avec jeton de retour signé |
| `POST` | `/account/api/email/cancel` | — | Annule un changement d'adresse en attente |

`GET /account/api` est enrichi de `email_change_pending` et d'un résumé
`security` (`mfa_enabled`, `reauth_recent`, `reauth_methods`) pour que la modale
de profil sache quand demander la preuve.

### Changement d'adresse

| Méthode | Chemin | Effet |
| --- | --- | --- |
| `POST` | `/account/api/save` | Les champs ordinaires restent immédiats ; un e-mail modifié exige une réauthentification récente et crée une demande |
| `GET` | `/confirm-email/{token}` | Affiche la confirmation sans consommer le jeton |
| `POST` | `/confirm-email/{token}` | Applique le changement, CSRF, jeton à usage unique |

### Administration

| Méthode | Chemin | Droit | Effet |
| --- | --- | --- | --- |
| `GET` | `/administrator/api/users/read` | `USERS_READ` + `USERS_ADMIN` pour la section MFA | Ajoute l'état MFA au compte |
| `POST` | `/administrator/api/users/mfa/reset` | `USERS_ADMIN` | Supprime moyens, codes, challenges et demande d'e-mail en attente ; révoque les sessions ; notifie |

## Configuration

### Espace

Deux champs dans le formulaire « Connexion et inscription », visibles seulement
avec `SPACE_ADMIN` :

- **Imposer la double authentification** (`mfa_required`, défaut faux) ;
- **MFA facultative pour les connexions SSO** (`mfa_sso_exempt`, défaut faux) ;
- **Moyens autorisés** (`mfa_methods`, défaut `['totp']`) : TOTP, SMS, e-mail.
  Au moins un moyen est requis si `mfa_required` est vrai. L'activation d'un
  type ne crée pas le transport : SMS et e-mail restent dépendants de la
  configuration ROOT de l'espace principal.

Description : « S'applique aux comptes dont cet espace est l'espace principal,
quel que soit l'espace utilisé pour se connecter. L'activation n'est pas
imposée aux connexions SSO : elle suppose que le fournisseur d'identité
applique lui-même une double authentification. Un moyen déjà activé reste
demandé. »

À ajouter :

- `WFSpace::getDefaultParams()` ;
- `WFSpace::getFormValues()` ;
- `Helper/Space/FormsHelper.php` ;
- `Controllers/Admin/Schemas/SpaceData.php` ;
- contrôle serveur explicite : un acteur qui n'a pas `SPACE_ADMIN` ne peut pas
  modifier ces clés, même par un appel direct.

Le numéro de version du formulaire de configuration du plugin Core passe à 8,
par cohérence avec l'ajout des champs ; il ne modifie pas la résolution des
valeurs existantes.

### Canal de sécurité des comptes (ROOT)

Le canal existant « Récupération des comptes » devient **Sécurité des
comptes** et sert :

- le lien de récupération de mot de passe ;
- le code MFA par e-mail ;
- le lien de confirmation du changement d'adresse ;
- les avis de sécurité (changement d'adresse, réinitialisation MFA).

Champs ajoutés à la section Core :

| Champ | Rôle |
| --- | --- |
| `mfa_email_enabled` | Autorise le code MFA par e-mail, si le canal est activé et valide |
| `mfa_sms_enabled` | Autorise le code MFA par SMS |
| `mfa_sms_provider` | `smsfactor` ou `ovh` |
| `mfa_sms_sender` | Expéditeur alphanumérique, 11 caractères maximum |
| `mfa_sms_factor_token` | Jeton API SMS Factor, chiffré, vide conserve l'ancien |
| `mfa_sms_ovh_endpoint` | `eu`, `ca` ou `us` |
| `mfa_sms_ovh_application_key` | Identifiant d'application OVH |
| `mfa_sms_ovh_application_secret` | Secret d'application OVH, chiffré |
| `mfa_sms_ovh_consumer_key` | Consumer key OVH, chiffrée |
| `mfa_sms_ovh_service` | Nom du service SMS OVH |

Les secrets sont chiffrés avec `CryptHelper` et un usage distinct par
fournisseur. L'éditeur ne les réaffiche jamais : champ vide = conserver,
saisie = remplacer, action explicite = supprimer. `prepareForStorage()` et
`prepareForEditor()` masquent les valeurs comme pour le mot de passe SMTP.

Le canal reste réservé à ROOT (`plg_core__ROOT`) et par espace. Un
`SPACE_ADMIN` ne peut ni changer l'expéditeur, ni les identifiants, ni le SMTP.

### Messages et modèles

Trois modèles Core, `customizable: true` mais `rootOnly: true` :

- `plg_core__mfa_code` : variables `%code%`, `%expiry_minutes%`,
  `%space_title%` ; objet générique, code dans le corps ;
- `plg_core__email_change_confirm` : variable `%confirm_url%` ;
- `plg_core__security_notice` : variables `%title%`, `%body%`,
  `%space_title%` ; aucun lien obligatoire.

Les messages partent sans l'habillage ordinaire du Space, comme le message de
récupération, pour ne pas dépendre d'un modèle administrable localement.

Le SMS est un texte fixe et court, sans lien ni donnée de compte :
« Votre code de connexion TyCMS : 123456. Valable 10 minutes. »

## Fournisseurs SMS

Interface interne `Core/Mfa/Sms/SmsProvider` :

```php
interface SmsProvider
{
    public function send(string $recipient, string $message, array $configuration): bool;
}
```

Deux implémentations sans SDK :

- `SmsFactorProvider` : POST HTTPS JSON sur `https://api.smsfactor.com/send`,
  en-tête `Authorization: Bearer`. Le corps suit le contrat « campagne » de la
  documentation et du SDK PHP officiels : `sms.message` (`text`, `pushtype`
  `alert`, `sender` facultatif) et `sms.recipients.gsm[].value`, numéro E.164
  sans `+`. Un statut applicatif négatif est traduit en code stable
  (`SMS_FACTOR_AUTHENTICATION_FAILED`, `SMS_FACTOR_INVALID_REQUEST`,
  `SMS_FACTOR_INSUFFICIENT_CREDITS`, `SMS_FACTOR_UNKNOWN`, `SMS_FACTOR_REJECTED`) ;
  `-8` (campagne en modération) est accepté sans renvoi.
- `OvhSmsProvider` : POST sur `/sms/{service}/jobs`, en-tête
  `X-Ovh-Application`, `X-Ovh-Consumer`, `X-Ovh-Timestamp`, signature
  `$1$sha1(secret + consumer + méthode + URL + corps + timestamp)` ; heure
  récupérée sur `/auth/time` et mise en cache pour la requête.

Règles communes :

- HTTPS obligatoire, TLS vérifié, redirections refusées, délai de 8 secondes.
- Numéro normalisé E.164 (`+` puis 8 à 15 chiffres) ; sinon refus explicite.
- Aucun code, numéro complet, jeton ou corps de réponse dans les journaux.
- Un échec renvoie un message générique ; le fournisseur, le code d'échec
  stable, le statut HTTP et le statut applicatif numérique éventuel vont dans
  le journal.
- Jamais de nouvel essai automatique dans la requête de connexion : un renvoi
  est une action explicite de l'utilisateur, plafonnée.

Le service `SmsSender` choisit le fournisseur selon la configuration de
l'espace principal, valide la disponibilité et délègue. Il est injectable pour
les tests.

## Correctifs SEC-019 et SEC-022

### SEC-019 — session compromise et changement d'e-mail

Chaîne actuelle : `WFMyAccount::save()` écrit l'e-mail immédiatement, sans
preuve récente. Une session volée peut choisir une adresse contrôlée, demander
la récupération et obtenir un accès persistant.

Traitement proposé :

1. **Réauthentification explicite** avant toute demande de changement
   d'e-mail. Méthodes, dans cet ordre :
   - MFA vérifié : code MFA (TOTP, SMS, e-mail ou code de secours) ;
   - sinon mot de passe local connu : mot de passe actuel ;
   - sinon compte SSO seul : aller-retour OIDC `prompt=login` sur un
     fournisseur déjà lié, flux `reauth` distinct du login et de la liaison.
   La fenêtre ouvre `reauth_until = now + 600`, liée au compte et à la session.
2. **Confirmation de la nouvelle adresse** : l'ancienne adresse reste
   l'adresse du compte et de la récupération tant que le lien envoyé à la
   nouvelle adresse n'est pas validé. Le lien expire en une heure, est à usage
   unique et compare `old_email` pour refuser une demande obsolète. L'unicité
   globale de la nouvelle adresse est contrôlée à la demande et à la
   confirmation.
3. **Avis à l'ancienne adresse** après application : date, ancienne et nouvelle
   adresse, invitation à contacter un administrateur si l'action n'est pas
   voulue. Aucun secret dans l'avis.
4. **Invalidation** : le changement applique l'écriture existante qui efface
   `reset_password_token`, puis supprime le moyen MFA e-mail et toute demande
   en attente. Le MFA TOTP et SMS restent actifs.
5. Si le canal de sécurité n'est pas configuré, le changement est refusé avec
   un message clair ; un administrateur peut toujours le faire avec
   `USERS_ADMIN`.

La réauthentification seule empêche l'exploitation de la session volée. La
confirmation de la nouvelle adresse corrige en plus la limite documentée
« e-mail appliqué sans validation ».

### SEC-022 — changement administratif sous `USERS_CRUD`

Chaîne actuelle : `WFAdminUser::updateUser()` autorise `USERS_CRUD` et écrit
l'e-mail ; `updatePassword()` exige `USERS_ADMIN`.

Traitement proposé :

1. Dans `WFAdminUser::updateUser()`, après validation : si l'e-mail change,
   exiger `USERS_ADMIN` sur `users.space_id`. Les autres champs (nom, fuseau,
   blocage, option d'envoi d'e-mails) restent sous `USERS_CRUD`.
2. Dans `UserAccountEditor.vue`, le champ e-mail d'un compte existant n'est
   éditable que si `user.can_admin`. À la création, `USERS_CRUD` continue de
   choisir l'adresse initiale.
3. Prévenir l'ancienne adresse après le changement, même administratif.
4. Supprimer une demande d'e-mail en attente et le moyen MFA e-mail ; les
   jetons de récupération sont déjà invalidés par l'écriture existante.
5. Conserver les protections ROOT existantes (`getUserRecord`) et ne pas
   élargir `USERS_ADMIN`.

Pourquoi cette frontière : `USERS_ADMIN` porte déjà le mot de passe et les
liens SSO, donc la « sécurité du compte ». La confirmation de la nouvelle
adresse ne suffit pas à corriger SEC-022 : un acteur qui choisit une adresse
qu'il contrôle peut aussi valider le lien. La permission est la vraie barrière.

### Effets communs

- `POST /account/api/sso/start` (liaison) et `unlink` exigent aussi la fenêtre
  de réauthentification : lier une identité est aussi une prise d'accès
  persistante, de la même classe que SEC-019.
- `POST /account/api/password` exige, en plus du mot de passe actuel, un code
  MFA quand un moyen est actif.
- L'ajout, le remplacement et le retrait d'un moyen MFA, **depuis le compte
  connecté**, exigent la fenêtre de réauthentification. L'enrôlement effectué
  pendant la connexion en attente suit la preuve primaire qui vient d'être
  fournie.
- Les tests portent `#[Group('SEC-019')]` et `#[Group('SEC-022')]`.
- Les fiches d'audit seront mises à jour après vérification, dans le dépôt
  privé, avec les preuves et les commandes. Ce dépôt ne se pousse pas sur
  GitHub.

## Réauthentification et actions sensibles

| Action | Preuve demandée |
| --- | --- |
| Changer l'e-mail | MFA, sinon mot de passe, sinon SSO `reauth` |
| Changer le mot de passe | Mot de passe actuel + code MFA si actif |
| Lier ou retirer une identité SSO | Fenêtre de réauthentification |
| Activer, remplacer ou retirer un moyen MFA | Fenêtre de réauthentification |
| Régénérer les codes de secours | Fenêtre de réauthentification |
| Réinitialiser le MFA d'un compte (admin) | `USERS_ADMIN`, journal et avis au compte |

La fenêtre n'est **pas** ouverte par une connexion ordinaire. Elle est liée au
compte et à la session ; un changement d'utilisateur ou une révocation la
ferme.

## Sécurité transverse

- **Aucune session avant MFA** : `user_id` nul, état `mfa_pending` séparé.
- **CSRF** : toutes les routes POST, y compris `/auth/api/mfa/*` ; le jeton de
  session est conservé par la rotation de connexion.
- **Rotation** : à la connexion initiale, puis à la réussite MFA.
- **Plafonds** :
  - 20 tentatives par challenge ;
  - 30 échecs par compte sur 15 minutes, puis blocage du MFA pendant 15 minutes ;
  - 5 envois SMS et 20 envois e-mail par 15 minutes, 50 envois tous canaux par
    24 heures ;
  - renvoi espacé de 20 secondes ;
  - état expiré à 15 minutes, OTP SMS/e-mail à 10 minutes.
- **Compteurs d'échec** : les écritures de tentative sont validées même quand
  l'API renvoie un message d'erreur. Les contrôleurs MFA interceptent
  `ExceptionResponse` et retournent sa réponse, ce qui laisse la transaction de
  route se terminer au lieu de l'annuler. Les lignes de challenge échouées sont
  conservées jusqu'à la purge horaire.
- **Rejeu** : pas TOTP déjà utilisé refusé ; OTP et codes de secours à usage
  unique ; jetons de confirmation à usage unique.
- **Atomicité TOTP** : le pas est réservé par une mise à jour conditionnelle
  (`last_used_step IS NULL OR last_used_step < pas`), pas par une lecture suivie
  d'une écriture. Deux sessions concurrentes ne peuvent pas réussir sur le même
  pas ; la seconde est refusée.
- **Mode d'enrôlement** : une session intermédiaire en mode `verify` ne peut pas
  appeler l'enrôlement pour ajouter un moyen et ouvrir la session. Le contrôle
  est fait dans `enrollmentContext()`.
- **Compteurs de challenge** : les lignes ne sont plus supprimées à
  l'annulation, à l'expiration ou après validation. Elles sont fermées et leur
  secret effacé, mais `attempts` et `sends` restent comptés jusqu'à la purge.
  Une annulation ne remet donc pas les plafonds à zéro.
- **Fenêtres exactes** : les envois et échecs sont datés dans
  `user_mfa_rate_events` ; les sommes utilisent `created_at` de chaque événement,
  pas la date du challenge. La migration `1.2.2` crée cette table et
  `user_mfa_rate_locks`.
- **Réservation sérialisée** : `reserveSend()` verrouille la ligne de compte,
  vérifie les plafonds et insère l'événement dans la même transaction. Deux
  sessions ne peuvent pas prendre la même dernière place. Le comptage de
  réservation est une lecture `FOR UPDATE`, et non un `COUNT` non verrouillé :
  sous REPEATABLE READ, il voit les événements validés après le début de la
  transaction.
- **Migration et reset** : la migration `1.2.2` crée des compteurs vides et ne
  rétro-alimente pas les challenges existants ; le reset administratif supprime
  aussi les événements et le verrou, ce qui remet les plafonds de compte à zéro.
- **Verrouillage global** : `enrollmentContext()` et `completeLogin()` refusent
  l'ouverture d'une session tant que le compte est bloqué, y compris pour un
  enrôlement déjà commencé.
- **Horloge** : la fenêtre TOTP de ±1 pas absorbe un décalage d'environ
  30 secondes. L'horloge du serveur doit rester synchronisée (NTP) ; aucune
  marge plus large n'est appliquée.
- **Comparaisons** : `hash_equals` pour TOTP, OTP, codes de secours et jetons.
- **Chiffrement** : secrets TOTP, téléphones et identifiants SMS avec
  `CryptHelper` ; un changement de `Configuration.secret` rend les moyens
  illisibles et impose une réinitialisation administrative.
- **Journaux** : codes stables (`MFA_CHALLENGE_FAILED`, `MFA_LOCKED`,
  `MFA_FACTOR_ENABLED`, `MFA_FACTOR_DISABLED`, `MFA_RESET`, `MFA_SMS_FAILED`,
  `MFA_MAIL_FAILED`, `EMAIL_CHANGE_REQUESTED`, `EMAIL_CHANGE_CONFIRMED`), avec
  identifiant de compte, type de moyen et raison. Jamais de code, secret,
  numéro complet, adresse complète ni réponse distante brute.
- **Événements** : `core.user.mfa.enabled`, `core.user.mfa.disabled`,
  `core.user.mfa.reset`, `core.user.email.changed`. Journal seul par défaut ;
  l'avis de sécurité est envoyé directement, indépendamment des préférences.
- **ROOT** : la politique s'applique aussi aux comptes ROOT. Un ROOT ne peut
  réinitialiser le MFA d'un ROOT que s'il est lui-même ROOT. Avertir dans
  l'éditeur d'espace qu'il faut au moins un autre ROOT ou des codes de secours
  avant d'imposer le MFA au Space racine.
- **Comptes de service** : aucun MFA, aucune session interactive, aucun
  changement de cette règle.
- **Cache** : `/mfa`, `/confirm-email/*` et toutes les réponses MFA en
  `private, no-store` ; pages non indexables.

## Fichiers et composants proposés

| Emplacement | Rôle |
| --- | --- |
| `Core/Migration/Mig_1_2_1.php` | Quatre tables |
| `Core/Mfa/Totp.php` | Base32, HMAC-SHA-1, URI `otpauth`, vérification et rejeu |
| `Core/Mfa/BackupCodes.php` | Génération, HMAC, consommation |
| `Core/Mfa/Sms/SmsProvider.php` | Contrat interne |
| `Core/Mfa/Sms/SmsFactorProvider.php` | Adaptateur SMS Factor |
| `Core/Mfa/Sms/OvhSmsProvider.php` | Adaptateur OVH |
| `Core/Mfa/Sms/SmsSender.php` | Sélection et validation |
| `Core/Helper/MfaHelper.php` | SQL des moyens, challenges et demandes d'e-mail |
| `Core/Helper/Mail/MfaMailHelper.php` | Code MFA, confirmation et avis via le canal ROOT |
| `Core/WF/WFMfa.php` | Politique, connexion, enrôlement, vérification, réauthentification, reset |
| `Core/Controllers/MfaController.php` | Page `/mfa` |
| `Core/Controllers/MfaApiController.php` | `/auth/api/mfa` |
| `Core/Controllers/MyAccountController.php` | Routes ajoutées `/account/api/mfa/*` et `/account/api/reauth*` |
| `Core/Controllers/ConfirmEmailController.php` | `/confirm-email/{token}` |
| `Core/Controllers/VerifyEmailController.php` | `/verify-email/{token}` et renvoi |
| `Core/WF/WFEmailVerification.php` | Règles d'activation, renvoi et preuve d'adresse |
| `Core/Helper/EmailVerificationHelper.php` | SQL des jetons d'activation |
| `Core/Views/VerifyEmail.php`, `Views/tmpl/verify_email.php` | Page d'activation |
| `Core/Views/Mfa.php`, `Views/ConfirmEmail.php` | Vues PHP |
| `Core/Views/tmpl/mfa.php`, `tmpl/confirm_email.php` | Montage Vue / formulaire |
| `Core/PageComponents/Mfa.php` | Composant `core.mfa` |
| `Core/Mail/CoreEmailTemplates.php` | Trois modèles ajoutés |
| `src/ria/src/components/page/MfaChallenge.vue` | Page de vérification/enrôlement |
| `src/ria/src/components/page/Mfa.vue` | Composant public de gestion |
| `src/ria/src/components/administrator/pages/components/MfaForm.vue` | Formulaire d'édition |
| `src/ria/src/components/features/mfa/` | Modales TOTP, SMS, e-mail, codes, réauthentification |
| `src/ria/src/stores/mfa.js` | État et actions |
| `src/ria/src/components/administrator/users/UserSecurityEditor.vue` | État MFA et reset |
| `src/ria/src/components/administrator/users/UserAccountEditor.vue` | E-mail limité à `can_admin` |

Le QR code est produit côté navigateur par un petit encodeur local (bibliothèque
`qrcode-generator`, MIT, sans dépendance, ajoutée au `package.json` et au
verrou) à partir de l'URI `otpauth`. Il est rendu en SVG par le composant, sans
`v-html`, et aucun service distant n'est appelé.

Les contrôleurs de page et d'API sont déclarés dans
`Core\Plugin::getControllers()`. Les nouveaux accès typés (`wfMfa`,
`coreMfaHelper`, `coreMfaMailHelper`, `coreSmsSender`) sont ajoutés à
`TraitWF` et `TraitCoreAdditionalHelpers`, jamais résolus directement dans les
classes métier.

## Lots de livraison

| Lot | Contenu | Vérifications principales |
| --- | --- | --- |
| A — Socle | Migration, TOTP, codes de secours, helper, politique, config espace, config ROOT, modèles, adaptateurs SMS | Unités TOTP (vecteurs RFC), base32, HMAC, téléphone, signature OVH, validation de config |
| B — Connexion | `WFMfa::completePrimaryLogin`, page `/mfa`, API de vérification/envoi/annulation, enrôlement obligatoire, journal et plafonds | Intégration locale/SSO/inscription, session nulle avant MFA, expiration, 30 échecs et blocage, rejeu, en-têtes |
| C — Gestion | API compte, composant `core.mfa`, formulaire d'édition, reset admin, UI de sécurité | Intégration de plusieurs TOTP/SMS, retrait du dernier moyen, codes de secours, build Vue, aperçu |
| D — Audit | Réauthentification, confirmation d'e-mail, SEC-022, avis, flux SSO `reauth`, tests de groupe | Groupes `SEC-019` et `SEC-022`, refus sans preuve, preuve acceptée, jeton unique, notification |
| E — Clôture | Guides `MFA.md`, `USERS.md`, `MY_ACCOUNT.md`, `SSO.md`, `PASSWORD_RESET.md`, `MAIL.md`, `version.md`, état du projet | Relecture des contrats, `version.json`, audit privé |
| F — WebAuthn (ultérieur) | Passkeys et clés de sécurité, table dédiée, RP ID multi-domaine, UI et tests | À cadrer séparément après ce lot |

## Vérifications proposées

- Unitaires : TOTP avec les vecteurs RFC 6238 (8 chiffres en interne), base32
  aller-retour, URI, rejeu, codes de secours, normalisation E.164, HMAC OTP,
  signature OVH, matrice de politique.
- Intégration MariaDB : migration, tables, connexion locale avec MFA,
  enrôlement TOTP/SMS/e-mail avec transports simulés, code de secours unique,
  plafonds, reset admin, changement d'e-mail, SEC-019 et SEC-022.
- Aucun envoi SMTP/SMS réel dans la suite. Les transports sont simulés en
  mémoire, comme pour la récupération de mot de passe.
- Build Vue et test Node de la bibliothèque QR si elle est ajoutée.
- Intégration MFA : enrôlement obligatoire, refus en mode `verify`, connexion
  TOTP, SMS et e-mail avec transports simulés, code de secours à usage unique,
  rejeu TOTP, réservation atomique du pas, conservation des compteurs après
  annulation, exemption SSO, plafond d'envoi, blocage après 30 échecs.
- Intégration validation d'adresse : login refusé, lien consommé, login accepté.
- Intégration SEC-019 : refus sans preuve, demande après réauthentification,
  confirmation, ancienne adresse conservée puis remplacée, jeton effacé.
- Intégration SEC-022 : refus sous `USERS_CRUD`, succès sous `USERS_ADMIN`,
  adresse marquée vérifiée.
- Intégration reset MFA : refus sous `USERS_CRUD`, succès sous `USERS_ADMIN`,
  facteurs et sessions du compte supprimés.
- Intégration reconnexion : `reauth/logout`, login avec jeton, MFA, retour sur
  la page initiatrice et fenêtre de réauthentification ouverte.
- Unités composant : rendu anonyme, catalogue, options, absence de secret dans
  l'aperçu.
- Essais manuels laissés à Yann : scan du QR avec une application
  d'authentification, réception d'un SMS de test, réception d'un code e-mail,
  parcours visuel de la page `/mfa` et du composant.

## Décisions retenues

Les cinq arbitrages ont été validés :

| Sujet | Décision |
| --- | --- |
| Q1 — exemption SSO | Ne pas imposer l'activation d'un moyen en SSO ; un moyen déjà activé reste demandé. L'utilisateur peut toujours activer un second facteur pour renforcer son compte. |
| Q2 — autorité | Espace principal du compte uniquement, comme la récupération de mot de passe. |
| Q3 — changement d'e-mail | Inclure la confirmation par lien envoyé à la nouvelle adresse, avec conservation de l'ancienne jusqu'à validation. |
| Q4 — codes de secours | Les générer et les afficher sans bloquer la connexion. Ajouter une case « J'ai bien récupéré mes codes » et recommander de les imprimer ou de les conserver hors du voisinage du mot de passe. |
| Q5 — SMS | Configuration ROOT par espace principal, avec SMS Factor ou OVH SMS. |
| Moyens par espace | `mfa_methods` autorise TOTP, SMS et e-mail par espace principal ; un type désactivé n'est ni proposé ni accepté. |
| Moyens multiples | Un compte peut avoir plusieurs TOTP et plusieurs SMS, distingués par un libellé. L'e-mail reste unique. |

Ces décisions sont appliquées dans les sections précédentes. Le bouton ou la
case d'accusé de réception des codes de secours est ajouté à l'assistant
d'enrôlement et à la modale de régénération ; il ne conditionne pas l'ouverture
de la session, mais il est conservé dans l'état local pour que l'utilisateur
puisse imprimer ou télécharger ses codes avant de continuer.

## Validation des adresses e-mail par lien

Nouveau réglage de Space : `email_validation_enabled` (« Valider les adresses
e-mail par lien »), défaut `false`, modifiable avec `SPACE_ADMIN`. Il s'applique
aux comptes dont l'espace principal est cet espace.

### Données

`users.email_verified` est une colonne `tinyint(1) NOT NULL DEFAULT 1`.
Le défaut `1` évite de bloquer les comptes existants lors de la migration.
Les créations soumises à validation écrivent `0` ; une preuve d'adresse écrit
`1`.

```sql
CREATE TABLE IF NOT EXISTS `user_email_verifications` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `user_id` bigint unsigned NOT NULL,
    `email` varchar(100) NOT NULL,
    `token_hash` binary(32) NOT NULL,
    `expires_at` datetime NOT NULL,
    `last_sent` datetime NOT NULL,
    `created` datetime NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_email_verification` (`user_id`),
    UNIQUE KEY `uq_email_verification_token` (`token_hash`),
    CONSTRAINT `fk_user_email_verification_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### Règles

- Inscription locale avec validation active : le compte est créé avec
  `email_verified=0`, un jeton est créé, le lien est envoyé par le **canal de
  sécurité ROOT** de l'espace principal, et aucune session n'est ouverte.
  L'API renvoie la page de connexion avec un message en attente.
- Inscription SSO : si le claim mappé `email_verified` vaut `true`, le compte
  est vérifié et aucune activation n'est envoyée. Sinon, si l'option est
  active, le compte est créé vérifié à `0` et le lien est envoyé ; sans
  l'option, le comportement actuel est conservé (`email_verified=1`).
- Connexion locale ou SSO d'un compte `email_verified=0` alors que l'espace
  principal impose la validation : la connexion est refusée **après** la preuve
  primaire ; un nouvel e-mail est envoyé au plus une fois toutes les 60 secondes,
  avec un message générique. Il n'y a pas d'énumération avant le mot de passe
  ou l'identité SSO.
- Lien `GET /verify-email/{token}` : page de confirmation sans consommation ;
  `POST` avec CSRF applique `email_verified=1`, supprime le jeton et renvoie
  vers la connexion. Le lien expire en 24 heures et est à usage unique.
- Renvoi public : `POST /auth/api/verify-email/resend` avec l'adresse, réponse
  générique, délai de 60 secondes par compte. Le renvoi n'est possible que pour
  un compte actif non vérifié.
- Changement d'e-mail auto-confirmé : le clic sur le lien de la nouvelle adresse
  vaut preuve, `email_verified=1`.
- Changement d'e-mail administratif : l'administrateur agit avec `USERS_ADMIN`
  et l'adresse est considérée vérifiée par autorité administrative ; l'avis à
  l'ancienne adresse reste envoyé. Une évolution ultérieure pourra exiger une
  activation, mais ce n'est pas nécessaire pour SEC-022.
- Un compte `email_verified=0` ne peut pas activer le moyen MFA e-mail sans
  fournir le code envoyé à cette adresse ; ce code vaut aussi preuve et met
  `email_verified=1`.
- Le jeton est stocké haché (`SHA-256('email-verify:v1:' . jeton)`), jamais en
  clair. Les liens sont invalidés par un changement d'adresse, un blocage
  administratif ou une nouvelle demande.

### Modèle d'e-mail

`plg_core__email_verification`, `rootOnly: true`, variable `%verify_url%`,
envoyé sans l'habillage ordinaire du Space via le canal de sécurité ROOT.

## Limites explicites

- Le MFA TOTP, SMS et e-mail n'est pas résistant au phishing en temps réel. Une
  clé WebAuthn serait nécessaire pour cela ; elle est planifiée comme lot F.
- Le SMS est plus faible que le TOTP (SIM swap, SS7). L'e-mail est le moyen le
  plus faible : il dépend de la boîte du compte. L'interface recommande le TOTP.
- Aucun « appareil de confiance » : chaque nouvelle session redemande un code.
  C'est volontaire pour cette version.
- Un utilisateur dont l'espace principal impose le MFA et qui n'a aucun moyen
  doit en activer un à la première connexion. Un acteur qui connaît le mot de
  passe pourrait activer son propre TOTP avant le propriétaire ; l'avis de
  sécurité et la réinitialisation administrative sont les recours. Ce risque
  est inhérent à l'enrôlement forcé.
- Un ROOT unique qui perd son moyen et ses codes de secours ne peut pas être
  récupéré par un autre ROOT. Prévoir un second ROOT ou un outil local de
  réinitialisation ; ce dernier n'est pas inclus dans la proposition initiale.
- Un changement d'e-mail exige le canal de sécurité configuré. Sans lui, seul
  un administrateur `USERS_ADMIN` peut changer l'adresse.
- L'interface et les messages sont en français, comme les autres écrans
  d'authentification. Les modèles d'e-mail ont leurs variantes fr/en.
- La limitation des tentatives de connexion par IP (SEC-020) et la révocation
  des sessions après changement de mot de passe administratif (SEC-021)
  restent ouvertes.
