# Chantier Journal d’événements et notifications

> **Document archivé.** Le chantier est terminé. Ce document conserve les
> décisions et les lots livrés ; les contrats actifs sont dans les guides et les
> limites restantes dans [Travaux restants](../TRAVAUX_RESTANTS.md).

Conception du journal d’activité centralisé et du système de notifications de
TyCMS. Ce document fixe le périmètre, les frontières avec les mécanismes
existants, le modèle de données, les arbitrages actés et les points restant à
préciser. Il ne décrit pas une fonctionnalité livrée : aucune table ni aucun
code de production n’est créé par ce document.

## Objectif

Permettre aux workflows métier du Core, des extensions et de l’automatisation
d’émettre des **événements**, puis :

1. de les historiser dans un journal métier durable ;
2. de notifier les utilisateurs concernés dans l’interface ;
3. de livrer certaines notifications par email, Telegram, Slack, Discord, ntfy
   ou un webhook générique ;
4. de laisser les extensions brancher du code sur ces événements.

L’émission est explicite dans chaque workflow. L’automatisation n’a pas de
traitement particulier : lorsqu’une action d’automatisation appelle un workflow
métier, ce workflow émet l’événement comme s’il était appelé depuis
l’interface. Si cela duplique des appels `emit()` dans plusieurs workflows,
c’est accepté : la lisibilité et la simplicité priment sur la factorisation.

## Décisions actées

| Sujet | Décision |
| --- | --- |
| Nom du service | Pas de « Domain ». `Core\Event\EventEmitter`, `EventDispatcher`, `ExtensionApi\V1\Event\Event` |
| Journal | L’écriture du journal fait partie de la transaction métier. Le système doit fonctionner, pas seulement « best effort » |
| Génération des notifications | Asynchrone : un listener enfile un job de fan-out dans la transaction métier ; les lignes `notifications` (lot 2) et `notification_deliveries` (lot 3) sont créées après le commit. Un échec du job ne remonte pas au métier |
| Automatisation | Aucun pont dédié. Les workflows appelés par l’automatisation émettent normalement |
| Rejeu | Aucun rejeu métier ni de livraison. Le job de fan-out est rejoué automatiquement par la file (2 tentatives) sur erreur technique et relançable depuis Jobs ; la livraison reste à un seul essai |
| `dedup_key` | Supprimé : pas de rejeu métier et émetteurs de confiance. La file garde sa propre clé de déduplication pour le job de fan-out |
| Rétention | Configurable par Space dans la configuration de `plg_core` ; `0` = aucune limite, on conserve tout |
| Capacité | Plafond global de destinataires : `notification_max_recipients = 2000` dans `ConfigurationBase`, surchargeable dans `configuration.php`. La résolution d’audience est bornée à `plafond + 1` |
| Dépassement | Journaliser et ne pas notifier ; jamais de troncature silencieuse. Une audience qui dépasse le plafond n’est pas notifiée |
| ACL inverses | Helper dédié, une requête SQL récursive (groupes puis comptes) avec `limit` obligatoire sur l’énumération finale |
| Interface | Cloche montée en composant global, sans page dédiée ni type de menu ; activée par défaut |
| Boîte de réception | Toutes les notifications de l’utilisateur, tous Spaces confondus, avec badge du Space |
| Email | Canal global réglable comme les autres ; adresse du compte destinataire, non modifiable depuis l'écran ; désactivé par défaut tant que l'utilisateur ne l'active pas |
| Menu | Aucun type de menu « notifications » ; la cloche est un composant global |
| Préférences | Nouveau composant de l’éditeur de page, distinct de « Mon compte ». Livré au lot 3. `ui`, `email`, Telegram, Slack, Discord, ntfy et le webhook générique sont réglables ; l’interface est active par défaut, les canaux externes désactivés |
| Préférence par canal | Une préférence vise une **ligne de canal** : `channel_id` référence `user_notification_channels` et fait partie de la clé unique. Deux webhooks Discord d’un même compte peuvent avoir des réglages différents |
| Validation des payloads | Pas de système `payloadFields` : tout est en code dur |
| Textes | Deux corps distincts : action de l’utilisateur lui-même, action des autres |
| Dispatcher | Oui, minimal : le journal et le fan-out sont des écouteurs ; les extensions peuvent aussi s’y brancher |
| Écouteurs | Critiques par défaut : un écouteur qui échoue annule la transaction ; `critical: false` possible pour un effet accessoire |
| Vue / traité | `seen_date` pour « vu », `handled_date` pour « traité ». Bouton « Tout marquer comme traité » |
| Acteur | Inclus ou non selon la définition de l’événement ; l’utilisateur peut choisir « mes actions » / « actions des autres » pour les canaux externes |
| Admin | Page dédiée « Journal » ; `SYS_EVENT_READ` **par Space**, ajoutée au rôle Root par migration, pas de relance |
| Connexions | Telegram : bot d’installation (jeton chiffré dans `plg_core` du Space racine) ou jeton utilisateur, les deux en option |
| Classes de notification | Transport et canaux déplacés dans `plg_core` ; déclarations d’actions conservées dans `plg_automation` |
| Canaux globaux | `ui` et `email` sont deux lignes globales (`user_id NULL`, ids 1 et 2) ; les connexions personnelles commencent à 1000, comme les rôles et les groupes système |
| Affichage UI | Colonne `notifications.ui` ; la préférence UI par événement la règle, active par défaut. Une ligne masquée reste en base pour les livraisons externes |
| Permission d’un canal | Un type de canal peut déclarer une permission ; elle est vérifiée quand l’utilisateur configure ses préférences, sur son Space principal. Aucun contrôle à l’émission ni à la livraison. Le webhook générique intégré est le premier canal Core à en porter une (`NOTIFICATION_CHANNEL_WEBHOOK`, réservée à Root) |
| Droit retiré | Une préférence ou une connexion déjà enregistrée reste active tant que l’utilisateur n’ouvre pas ses préférences. À l’ouverture, les canaux devenus interdits sont supprimés en base |

## Frontières avec l’existant

### Ce qu’il ne faut pas recréer

| Mécanisme existant | Rôle actuel | Décision |
| --- | --- | --- |
| [`automation_events`](../../IA/CurrentWorks/AUTOMATION.md) et `AutomationEventBuffer` | Outbox des déclencheurs d’automatisation, drainée après le commit | Ne pas l’utiliser comme journal métier. Aucun pont : les workflows appellent l’émetteur |
| `AutomationNotificationSender` | Alertes d’échec et de scénario, canaux par Space, envoi synchrone | Le conserver pour l’exploitation ; ne pas migrer ses configurations |
| [`mail_logs`](../../MAIL.md) et `MailHelper` | Envoi SMTP, modèles, habillage, journal des tentatives | Réutiliser pour le canal email |
| [File de jobs](../../JOBS.md) | Exécution différée, priorité, worker unique | Toute livraison externe passe par un job |
| [ACL et rôles](../../ROLES.md) | Permissions, rôles, droits de type et d’instance, héritage | S’appuyer dessus ; ajouter les helpers inverses |
| [Menus](../../ARCHITECTURE.md) | Types de menu et routes | Ne pas créer de type de menu « notifications » |
| [RiaView](../../CONTROLLERS.md) et Vue | Pages RIA et composants globaux | La cloche est un composant global monté par un module JS, pas une page |
| [`CryptHelper`](../../CRYPTO.md) | Chiffrement AES-GCM | Chiffrer les secrets des connexions |
| [Journaux applicatifs](../../LOGGING.md) | Diagnostic technique | Le journal d’événements est un historique métier |

### Trois historiques différents

- **Journaux applicatifs** : diagnostic, erreurs, décisions techniques.
- **`automation_events`** : déclencheurs de scénarios, avec leur statut propre.
- **`event_log`** : historique métier durable, source des notifications.

L’événement métier peut alimenter `event_log` et, si un workflow d’automatisation
le décide, appeler l’outbox d’automatisation. Il n’y a pas de synchronisation
automatique entre les deux.

## Architecture

```text
WF / service métier
      │  emit() dans la transaction
      ▼
EventEmitter
      │
      ▼
EventDispatcher
      ├── EventJournalListener        (priorité 10, critique) → event_log
      ├── NotificationFanoutListener  (priorité 20, critique) → job de fan-out
      └── écouteurs d’extensions      (priorité 50, critiques par défaut)

      [transaction métier : ligne de journal + ligne de job de fan-out]
                                      │ après commit
                                      ▼
                              Job worker existant
                                      │
                                      ▼
                              NotificationFanoutJob
                                ├── notifications
                                ├── notification_deliveries
                                └── jobs de livraison (priorité basse)
                                      │
                                      ▼
                              Job worker existant → envoi externe
```

### Émission

Un workflow appelle `EventEmitter::emit()` après ses écritures métier et avant
le commit. L’émetteur :

1. résout la définition dans le registre ;
2. résout l’audience décrite par `EventAudience` avec le plafond de
   destinataires (`plafond + 1`) ;
3. construit un objet `Event` (type, Space, acteur, données, audience, date) ;
4. passe l’événement au dispatcher ;
5. laisse les écouteurs écrire le journal et enfiler le job de fan-out.

Tous les écouteurs sont **critiques par défaut** : si l’un d’eux échoue,
l’exception remonte et la transaction métier est annulée. C’est le contrat
demandé : le journal doit produire une trace fiable, et un écouteur qui s’est
branché sur un événement est nécessaire à la bonne exécution de l’extension.

Le `EventJournalListener` et le `NotificationFanoutListener` sont critiques : la
ligne de journal et la ligne de job de fan-out sont écrites dans la même
transaction que le métier. Si cette écriture échoue, le métier échoue aussi.

Les notifications, les livraisons et les jobs de livraison sont créés **après le
commit**, par le job de fan-out. Un échec de ce job ne remonte donc pas au
métier : l’événement reste au journal, le job est visible et rejouable, et la
notification peut manquer. C’est le prix de l’asynchrone, accepté et documenté.

Une définition d’écouteur peut porter `critical: false` pour un effet
strictement accessoire. Ce n’est pas le défaut, et aucun écouteur Core ne
l’utilise.

La génération des notifications et l’envoi externe sont asynchrones : une fois
le job de fan-out enfilé, un échec du fan-out ou d’un envoi SMTP/HTTP ne remonte
pas à la transaction métier. Il est enregistré dans les journaux et dans
`notification_deliveries`, sans relance automatique de la livraison.

### Dispatcher et écouteurs

Le dispatcher est volontairement minimal :

- exécution synchrone, dans la transaction de l’appelant ;
- ordre par priorité croissante ;
- liste explicite des types écoutés, pas de joker ;
- profondeur maximale de 8 pour les événements émis par un écouteur ;
- aucune écoute asynchrone : un écouteur qui veut un effet différé enfile un
  job.

La profondeur ne compte pas le nombre d’écouteurs. Elle compte la **longueur
de la chaîne** : un écouteur qui émet un événement crée un enfant de profondeur
+1. Si A déclenche B, B déclenche C, et ainsi de suite, on s’arrête au huitième
niveau. Cela évite qu’un écouteur qui réémet le même type boucle indéfiniment.
Un enchaînement métier normal utilise rarement plus de deux ou trois niveaux.
Au-delà, l’émission enfant est refusée et `EVENT_DEPTH_EXCEEDED` est journalisé.

Contrats proposés :

```php
interface IEventProvider
{
    public function coreOnRegisterEventTypes(EventRegistry $registry): void;
}

interface IEventListenerProvider
{
    public function coreOnRegisterEventListeners(EventListenerRegistry $registry): void;
}

interface IEventListener
{
    public function handle(Event $event): void;
}
```

`EventListenerDefinition` porte : identifiant, types écoutés, classe du
listener, priorité. Le registre refuse un doublon ou un type d’événement
inconnu après l’enregistrement de toutes les définitions.

Écouteurs Core prévus :

| Écouteur | Priorité | Critique | Rôle |
| --- | --- | --- | --- |
| `EventJournalListener` | 10 | Oui | Écrit `event_log`, affecte `Event::$logId` |
| `NotificationFanoutListener` | 20 | Oui | Vérifie `notifiable`, `logId` et le plafond, puis enfile `core.notification_fanout` |
| Écouteurs d’extensions | 50 | Oui (défaut) | Déclenchent du code métier ; `critical: false` possible |

Le job `core.notification_fanout` n’est pas un écouteur : il s’exécute après le
commit et crée les notifications, les livraisons et les jobs de livraison. Ses
garanties sont décrites dans
[Traitement asynchrone](#traitement-asynchrone).

Le `NotificationFanoutListener` ne fait rien si `Event::$logId` est `null`, si
la définition n’est pas `notifiable`, si l’audience est vide ou si elle dépasse
le plafond. Une définition `notifiable = true` exige donc `log = true` ; c’est
validé à l’enregistrement. En cas de dépassement, il journalise
`NOTIFICATION_AUDIENCE_TOO_LARGE` et n’enfile pas de job.

Un événement `log = false` reste dispatché aux écouteurs d’extensions. C’est le
cas d’usage « dispatcher » demandé : les extensions peuvent réagir sans écrire
au journal. Il ne produit ni notification ni livraison.

### Pas de pont Automation

Il n’y a pas de `DomainEventSink`, pas de synchronisation automatique avec
`automation_events`, pas de règle « si ça vient de l’automatisation, on ne
notifie pas ». Les actions d’automatisation qui créent un compte, attribuent un
rôle ou publient une page appellent les mêmes workflows que l’interface. Ces
workflows émettent l’événement. Le comportement est identique.

## Déclarations d’événements

### Registre

Les définitions vivent dans le code, comme les types de jobs ou les types de
composants de page. Une table de définitions serait une duplication.

- interface `Core\ExtensionApi\V1\Event\IEventProvider` ;
- méthode `coreOnRegisterEventTypes(EventDefinitionRegistry $registry)` ;
- enregistrement pendant `onPrepareExtensions` ;
- propriétaire réel, refus des doublons ;
- validation à l’enregistrement.

### Identifiant

Format retenu :

```text
^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*){1,4}$
```

Exemples : `core.user.role.assigned`, `core.page.published`,
`catalog.entry.published`.

Le premier segment est un **namespace** déclaré par l’extension, pas
l’identifiant technique `plg_core`. L’identifiant est stable : le renommer casse
les préférences et l’historique.

### Métadonnées

| Champ | Rôle |
| --- | --- |
| `id` | Identifiant stable |
| `label` | Libellé lisible |
| `description` | Explication du déclenchement |
| `uiPreferencesGroup` | Thème d’affichage facultatif dans les préférences ; repli « Autres » ou « Technique » |
| `category` | `user` ou `technical` |
| `severity` | `info`, `warning`, `error` |
| `log` | Écriture dans `event_log` |
| `notifiable` | Autorise les notifications ; exige `log = true` |
| `notifyActor` | Inclut ou non l’acteur dans l’audience |
| `defaultChannels` | Canaux proposés par défaut, UI seulement ; non utilisé pour décider d’un envoi |
| `title` | Titre commun |
| `bodySelf` | Corps pour l’utilisateur qui a fait l’action |
| `bodyOthers` | Corps pour les autres destinataires |
| `link` | Callable facultatif qui retourne un chemin interne, ou `null` |

Pas de `payloadFields`. Les données sont un tableau PHP écrit en dur dans le
workflow. L’émetteur vérifie seulement que les données forment une map bornée
et ne contiennent pas de clé manifestement sensible.

`notifiable = true` exige `log = true`, `title`, `bodySelf` et `bodyOthers`.
Le `link` reste facultatif : une notification sans destination stable est
valide. Une définition incomplète pour les textes ou le journal échoue au
démarrage.

`log` vaut `true` par défaut. `notifiable` vaut `false` par défaut.
`notifyActor` vaut `true` par défaut : l’utilisateur doit retrouver la trace de
ses propres actions dans l’interface.

### Textes self / others

Le titre est commun. Le corps dépend du destinataire :

```php
bodySelf:   'Vous avez attribué le rôle {role.name} à {user.name}.'
bodyOthers: '{actor.name} a attribué le rôle {role.name} à {user.name}.'
```

Le rendu est fait par le **job de fan-out**, avec les valeurs de
`event_log.data`. Toutes les variables utilisées par les textes doivent donc
être présentes dans la charge utile de l’émission : le job ne fait pas de
lecture métier pour compléter un nom. Les variables manquantes deviennent une
chaîne vide ; il n’y a pas de validation de schéma. La notification stocke le
corps déjà rendu.

Une définition modifiée entre l’émission et le job applique le nouveau texte :
le délai du fan-out est de quelques secondes ou minutes, ce risque est accepté.

### Lien

Le lien est calculé par un callable de la définition, au moment de l’émission,
quand le routeur est disponible :

```php
link: fn (Event $event): ?string => $this->url(
    'core_user_edit',
    ['id' => $event->data['user']['id']],
)
```

Le résultat est un chemin relatif validé, transporté dans le payload du job de
fan-out, puis copié dans `notifications.url_path`. Il ne doit contenir ni
schéma, ni hôte, ni `//`, ni antislash, ni caractère de contrôle.

Ce calcul ne peut pas être fait dans le job : l’Application d’un job est
initialisée sans routes. Le chemin est donc figé à l’émission et transporté par
le payload, jamais recalculé à l’exécution.

## Journal d’événements

### Contenu

Une ligne `event_log` décrit une occurrence :

- Space réel ;
- type d’événement ;
- acteur et type d’acteur ;
- objet concerné, facultatif ;
- charge utile JSON ;
- date UTC.

La charge utile contient des références et des libellés courts. Elle ne doit
pas contenir de mot de passe, jeton, cookie, corps d’email, réponse distante,
objet PHP ou structure récursive. Une garde applicative borne la taille et la
profondeur.

### Table `event_log`

```sql
CREATE TABLE `event_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `space_id` bigint unsigned NOT NULL,
  `event_type` varchar(100) NOT NULL,
  `category` varchar(16) NOT NULL DEFAULT 'user',
  `severity` varchar(16) NOT NULL DEFAULT 'info',
  `actor_id` bigint unsigned NULL DEFAULT NULL,
  `actor_type` varchar(16) NOT NULL DEFAULT 'user',
  `subject_type` varchar(100) NULL DEFAULT NULL,
  `subject_id` bigint unsigned NULL DEFAULT NULL,
  `data` json NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),

  PRIMARY KEY (`id`),
  KEY `idx_event_log_space_created` (`space_id`, `created_at`),
  KEY `idx_event_log_space_type_created` (`space_id`, `event_type`, `created_at`),
  KEY `idx_event_log_actor_created` (`actor_id`, `created_at`),
  KEY `idx_event_log_created` (`created_at`),

  CONSTRAINT `fk_event_log_space` FOREIGN KEY (`space_id`)
    REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_event_log_actor` FOREIGN KEY (`actor_id`)
    REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Pas de `dedup_key`, pas de clé unique d’occurrence. Un double appel de workflow
produit deux événements ; c’est accepté.

## Notifications

### Une notification par destinataire

Une occurrence peut produire plusieurs notifications, une par destinataire.
Les lignes sont créées par le job de fan-out, après le commit du métier.
La notification porte :

- `event_id` (facultatif après purge du journal) ;
- `user_id`, `space_id` ;
- type, catégorie, sévérité ;
- titre, corps rendu, chemin interne ;
- `seen_date`, `handled_date` ;
- date de création, qui est celle du fan-out. L’heure de l’événement reste
  disponible dans `event_log.created_at` tant que la ligne de journal existe.

### Nommage des états

La spec utilisait `view_date` / `done_date`. Noms retenus :

- **`seen_date`** : la notification a été affichée dans le panneau. `NULL` =
  pas encore vue.
- **`handled_date`** : l’utilisateur a cliqué sur la notification ou a utilisé
  « tout marquer comme traité ». `NULL` = pas encore traitée.

`handled_date` est plus précis que `done_date` : la notification n’est pas une
tâche « terminée », elle est prise en compte.

### Table `notifications`

```sql
CREATE TABLE `notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_id` bigint unsigned NULL DEFAULT NULL,
  `user_id` bigint unsigned NOT NULL,
  `space_id` bigint unsigned NOT NULL,
  `event_type` varchar(100) NOT NULL,
  `category` varchar(16) NOT NULL DEFAULT 'user',
  `severity` varchar(16) NOT NULL DEFAULT 'info',
  `title` varchar(255) NOT NULL,
  `body` text NULL,
  `url_path` varchar(500) NULL,
  `ui` tinyint(1) NOT NULL DEFAULT 1,
  `seen_date` datetime NULL DEFAULT NULL,
  `handled_date` datetime NULL DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),

  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_notifications_event_user` (`event_id`, `user_id`),
  KEY `idx_notifications_user_created` (`user_id`, `ui`, `created_at`, `id`),
  KEY `idx_notifications_user_unseen` (`user_id`, `ui`, `seen_date`),
  KEY `idx_notifications_user_unhandled` (`user_id`, `ui`, `handled_date`, `id`),
  KEY `idx_notifications_space_created` (`space_id`, `created_at`),
  KEY `idx_notifications_created` (`created_at`),

  CONSTRAINT `fk_notifications_event` FOREIGN KEY (`event_id`)
    REFERENCES `event_log` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_notifications_space` FOREIGN KEY (`space_id`)
    REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Notes :

- `UNIQUE (event_id, user_id)` évite les doublons quand plusieurs règles
  d’audience se recoupent. Il sert aussi de filet en cas de rejeu technique du
  job de fan-out, sans être un mécanisme de rejeu métier.
- `event_id` passe à `NULL` lors de la purge du journal : la notification garde
  son contenu.
- `space_id` est dénormalisé pour la purge par Space et les filtres
  d’administration.
- Le corps est du texte, jamais du HTML brut.
- `ui` vaut `1` par défaut. Une préférence UI par événement peut le passer à
  `0` : la ligne reste en base pour les livraisons externes, mais la liste, le
  badge et les marquages de la boîte l’ignorent. La colonne est ajoutée par
  `Mig_1_1_17`, qui adapte aussi les trois index de boîte pour filtrer
  `user_id` puis `ui` avant la date ou l’état.

### Affichage et actions

- Seules les notifications `ui = 1` apparaissent dans la boîte : liste,
  compteurs et marquages filtrent cette colonne.
- À l’ouverture du panneau, les notifications affichées passent à
  `seen_date = now()`.
- Un clic sur une notification, ou le bouton « Tout marquer comme traité »,
  renseigne `handled_date`. `seen_date` est renseigné aussi si nécessaire.
- Le badge de la cloche compte les `seen_date IS NULL AND ui = 1`.
- Chaque ligne non lue (`handled_date IS NULL`) porte une puce pleine, un fond
  neutre très léger et un titre gras ; le clic ou le bouton retire la puce.
- Un compteur séparé des `handled_date IS NULL` reste possible ; il ne doit pas
  être confondu avec le badge.
- Les boutons sont nommés « Tout marquer comme traité », pas « Tout marquer
  comme lu », puisque l’action renseigne `handled_date`.

## Livraisons

### Table `notification_deliveries`

C’est le journal des envois externes. La spec l’appelait
`notifications_channels` ; le nom est ambigu, car il mélange configuration et
historique. Le schéma sépare les deux.

```sql
CREATE TABLE `notification_deliveries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `notification_id` bigint unsigned NOT NULL,
  `space_id` bigint unsigned NOT NULL,
  `channel` varchar(32) NOT NULL,
  `channel_id` bigint unsigned NOT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'pending',
  `attempts` smallint unsigned NOT NULL DEFAULT 0,
  `job_id` bigint unsigned NULL DEFAULT NULL,
  `data` json NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `sent_at` datetime NULL DEFAULT NULL,
  `finished_at` datetime NULL DEFAULT NULL,

  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_deliveries_notification_channel`
    (`notification_id`, `channel`, `channel_id`),
  KEY `idx_deliveries_status_created` (`status`, `created_at`),
  KEY `idx_deliveries_channel_status` (`channel`, `status`, `created_at`),
  KEY `idx_deliveries_space_created` (`space_id`, `created_at`),
  KEY `idx_deliveries_job` (`job_id`),

  CONSTRAINT `fk_deliveries_notification` FOREIGN KEY (`notification_id`)
    REFERENCES `notifications` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_deliveries_space` FOREIGN KEY (`space_id`)
    REFERENCES `spaces` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_deliveries_job` FOREIGN KEY (`job_id`)
    REFERENCES `jobs` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Notes :

- `channel_id` référence la ligne de `user_notification_channels` utilisée :
  `2` pour le canal email global, un identifiant supérieur ou égal à 1000 pour
  une connexion personnelle. Il n’y a pas de clé étrangère : une livraison est
  un historique, elle doit survivre à la suppression de la connexion.
- `space_id` est dénormalisé pour la purge et le monitoring par Space.
- `attempts` est conservée pour le diagnostic. Aucun système de rejeu ne
  l’utilise.
- `data` contient un code, un `http_status`, un identifiant de message ou
  `mail_log_id`. Jamais de secret, de webhook, de corps de réponse ou d’adresse
  complète.
- Statuts : `pending`, `processing`, `sent`, `failed`, `skipped`.

### Pas de relance des livraisons

Décision actée : un échec est un échec. Il n’y a :

- ni bouton « Relancer » dans l’administration ;
- ni ré-enfilement automatique d’une livraison échouée ;
- ni nouvelle tentative métier après un échec.

Le job de livraison est déclaré avec **un seul essai**
(`JOB_MAX_ATTEMPTS = 1`). La colonne `attempts` et le statut `failed` restent
pour le diagnostic.

Cette règle concerne les livraisons. Le job de fan-out est distinct : il a deux
tentatives techniques et ne rejoue pas le métier (voir
[Traitement asynchrone](#traitement-asynchrone)).

La file de jobs peut néanmoins rejouer un job après un crash de worker, car
elle livre au moins une fois. Le handler doit donc rester idempotent : une
livraison déjà `sent` ne renvoie pas.

## Connexions utilisateur

### Table `user_notification_channels`

```sql
CREATE TABLE `user_notification_channels` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NULL DEFAULT NULL,
  `provider` varchar(32) NOT NULL,
  `label` varchar(100) NOT NULL,
  `config` json NOT NULL,
  `secret` text NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `verified_at` datetime NULL DEFAULT NULL,
  `last_error_code` varchar(50) NULL DEFAULT NULL,
  `last_error_at` datetime NULL DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NULL DEFAULT NULL,

  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_user_channels_label` (`user_id`, `provider`, `label`),
  KEY `idx_user_channels_user` (`user_id`, `enabled`),

  CONSTRAINT `fk_user_channels_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Deux natures de lignes cohabitent :

- `user_id IS NULL` : canaux globaux fournis par Core, `ui` (id 1) et `email`
  (id 2). Ils sont créés par la migration, ne se suppriment pas et ne portent
  aucun secret ;
- `user_id` renseigné : connexions personnelles Telegram, Slack, Discord, ntfy
  et webhook générique.
  Leurs identifiants commencent à 1000, comme les rôles et les groupes système :
  une valeur sous cette borne désigne toujours un canal fourni par Core.

Le secret est chiffré avec `CryptHelper`, usage stable
`notification:channel:v1`. L’API ne renvoie jamais ce champ. Les colonnes de
diagnostic (`verified_at`, `last_error_code`) ne sont mises à jour que sur les
connexions personnelles ; le canal email global reste commun à tous les comptes.

### Email : un canal global

L'email est un canal intégré, disponible pour tous les comptes, sans connexion
à créer. La ligne globale (id 2) ne porte ni secret ni adresse : le message est
toujours envoyé à l'adresse du compte destinataire. Modifier cette adresse
depuis les préférences demanderait une validation d'adresse et n'est pas livré :
l'utilisateur règle seulement l'activation par événement.

Aucun email n'est envoyé par défaut : comme tout canal externe, l'email reste
désactivé tant que l'utilisateur ne l'a pas activé pour un type d'événement.
Le réglage `send_email` du compte n'intervient pas ici : la notification est un
message transactionnel lié à une action, et l'opt-in est porté par la préférence
du canal email.

Le rendu utilise le modèle `plg_core__notification`, personnalisable par Space
et par langue. Le sujet est mono-ligne, la charge utile est réutilisée pour le
titre et le corps, et le lien interne est converti en URL absolue du Space.
Quand `mailonline` ou `mail_online` est désactivé, la livraison est marquée
`skipped` avec le code `smtp_disabled`, jamais `failed`.

### Telegram : deux modes

Le mode est porté par `config.auth_mode` :

| Mode | Contenu |
| --- | --- |
| `site` | Bot configuré au niveau de l’installation ou du Space racine. La connexion utilisateur ne porte que `chat_id` |
| `user` | L’utilisateur fournit son propre jeton de bot, chiffré dans `secret`, et son `chat_id` |

Le mode `site` est le mode recommandé. Le jeton du bot de site est un réglage
d’installation stocké **chiffré** dans la configuration de `plg_core` du Space
racine (Space 1), sous un champ du type `notification_telegram_bot_token`. Il
est lu par le service de notification quel que soit le Space de l’événement.
Les autres Spaces ne peuvent ni le lire ni le modifier ; le champ n’est rendu
que dans la configuration du Space racine, masqué, et n’est jamais renvoyé par
l’API.

Le chiffrement utilise `CryptHelper` avec un usage stable, par exemple
`notification:telegram:site:v1`. Un changement de `Configuration.secret` rend
le jeton illisible : le canal passe alors en erreur `secret_invalid` et
l’administrateur doit le ressaisir.

Le mode `user` reste possible pour les installations qui le souhaitent :
l’utilisateur fournit son propre jeton de bot, chiffré dans `secret`, et son
`chat_id`. Il ne doit jamais être stocké dans la configuration du site.

Si un jour plusieurs bots par Space sont nécessaires, il faudra introduire une
table de fournisseurs par Space ; ce n’est pas le modèle retenu aujourd’hui.

### Slack et Discord

Le webhook entrant est un secret personnel : il reste dans `secret`. Les URL
sont limitées aux hôtes officiels, sans redirection, avec timeout et taille de
réponse bornée.

## Préférences

### Table `notification_preferences`

```sql
CREATE TABLE `notification_preferences` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `event_type` varchar(100) NOT NULL,
  `channel` varchar(32) NOT NULL,
  `channel_id` bigint unsigned NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `include_self` tinyint(1) NOT NULL DEFAULT 0,
  `include_others` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NULL DEFAULT NULL,

  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_notification_preferences`
    (`user_id`, `event_type`, `channel`, `channel_id`),
  KEY `idx_notification_preferences_event` (`event_type`, `channel`),
  KEY `idx_notification_preferences_channel` (`channel_id`),

  CONSTRAINT `fk_notification_preferences_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_notification_preferences_channel` FOREIGN KEY (`channel_id`)
    REFERENCES `user_notification_channels` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Sémantique :

- aucune ligne : canal **désactivé** pour cet événement. C’est l’opt-in de
  l’email comme des canaux externes ; l’utilisateur active explicitement les
  événements qu’il veut recevoir ;
- `enabled = 0` : canal désactivé pour cet événement ;
- `include_self` : recevoir les notifications de ses propres actions ;
- `include_others` : recevoir les notifications des actions des autres ;
  quand le canal est activé, `include_self = 0` et `include_others = 1` sont
  les valeurs par défaut ;
- UI : active par défaut, pour les actions du compte comme pour celles des
  autres ; une préférence par événement peut la désactiver ou restreindre le
  choix à l’un des deux cas ;
- `channel_id` référence la ligne de canal : `2` pour l’email global, une
  connexion personnelle sinon. La clé étrangère et la clé unique restent
  valides pour les deux ;
- deux connexions du même fournisseur, par exemple deux webhooks Discord,
  portent deux lignes distinctes et peuvent être réglées différemment ;
- la suppression d’une connexion supprime ses préférences par cascade ; les
  lignes du canal email global restent.

### Permission du canal et purge à l’ouverture

Un canal peut déclarer une permission (voir
[Extensibilité des canaux](#extensibilité-des-canaux)). Elle limite l’usage du
canal à certains comptes.

Règles :

- la permission est vérifiée au moment où l’utilisateur **configure** ses
  préférences, avec son **Space principal** (`users.space_id`) ;
- elle n’est pas vérifiée à l’émission de l’événement ni à la livraison : un
  réglage déjà enregistré continue de fonctionner si le droit est retiré ;
- à l’ouverture des préférences, chaque canal auquel l’utilisateur n’a plus
  droit est **supprimé en base** : lignes `notification_preferences` du canal et
  connexions `user_notification_channels` du fournisseur. C’est un nettoyage de
  sécurité, pas un simple masquage ;
- la suppression fait partie du chargement des préférences : si elle échoue, la
  requête échoue plutôt que d’afficher un canal qui devrait avoir disparu ;
- le code journalise `NOTIFICATION_CHANNEL_PURGED` avec l’identifiant du compte,
  le canal et le nombre de lignes supprimées, jamais le secret ;
- une tentative d’enregistrement d’une préférence ou d’une connexion sur un
  canal interdit est refusée avec `NOTIFICATION_CHANNEL_FORBIDDEN`.

Les canaux intégrés `ui`, `email`, Telegram, Slack, Discord et ntfy ont
`permission = null` : tout le monde peut les utiliser. `ui` n’est pas réglable,
car la boîte de réception est toujours alimentée. `email` et les canaux
externes sont réglables, sans restriction de permission, sauf le webhook
générique qui exige `NOTIFICATION_CHANNEL_WEBHOOK`.

Une permission déclarée n’est pas vérifiée contre le catalogue ACL à
l’enregistrement du canal. Une faute de frappe rend simplement le canal
inutilisable pour tous les comptes ; c’est assumé et documenté dans le guide.

Pas de table `notification_settings`, pas d’interrupteur global, pas de données
dans `users.params` pour l’instant.

## Résolution des destinataires

Le workflow **décrit** l’audience, il ne la calcule pas. `EventEmitter::emit()`
reçoit une `EventAudience` : permission globale + Space, permission sur objet,
rôle global, rôle sur objet, ou — cas marginal — une liste directe
d’identifiants. L’émetteur résout la liste avec `AclUserResolver` et le plafond
de destinataires, puis l’événement porte cette liste. Le job de fan-out la
filtre ensuite (comptes bloqués, comptes de service, acteur selon
`notifyActor`, préférences).

La résolution reste donc **synchrone**, dans la transaction métier : le job ne
recalcule jamais les droits. Si l’audience est coûteuse, c’est cette étape qui
coûte, pas la création des notifications. Le resolver est borné (voir plus bas)
pour que cette étape ne puisse pas durer indéfiniment.

Une liste directe reste acceptée telle quelle : on fait confiance aux
workflows et extensions, qui sont du code de l’installation. Elle doit rester
marginale ; dans la quasi-totalité des cas, l’émetteur désigne un droit et un
Space.

La définition d’événement ne porte donc aucune règle d’audience. Ce choix garde
les workflows explicites et évite un second langage de sélection dans les
définitions.

### Méthodes

| `EventAudience` | Signification |
| --- | --- |
| `users([…])` | Liste directe, marginale, sans lecture SQL |
| `globalPermission($permission, $spaceId)` | Droit effectif sur ce Space ou un ancêtre |
| `permissionOnObject(…, $objectId, $spaceId)` | Droit effectif : global, type d’objet ou instance |
| `globalRole($roleId, $spaceId)` | Rôle effectif sur ce Space ou un ancêtre |
| `roleOnObject(…, $objectId, $spaceId)` | Rôle effectif sur le type ou l’instance |

L’audience est toujours le **droit effectif**. Pas de mode « exact ».

### Borne d’énumération

L’énumération finale des utilisateurs est **toujours bornée**. Les quatre
méthodes du resolver exigent un paramètre `int $limit` : aucun appelant ne peut
demander une liste non bornée.

- Les requêtes intermédiaires (rôles, `acl_map`, groupes) ne sont **pas**
  tronquées : les limiter fausserait l’audience en oubliant des bénéficiaires.
- Seule l’énumération finale des comptes porte un `LIMIT` ; la CTE calcule la
  fermeture des groupes sans être tronquée.
- `EventEmitter` passe `notification_max_recipients + 1`. Si le résultat
  dépasse le plafond, le dépassement est journalisé avec
  `NOTIFICATION_AUDIENCE_TOO_LARGE` et aucun job de fan-out n’est enfilé.
- Une audience tronquée n’est jamais notifiée : soit tous les destinataires
  sont notifiés, soit aucun. C’est la règle « jamais de troncature silencieuse ».

Le resolver ne journalise pas et ne connaît pas le plafond de notification : il
applique le `limit` reçu et retourne au plus cette quantité. C’est l’appelant
qui interprète la borne.

Une liste d’IDs fournie par l’émetteur est acceptée telle quelle : on fait
confiance aux workflows et extensions, qui sont du code de l’installation. On
ne l’intersecte pas avec `MEMBER`. Un ROOT d’un Space parent doit pouvoir
recevoir la notification. Les comptes bloqués et les comptes de service sont
tout de même écartés.

### Helpers inverses

Il n’existe pas de méthode `AclHelper` pour énumérer les utilisateurs.
`getSpacesHavingGlobalPermission()` raisonne sur la session, pas sur tous les
comptes. Le helper dédié `Core\Helper\Acl\AclUserResolver` fournit :

- `usersWithGlobalPermission(string $permission, int $spaceId, int $limit): array`
- `usersWithPermissionOnObject(string $permission, string $extension, string $object, int $objectId, int $spaceId, int $limit): array`
- `usersWithGlobalRole(int $roleId, int $spaceId, int $limit): array`
- `usersWithRoleOnObject(int $roleId, string $extension, string $object, int $objectId, int $spaceId, int $limit): array`

### Algorithme SQL

L’objectif est d’éviter une boucle « un utilisateur = un contrôle ACL », et de
ne jamais faire une requête par groupe. Chaque compte possède un groupe
personnel (type 1) : un rôle attribué précisément à 3 000 comptes désigne
3 000 groupes.

La résolution tient donc en une requête, avec une CTE récursive :

1. **Espaces** : `SpaceHelper::getSpaceIdsWithParents` fournit le Space et ses
   ancêtres.
2. **Rôles** : pour une permission, les `role_id` viennent d’`acl_permissions`
   (`extension`, `name`) ; pour un rôle, partir de son ID.
3. **Groupes et comptes** : la CTE part des affectations utiles (`role_id`,
   `space_id`, et le périmètre d’objet), descend l’arbre des groupes par
   `user_groups.parent_id`, puis joint `user_groups_map` et `users`. Le `LIMIT`
   ne porte que sur cette jointure finale ; les comptes bloqués et de service
   sont écartés et les identifiants dédupliqués.

```sql
WITH RECURSIVE beneficiaries AS (
    SELECT DISTINCT group_id FROM acl_map
    WHERE role_id IN (…) AND space_id IN (…) AND (…)
    UNION DISTINCT
    SELECT child.id FROM user_groups child FORCE INDEX (idx_user_groups_parent1)
    INNER JOIN beneficiaries parent ON child.parent_id = parent.group_id
)
SELECT STRAIGHT_JOIN DISTINCT gm.user_id
FROM beneficiaries
INNER JOIN user_groups_map gm ON gm.group_id = beneficiaries.group_id
INNER JOIN users u ON u.id = gm.user_id
WHERE u.blocked = 0 AND u.type <> 'service'
ORDER BY gm.user_id
LIMIT …
```

Les `IN` sur les rôles et les Spaces sont découpés par 1 000 identifiants par
sécurité ; le nombre de groupes n’influe pas sur le nombre de requêtes.
`STRAIGHT_JOIN` fixe l’ordre affectations → groupes → comptes : sans lui,
l’optimiseur peut partir d’un scan de `users` et perdre le `LIMIT`. La descente
force `idx_user_groups_parent1` ; `EXPLAIN` confirme la graine sur `acl_map`,
la jointure sur `user_groups_map (group_id, user_id)` puis les comptes par clé
primaire. Le job
de fan-out réapplique les filtres de compte à l’exécution, puis applique
l’acteur selon `notifyActor` et les préférences.

Points d’optimisation restants :

- cacher l’ancêtre de Space est déjà assuré par `SpaceHelper` ;
- cacher le résultat par `(méthode, paramètres, spaceId)` n’est pas fait : une
  audience doit refléter l’état de la transaction courante ;
- ne jamais charger tous les utilisateurs pour tester leurs droits un par un.

### Index à examiner

`acl_map` possède déjà onze index. Il ne faut pas en ajouter sans `EXPLAIN`.

| Requête | Index existant |
| --- | --- |
| Permission globale | `acl_map.idx_acl_map4 (space_id, acl_object_id, role_id, group_id)` |
| Permission sur type ou instance | `acl_map.idx_acl_map3 (space_id, acl_object_id, object_id, role_id, group_id)` |
| Rôle + Space | `acl_map.idx_acl_map1 (space_id, role_id, group_id, acl_object_id, object_id)` |
| Permission → rôle | `acl_permissions.idx_acl_permissions1 (extension, name)` |
| Descente des groupes | `user_groups.idx_user_groups_parent1 (parent_id, type, name)` |
| Appartenance | `user_groups_map` unique `(group_id, user_id)` |

La requête récursive est en place et son `EXPLAIN` a été vérifié : la graine
part de `acl_map` par un index de rôle, la descente force
`idx_user_groups_parent1`, la jointure finale utilise l’index du groupe puis la
clé primaire de `users`. Aucun index supplémentaire n’a été ajouté. Les
candidats ci-dessous restent des pistes à mesurer sur une base volumineuse,
uniquement si un scan ou un tri coûteux apparaît :

- `acl_map (role_id, space_id, acl_object_id, object_id, group_id)` pour le
  chemin inverse permission → rôle → affectation ;
- `acl_permissions (role_id, extension, name)` pour le chemin rôle →
  permissions ;
- un index de couverture sur `user_groups_map (group_id, user_id)` s’il n’est
  pas déjà optimal (l’unique actuel le couvre).

Si l’arbre des groupes devient un goulot d’étranglement, la solution scalable
est une table de fermeture `user_group_ancestors`. Ce n’est pas nécessaire au
premier lot : la CTE évite déjà une requête par groupe.

### Plafond

`ConfigurationBase` porte le défaut, surchargeable dans `configuration.php` :

```php
public int $notification_max_recipients = 2000;
```

Si l’audience dépasse le plafond :

- l’événement est écrit au journal (le listener de journal est critique) ;
- le `NotificationFanoutListener` n’enfile **aucun** job de fan-out ;
- un log technique `NOTIFICATION_AUDIENCE_TOO_LARGE` est écrit ;
- aucun destinataire n’est tronqué silencieusement.

`EventEmitter` appelle le resolver avec `notification_max_recipients + 1` et
ramène une valeur inférieure à 1 à 1 : dès que la borne est atteinte, la
résolution s’arrête et le listener sait que l’audience est trop grande. Le job
de fan-out vérifie aussi le nombre d’identifiants de son payload, par défense,
avant de créer la moindre ligne.

## Indexation

### Boîte de réception

Requêtes principales :

1. liste des lignes affichées (`ui = 1`) par utilisateur, triée par date ;
2. non-vues (`ui = 1 AND seen_date IS NULL`) ;
3. compteur de non-vues ;
4. non-traitées (`ui = 1 AND handled_date IS NULL`) ;
5. marquage groupé ;
6. purge par Space et par date.

Index :

| Index | Usage |
| --- | --- |
| `(user_id, ui, created_at, id)` | liste et pagination keyset |
| `(user_id, ui, seen_date)` | non-vues, compteur, marquage |
| `(user_id, ui, handled_date, id)` | non-traitées, marquage groupé |
| `(space_id, created_at)` | purge et administration |
| `(created_at)` | purge globale éventuelle |

`ui` est placé juste après `user_id` : toutes les lectures filtrent le compte
et l’affichage. L’index de liste garde `id` après `created_at` pour parcourir le
même ordre que le tri de pagination. Celui des non-traitées garde `id` pour que
le marquage groupé `ORDER BY id LIMIT` reste dans l’index.

`seen_date IS NULL` et `handled_date IS NULL` sont des intervalles d’index
utilisables. Le compteur peut être index-only. Pas d’index sur `title` ou
`body`.

Pagination par keyset :

```sql
WHERE user_id = ?
  AND ui = 1
  AND (created_at < ? OR (created_at = ? AND id < ?))
ORDER BY created_at DESC, id DESC
LIMIT 20
```

### Journal

| Index | Usage |
| --- | --- |
| `(space_id, created_at)` | liste d’un Space |
| `(space_id, event_type, created_at)` | filtre type + date |
| `(actor_id, created_at)` | activité d’un compte |
| `(created_at)` | purge |

Pas d’index sur `data`. Pas d’index sur `subject_type`/`subject_id` au premier
lot.

### Livraisons

| Index | Usage |
| --- | --- |
| unique `(notification_id, channel, channel_id)` | lookup et idempotence |
| `(status, created_at)` | diagnostic |
| `(channel, status, created_at)` | monitoring par canal |
| `(space_id, created_at)` | purge et administration |
| `(job_id)` | clé étrangère |

Pas d’index sur `data`.

## Traitement asynchrone

Deux types de jobs, deux garanties distinctes :

| Job | Producteur | Priorité | Essais | Échec |
| --- | --- | --- | --- | --- |
| `core.notification_fanout` | `NotificationFanoutListener`, dans la transaction métier | normale | 2 | journalisé, visible dans Jobs, relançable manuellement |
| `core.notification_delivery` | job de fan-out | basse | 1 | terminal, aucun rejeu |

### Job de fan-out

```php
final class NotificationFanoutJobHandler extends BaseJobHandler
{
    public const JOB_TYPE = 'core.notification_fanout';
    public const JOB_LABEL = 'Génération des notifications d’un événement';
    public const JOB_MIN_TIME = 2;
    public const JOB_MAX_ATTEMPTS = 2;
    public const JOB_PRIORITY = JobType::PRIORITY_NORMAL;
}
```

La priorité normale place le fan-out avant les livraisons, sans bloquer les
traitements urgents. Les deux tentatives couvrent une erreur technique
transitoire ; le handler est idempotent, donc un rejeu ne crée pas de doublon.

Payload, références seulement :

```json
{
  "event_id": 123,
  "space_id": 4,
  "event_type": "core.user.role.assigned",
  "url_path": "/administrator/users/12",
  "recipient_user_ids": [5, 8, 12]
}
```

- `event_id` désigne la ligne `event_log` à relire.
- `url_path` est le lien figé à l’émission : un job n’a pas de routes.
- `recipient_user_ids` est l’audience déjà résolue, dédupliquée et bornée par le
  plafond.
- Le payload ne contient ni texte rendu, ni secret, ni donnée métier complète.
  Le handler relit l’événement et la définition.
- Un payload qui dépasse le plafond est refusé avant toute écriture.

Déroulé :

1. Valider le payload : types, identifiants positifs, nombre d’identifiants
   inférieur ou égal au plafond.
2. Charger `event_log` ; si la ligne est absente, échouer avec
   `NOTIFICATION_EVENT_UNAVAILABLE`.
3. Résoudre la définition ; si elle est absente ou `notifiable = false`,
   échouer avec `NOTIFICATION_DEFINITION_UNAVAILABLE`.
4. Reconstruire un `Event` avec les données, l’acteur, l’objet, l’audience, le
   chemin et la date du journal.
5. Retirer l’acteur si `notifyActor = false`.
6. Charger les comptes par lots, écarter les comptes bloqués, de service et
   supprimés.
7. Charger les préférences par lots pour le type d’événement.
8. Rendre le titre et les deux corps avec `event_log.data`, puis choisir le
   corps self ou others selon le destinataire.
9. Dans une transaction ouverte par le handler :
   - insérer les `notifications` de façon idempotente ;
   - créer les `notification_deliveries` et enfiler les jobs de livraison ;
   - travailler par lots de 500 pour borner la transaction et la durée du tick.
10. Valider la transaction et retourner un `JobResult` avec les compteurs.

Le worker ne fournit pas de transaction au handler : le handler ouvre la sienne
et la referme avant de retourner. Une exception au milieu du lot annule toutes
les écritures du fan-out.

Idempotence : la file livre au moins une fois. Le handler doit être rejouable :
contraintes uniques `(event_id, user_id)` et
`(notification_id, channel, channel_id)`, insertions idempotentes, clé de
déduplication des jobs de livraison. Un rejeu ne crée ni doublon ni seconde
livraison.

Échec : après la seconde tentative, le job passe en `failed` et reste visible
dans Jobs. L’événement et son journal restent ; le métier n’est pas annulé. Un
rejeu manuel depuis Jobs est possible, ce n’est pas un rejeu métier.

Le fan-out ne relit pas les droits ACL : l’audience est celle résolue à
l’émission.

### Job de livraison

```php
final class NotificationDeliveryJobHandler extends BaseJobHandler
{
    public const JOB_TYPE = 'core.notification_delivery';
    public const JOB_LABEL = 'Livraison d’une notification';
    public const JOB_MIN_TIME = 2;
    public const JOB_MAX_ATTEMPTS = 1;
    public const JOB_PRIORITY = JobType::PRIORITY_LOW;
}
```

La priorité basse place les emails de notification derrière les traitements
plus urgents. L’enfilement peut aussi passer `priority` dans les options de
`JobRequest`, mais la constante du handler est la valeur par défaut du type.

La charge utile ne contient que `delivery_id`. Le handler recharge la
livraison, la notification, l’utilisateur et la connexion.

### Déroulé de la livraison

1. Charger la livraison ; si elle est déjà `sent`, retourner un succès.
2. Vérifier la notification, l’utilisateur, la préférence et la connexion.
3. Réclamer la livraison (`pending` → `processing`).
4. Envoyer :
   - email : `MailHelper::sendTemplate('plg_core__notification', ...)` avec
     `jobId` et `userId` pour `mail_logs` ;
   - Telegram, Slack, Discord : transport Core, timeout, pas de redirection.
5. Marquer `sent`, `skipped` ou `failed`.
6. Un échec est terminal : pas de nouvelle tentative.

Le handler reste idempotent pour le rejeu accidentel de la file après un crash.

### Enfilement

Le job de fan-out est enfilé par le `NotificationFanoutListener` dans la
transaction métier, avec la clé `notification_fanout:<event_id>`. Un échec
d’enfilement est critique : la transaction métier est annulée, comme pour le
journal.

Le job de livraison est enfilé par le job de fan-out. Si cet enfilement échoue,
la livraison est marquée `failed` avec `enqueue_failed` ; la notification reste.
Le job de fan-out peut terminer en succès en signalant le nombre d’échecs
d’enfilement.

### Débit

Le worker est unique. Un envoi SMTP réel prend souvent 1 à 3 secondes, donc
environ 10 à 20 emails par minute. Le fan-out précède les livraisons et ne
bloque pas les traitements urgents, mais ne résout pas le débit.

Conséquences :

- pas d’email par défaut pour les événements informatifs ;
- plafond de 2 000 destinataires ;
- pas de promesse d’envoi immédiat ;
- un fan-out de plusieurs centaines de destinataires peut durer plusieurs
  secondes : le CRON (30 s) est le chemin normal, le déclencheur trafic (5 s) est
  un secours ;
- surveillance de la file dans l’onglet Jobs.

## Interface

### Cloche et panneau

Pas de page dédiée, pas de type de menu. La cloche est un composant public du
registre `data-page-vue`, monté hors de toute racine Vue de page.

Fonctionnement livré :

- la template affiche un emplacement `core/notification-bell` si l’option est
  active et si l’utilisateur est connecté ;
- `main.js` enregistre le composant dans le registre public, avec le contexte
  applicatif, le CSRF et le store de notifications ;
- la cloche affiche un badge de non-vues (`seen_date IS NULL`) ;
- le panneau affiche toutes les notifications de l’utilisateur, tous Spaces
  confondus, avec un badge indiquant le Space de chaque ligne ;
- chaque ligne non lue (`handled_date IS NULL`) porte une puce pleine, un fond
  neutre très léger et un titre gras ; le clic ou « Tout marquer comme traité »
  retire la puce ;
- à l’ouverture, les notifications affichées passent à `seen_date` ;
- le bouton occupe la hauteur du header et reprend `--theme-menu-hover-bg` et
  `--theme-menu-hover-color` au survol ;
- sur mobile, la cloche précède le hamburger, groupés à droite, et le panneau
  se rattache au header pour prendre la largeur disponible ; sur desktop, il
  reste aligné sous la cloche et collé au header.

Les notifications sont créées par le job de fan-out : la cloche et son badge
peuvent apparaître avec le délai du worker (CRON ou déclencheur trafic). Le
journal, lui, est disponible immédiatement.

Le composant fonctionne sur les pages sans racine Vue applicative : c’est un
montage autonome, pas un composant du page component principal.

### Options de template

Options livrées dans la configuration de MainTemplate :

| Champ | Type | Défaut | Rôle |
| --- | --- | --- | --- |
| `notification_bell_enabled` | `core.switch` | `true` | Afficher la cloche |
| `notification_preferences_menu_item_id` | `catalog.core_menu_item` | `null` | Élément de menu de la page des préférences ; affiche le lien dans le panneau |
| `notification_bell_icon` | `core.icon-picker` | `fa-solid fa-bell` | Icône de la cloche |

La version du formulaire de configuration de la template est passée à 15. Les
Spaces existants reçoivent la cloche activée par défaut après la mise à jour ;
l’administrateur peut la masquer dans la configuration de la template.

### Préférences utilisateur

Nouveau composant de l’éditeur de page, distinct de « Mon compte » :

- classe `Core\PageComponents\NotificationPreferences` ;
- identifiant `core.notification-preferences` ;
- libellé « Préférences de notifications », catégorie « Compte » ;
- composant public Vue `core/notification-preferences` ;
- rendu : pour un visiteur non connecté, rien ou invitation à se connecter ;
- contenu : matrice événements × canaux, CRUD des connexions Telegram, Slack et
  Discord, colonne email globale, cases « mes actions » / « actions des autres »,
  test d’envoi. L’adresse email n’est pas modifiable dans cet écran.

Le composant est inséré dans une page par l’éditeur. Il n’est pas ajouté à
« Mon compte ».

### Administration

Pour rester simple, la consultation est une **page d’administration dédiée
« Journal »**, et non un nouvel onglet du shell Système. Le shell Système reste
réservé à ROOT et n’est pas modifié.

La page contient deux onglets :

- **Événements** : liste filtrée par Space, type, catégorie, acteur et date ;
  détail en lecture seule ; catalogue des définitions.
- **Livraisons** : liste filtrée par Space, canal, statut et date ; détail des
  erreurs ; aucune relance.

Permission : `SYS_EVENT_READ` **sur le Space concerné**. Elle couvre la
consultation du journal, le détail d’un événement et le monitoring des
livraisons de ce Space. L’héritage normal des Spaces s’applique : la permission
accordée sur un Space parent vaut pour ses descendants. L’utilisateur ne voit
que les Spaces où il possède effectivement cette permission.

Le détail ne recharge pas l’objet référencé pour un contrôle ACL
supplémentaire : `SYS_EVENT_READ` fait foi, conformément à la décision.

`SYS_EVENT_READ` est réservée à ROOT. Une migration de données l’ajoute au rôle
Root système ; elle n’est pas `RoleCrudManageable` et aucun autre rôle n’est
modifié automatiquement. C’est une permission de consultation sensible, car
elle donne accès aux charges utiles du journal.

La page est accessible depuis le menu d’administration si l’utilisateur possède
`SYS_EVENT_READ` sur au moins un Space. Aujourd’hui, la migration ne l’accorde
qu’au rôle Root : la page est donc en pratique réservée à ROOT. Les API et les
filtres sont néanmoins écrits par Space, pour rester corrects si l’attribution
évolue. Le WF vérifie la permission sur le Space demandé. Aucun onglet ROOT du
shell Système n’est exposé par cette page.

Ce lot ne change pas le schéma.

## Sécurité et vie privée

- Les notifications personnelles sont lues avec le `user_id` de la session,
  jamais avec un identifiant fourni par le client.
- Chaque mutation vérifie l’appartenance de la notification à l’utilisateur.
- Les secrets des connexions sont chiffrés et jamais sérialisés.
- Les adresses email complètes ne sont pas recopiées dans les livraisons :
  `mail_logs` les porte déjà.
- La suppression d’un utilisateur supprime ses notifications, préférences et
  connexions ; son `actor_id` devient `NULL` dans le journal.
- Le titre et le corps sont échappés dans l’UI et dans l’email.
- Le sujet d’email est mono-ligne, sans CR/LF.
- Le chemin interne est validé : pas d’URL absolue, pas de `//`, pas de
  caractère de contrôle.
- Les webhooks Slack et Discord sont limités à leurs hôtes officiels, sans
  redirection, avec timeout et taille de réponse bornée.
- Telegram utilise l’hôte fixe de l’API.
- Les routes POST utilisent le jeton CSRF existant.
- Les tests de canal et les écritures de préférences sont limités par un
  mécanisme de débit par utilisateur.
- Un type de canal réservé n’est proposé et enregistré que pour les comptes qui
  possèdent la permission sur leur Space principal.
- À l’ouverture des préférences, les préférences et connexions des canaux
  devenus interdits sont supprimées en base, avec un journal
  `NOTIFICATION_CHANNEL_PURGED` sans secret.
- Les émetteurs sont du code de confiance : on ne réintroduit pas de contrôle
  `MEMBER` sur une liste d’IDs. C’est un choix assumé, documenté.
- Le payload du job de fan-out ne contient que l’identifiant de l’événement,
  l’audience et le chemin interne : ni secret, ni texte rendu, ni donnée métier
  complète. Il n’est visible que dans l’administration des jobs, réservée à
  ROOT.
- Le job de fan-out filtre à l’exécution les comptes bloqués, de service et
  supprimés. Il ne tire aucune autorisation du payload : l’audience vient de
  l’émetteur de confiance, les préférences sont relues.
- La résolution d’audience est bornée par le `limit` obligatoire. Les ensembles
  intermédiaires ne sont jamais tronqués et une audience qui atteint la borne
  n’est pas notifiée.
- Le handler de fan-out ouvre sa propre transaction et reste idempotent : un
  rejeu technique ne crée ni doublon ni seconde livraison.

### Transport HTTP partagé

Le transport HTTP et les classes d’envoi Telegram/Slack/Discord existent
aujourd’hui dans `Automation\Notification`. Core ne doit pas en dépendre :
`plg_automation` est optionnelle. Si le handler de notification Core instancie
une classe d’Automation, alors :

- la fonctionnalité Core dépend d’une extension qui peut être désactivée ;
- un job Core peut échouer dans une installation sans Automation ;
- une évolution d’Automation peut casser les notifications Core.

La solution retenue est de déplacer dans `plg_core` :

- le transport HTTP commun ;
- les classes d’envoi Telegram, Slack et Discord ;
- l’exception d’envoi partagée ;
- le registre des canaux et le handler de livraison des notifications
  utilisateur.

Emplacement proposé : `Core/Notification/` et
`Core/Notification/Transport/`. Automation dépend de Core, jamais l’inverse.

Les **déclarations d’actions** d’automatisation (`core::notify`,
`core::sendTelegram`, `core::sendSlack`, `core::sendDiscord`, etc.) restent
dans `plg_automation`. Elles appartiennent au langage de scénarios et à son
registre d’actions. Elles peuvent continuer à utiliser
`AutomationNotificationSender` pour les alertes de scénario, et celui-ci
s’appuie désormais sur le transport Core. Les notifications utilisateur
utilisent directement les primitives Core.

Ainsi :

- `plg_automation` peut être désactivée sans casser les notifications
  utilisateur ;
- les actions d’automatisation restent déclarées là où elles ont du sens ;
- il n’y a qu’un seul transport HTTP à maintenir.

### Codes de journal

- `EVENT_LOG_WRITE_FAILED`
- `EVENT_LOG_PURGE`
- `EVENT_PAYLOAD_INVALID`
- `EVENT_LISTENER_FAILED`
- `EVENT_DEPTH_EXCEEDED`
- `NOTIFICATION_AUDIENCE_TOO_LARGE`
- `NOTIFICATION_FANOUT_ENQUEUE_FAILED`
- `NOTIFICATION_FANOUT_SKIPPED`
- `NOTIFICATION_FANOUT_DONE`
- `NOTIFICATION_FANOUT_FAILED`
- `NOTIFICATION_EVENT_UNAVAILABLE`
- `NOTIFICATION_DEFINITION_UNAVAILABLE`
- `NOTIFICATION_CHANNEL_UNAVAILABLE`
- `NOTIFICATION_CHANNEL_SECRET_INVALID`
- `NOTIFICATION_CHANNEL_FORBIDDEN`
- `NOTIFICATION_CHANNEL_PURGED`
- `NOTIFICATION_CHANNEL_PURGE_FAILED`
- `NOTIFICATION_DELIVERY_ENQUEUE_FAILED`
- `NOTIFICATION_DELIVERY_FAILED`
- `NOTIFICATION_PURGE`

Les contextes contiennent le Space, le type d’événement, le canal et un code,
jamais le contenu du message ni le secret.

## Rétention et configuration

### Configuration par Space

La rétention est configurable par Space dans la configuration de `plg_core`,
section `notifications` du formulaire `plugin.core.config` (version 3) :

| Champ | Défaut | Rôle |
| --- | --- | --- |
| `event_log_retention_days` | `0` | Jours de conservation du journal ; `0` = aucune limite |
| `notification_retention_days` | `0` | Jours de conservation des notifications ; `0` = aucune limite |
| `notification_delivery_retention_days` | `0` | Jours de conservation des livraisons ; `0` = aucune limite |

La valeur par défaut est `0` : on conserve tout. La purge ne s’exécute que si
la valeur est strictement positive.

La purge est un hook `onCronHour` du Core :

- boucle sur les Spaces ;
- lit la configuration du Space ;
- supprime par lots de 500, avec un nombre de lots borné ;
- journalise le nombre de lignes supprimées ;
- ne fait rien si la valeur vaut `0`.

Les index `(space_id, created_at)` de `event_log`, `notifications` et
`notification_deliveries` servent cette purge.

### Configuration globale

`ConfigurationBase` porte le plafond de destinataires, surchargeable dans
`configuration.php` :

```php
public int $notification_max_recipients = 2000;
```

Il est documenté dans `configuration.sample.php`. `EventEmitter::maxRecipients()`
le lit et ramène une valeur absurde à une borne basse de 1 ; la résolution est
appelée avec `plafond + 1`.

## Extensibilité des canaux

Les extensions peuvent déclarer des canaux, mais le handler de livraison reste
unique. Un canal déclare :

- identifiant stable ;
- libellé ;
- formulaire de configuration ;
- champs secrets ;
- validateur ;
- classe d’envoi ;
- longueur maximale de message ;
- **permission facultative** : `null` = tout le monde, sinon un nom complet de
  permission ACL (`extension__PERMISSION`).

Registre proposé : `NotificationChannelRegistry` et
`INotificationChannelProvider::coreOnRegisterNotificationChannels()`.

Le lot 0 fige l’identifiant, le libellé, la longueur maximale et la permission.
La classe d’envoi (`senderClass`) est obligatoire hors canaux intégrés. Un
canal d’extension déclare aussi ses `configFields` (`text`, `url`, `number`,
`select`, `secret`) et un `validator` facultatif. Les champs non secrets vont
dans `config`, les secrets dans un objet JSON chiffré dans `secret` ; le
formulaire commun les rend et `INotificationSender` reçoit la map déchiffrée.

### Permission d’un type de canal

Un type de canal peut être réservé à des comptes disposant d’une permission :

```php
new NotificationChannelDefinition(
    id: 'custom_webhook',
    label: 'Webhook métier',
    maxMessageLength: 2000,
    permission: 'plg_webhook__USE_NOTIF_WEBHOOK_CHANNEL',
);
```

Un canal intégré peut aussi porter une permission : c’est le cas du webhook
générique de Core, avec `plg_core__NOTIFICATION_CHANNEL_WEBHOOK`. Le contrôle
est le même ; la permission est simplement déclarée par Core et non par une
extension.

Règles :

- `permission = null` : le canal est utilisable par tous les comptes ;
- la permission est un nom complet du catalogue ACL, déclaré par l’extension
  qui fournit le canal ;
- elle est vérifiée **uniquement quand l’utilisateur configure** ses préférences
  ou une connexion, sur son **Space principal** (`users.space_id`), avec
  l’héritage normal des Spaces ;
- elle n’est **pas** vérifiée à l’émission de l’événement ni au moment de la
  livraison ; un réglage existant reste actif si le droit est retiré ;
- à l’ouverture des préférences, les canaux devenus interdits sont purgés de la
  base (préférences et connexions) comme décrit dans la section Préférences ;
- le registre ne vérifie pas que la permission existe dans le catalogue ACL. Une
  permission mal orthographiée rend le canal inutilisable ; c’est un choix
  assumé pour ne pas coupler le registre au catalogue des permissions.

Canaux intégrés :

| Canal | Permission | Réglable par l’utilisateur |
| --- | --- | --- |
| `ui` | `null` | Oui : actif par défaut |
| `email` | `null` | Oui : activé par événement, adresse du compte |
| `telegram` | `null` | Oui |
| `slack` | `null` | Oui |
| `discord` | `null` | Oui |
| `ntfy` | `null` | Oui : URL de topic et jeton |
| `webhook` | `plg_core__NOTIFICATION_CHANNEL_WEBHOOK` | Oui, si le compte y a droit |

Le canal `ui` est réglable et actif par défaut ; `email`, Telegram, Slack,
Discord, ntfy et le webhook générique sont désactivés par défaut. Seul le
webhook générique porte une permission. Les identifiants `ui`, `email`,
`telegram`, `slack`, `discord`, `ntfy` et `webhook` sont réservés à Core : une
extension qui les revendique est refusée au démarrage.

Côté Core, le contrôle est centralisé dans
`Core\Helper\Notification\NotificationChannelAccessHelper::isAllowedForUser()`.
Il est appelé à l’enregistrement et au chargement des préférences, jamais par le
handler de livraison.

Le handler résout la classe d’envoi à l’exécution à partir du `channel` stocké.
Si le fournisseur n’est plus chargé, la livraison est marquée `failed` avec
`channel_unavailable`.

Les canaux intégrés (email, Telegram, Slack, Discord, ntfy et webhook
générique) sont déclarés par Core.
Le transport est dans Core, comme expliqué plus haut.

### Webhook générique

Le webhook générique envoie un titre et un corps à une URL HTTPS fournie par le
compte. Il accepte un modèle d’URL et de corps avec les placeholders
`@@TEXT@@`, `@@TITLE@@`, `@@BODY@@` et `@@URL@@`, encodés selon le contexte
(pourcentage dans l’URL et un corps de formulaire, échappement JSON entre
guillemets dans un corps JSON). La méthode (`post`/`get`) et le format (`json`/
`form`) sont portés par `config` ; l’URL et l’en-tête `Authorization` restent
chiffrés.

La destination est libre : `WebhookUrlGuard` impose HTTPS et une adresse
publique (adresse littérale ou résolue), puis le transport épingle l’adresse
avec `CURLOPT_RESOLVE`. Sans cette garde, le worker pourrait viser le réseau
interne de l’hébergement. C’est la raison de la permission réservée à Root :
même un compte autorisé ne doit pas pouvoir atteindre un service interne.

ntfy suit le même transport et la même garde, mais reste ouvert à tous : c’est
un service de notification courant, et l’auto-hébergement est un de ses usages
légitimes. Un topic ntfy vaut mot de passe : son URL est chiffrée comme un
webhook Slack ou Discord.

## Lots proposés

| Lot | Contenu | Dépendances |
| --- | --- | --- |
| 0 | Contrats PHP (événements, écouteurs, canaux avec permission), noms des états, emplacements des classes, guide `Docs/NOTIFICATIONS.md` | Aucune |
| 1 | Registre, dispatcher, `event_log`, `EventJournalListener`, ACL inverses bornées par `limit`, purge, événement `core.user.role.assigned` | Lot 0 |
| 2 | Livré : `notifications`, `NotificationFanoutListener`, job `core.notification_fanout`, cloche, panneau, API personnelle (`notifications/api`) | Lot 1 |
| 3 | Livré : `user_notification_channels` (canaux globaux `ui`/`email`, connexions personnelles), `notification_preferences`, `notification_deliveries`, job de livraison, transport Core, email, Telegram/Slack/Discord, API personnelle, composant d’éditeur de page et purge des canaux interdits ; le job de fan-out crée aussi les livraisons | Lot 2 |
| 4 | Livré : page admin « Journal », migration `SYS_EVENT_READ` sur le rôle Root, purge et rétention des notifications et livraisons, monitoring, documentation et tests de sécurité | Lot 3 |
| 5 | Livré : canaux `ntfy` et webhook générique, permission `NOTIFICATION_CHANNEL_WEBHOOK` accordée au rôle Root par `Mig_1_1_19`, garde `WebhookUrlGuard` et rendu des placeholders | Lot 3 |

Le lot 1 est le socle : journal fiable et résolution d’audience bornée. Le lot 2
est le plus visible : les notifications sont créées après commit. Le lot 3 est
le plus risqué côté exploitation (débit, secrets, SSRF) : il ajoute les
préférences par connexion, les livraisons et les envois externes.

Le catalogue a depuis été étendu aux comptes, attributions, groupes et rôles,
espaces, pages, menus, e-mails et sécurité ; voir la section « État du
chantier ». Le lot 1 reste l’historique du premier événement instrumenté.

### Premier événement instrumenté (lot 1)

`core.user.role.assigned` et, si le changement est dans le même workflow,
`core.user.role.removed`. L’assignation de rôle est facile à tester avec le
tableau des attributions et permet de valider :

- l’écriture transactionnelle du journal ;
- l’audience par permission ou rôle ;
- les textes self/others ;
- les préférences email et des canaux externes ;
- l’absence de doublon visuel.

## Vérifications prévues

### Unitaires

- registre : identifiants invalides, doublons, propriétaire, définitions
  notifiables incomplètes ;
- dispatcher : ordre des écouteurs, profondeur, écouteur critique qui annule,
  écouteur explicitement non critique qui n’annule pas ;
- rendu : texte self/others, variables manquantes, échappement, chemin invalide,
  sujet mono-ligne ;
- préférences : self/others, absence de ligne (canal désactivé), canal
  désactivé, refus d’une connexion appartenant à un autre compte ;
- canaux : permission nulle, permission refusée, identifiant dupliqué, permission
  mal formée refusée à la construction, absence de validation contre le
  catalogue ACL, classe d’envoi obligatoire hors canal intégré, liste des
  canaux fournis par Core et longueurs de message ;
- resolver d’audience : `limit` obligatoire, `LIMIT` sur l’énumération finale
  seulement, ensembles intermédiaires non tronqués, résultat à la borne ;
  spécification `EventAudience` (liste directe sans SQL, délégation avec la
  limite reçue, plafond ramené à 1).

### Intégration base

- audience : liste directe, permission globale, permission sur objet, rôle,
  rôle local, héritage Space, héritage groupe, doublons, acteur inclus/exclu,
  attributions précises sur des groupes personnels ;
- utilisateurs bloqués, comptes de service ;
- transaction : annulation sans journal, ni job de fan-out ;
- journal critique : une erreur d’écriture annule le métier ;
- enfilement du fan-out critique : une erreur annule le métier ;
- audience au-dessus du plafond : journal écrit, aucun job de fan-out,
  `NOTIFICATION_AUDIENCE_TOO_LARGE` ;
- job de fan-out : N notifications, livraisons et jobs de livraison attendus ;
- rejeu technique du job de fan-out : aucun doublon de notification ni de
  livraison ;
- échec définitif du fan-out : métier et journal conservés, job `failed` visible,
  aucune notification ;
- écouteur d’extension critique : une erreur annule le métier ;
- écouteur explicitement non critique : une erreur est journalisée sans annuler ;
- purge : `0` = aucune suppression, valeur positive, par Space, par lots ;
- migration `SYS_EVENT_READ` : ajoutée au rôle Root uniquement, autres rôles
  inchangés ;
- permission de canal : un réglage existant reste actif après retrait du droit ;
  à l’ouverture des préférences, préférences et connexions du canal interdit sont
  supprimées ;
- index : `EXPLAIN` des requêtes de boîte et d’audience, index des livraisons
  et des préférences ;
- canaux globaux : `ui` (id 1) et `email` (id 2), `user_id NULL` ; première
  connexion personnelle à partir de 1000 ; secret chiffré et déchiffrable ;
- préférences par défaut : interface active avec les deux cases, aucune
  livraison externe ; email activé → livraison et job ;
- préférence UI désactivée : `notifications.ui = 0`, la ligne reste en base et
  la livraison externe est conservée ; la liste et le compteur de la boîte
  l’ignorent ;
- rejeu du fan-out : ni seconde livraison ni second job ;
- canal externe activé : livraison `telegram` avec l’identifiant de la
  connexion de l’utilisateur.

### Job

- fan-out réussi : compteurs cohérents, transaction validée ;
- fan-out : événement purgé ou définition absente → échec journalisé ;
- fan-out : compte bloqué, compte de service ou compte supprimé → écarté ;
- fan-out : acteur exclu quand `notifyActor = false` ;
- fan-out : préférence désactivée → pas de livraison, notification UI conservée ;
- fan-out : échec d’enfilement d’une livraison → livraison `failed` avec
  `enqueue_failed`, notification conservée ;
- fan-out : deux tentatives sur erreur transitoire, échec final au-delà ;
- envoi réussi ;
- SMTP désactivé → `skipped` ;
- erreur SMTP ou HTTP → `failed`, pas de nouvelle tentative ;
- job de livraison rejoué après crash → pas de double envoi ;
- canal supprimé, secret illisible, préférence désactivée ;
- priorité basse respectée pour la livraison, priorité normale pour le fan-out ;
- livraison email avec SMTP désactivé → `skipped` / `smtp_disabled` ;
- livraison déjà `sent`, `failed`, `skipped` ou `processing` → aucun second
  envoi ;
- test d’envoi ignoré par les préférences et par l’état de la connexion.

### Sécurité

- IDOR : un utilisateur ne peut ni lire ni modifier la notification d’un autre,
  ni enregistrer une préférence sur la connexion d’un autre, ni tester cette
  connexion ;
- CSRF sur les mutations ;
- XSS dans le titre, le corps et le lien ;
- injection d’en-têtes email ;
- SSRF sur les webhooks ;
- secrets absents des réponses API et des journaux ;
- `SYS_EVENT_READ` requis sur le Space de l’événement ou de la notification, pour le journal et les livraisons ;
- payload du job de fan-out : aucun secret, aucun texte rendu, audience et
  chemin interne seulement ; détail réservé à ROOT dans l’écran Jobs ;
- audience bornée : la requête finale porte un `LIMIT` et aucun ensemble
  intermédiaire n’est tronqué ;
- page « Journal » : un utilisateur ne voit que les Spaces autorisés ; un
  non-ROOT n’accède à aucun onglet ROOT du shell Système ;
- connexions : le secret n’est jamais renvoyé par l’API, le webhook est limité
  aux hôtes officiels et l’adresse email n’est pas recopiée dans
  `notification_deliveries` ;
- débit : les écritures de préférences et les tests d’envoi sont bornés par
  utilisateur.

## Documentation à mettre à jour

Les lots 0 à 3 ont mis à jour
[`NOTIFICATIONS.md`](../../NOTIFICATIONS.md), [`JOBS.md`](../../JOBS.md),
[`MAIL.md`](../../MAIL.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md),
[`LOGGING.md`](../../LOGGING.md), [`FRONTEND.md`](../../FRONTEND.md),
[`version.md`](../../../version.md) et l’état du projet.

Le lot 4 a complété [`NOTIFICATIONS.md`](../../NOTIFICATIONS.md),
[`ROLES.md`](../../ROLES.md), [`CRON.md`](../../CRON.md),
[`FRONTEND.md`](../../FRONTEND.md), [`version.md`](../../../version.md) et
l’état du projet.

## Écarts et points de vigilance

- La spec disait `extension.action` ; le format retenu est 2 à 5 segments avec
  namespace, compatible avec `core.user.created`.
- La spec parlait de `notifications_channels` ; le schéma sépare
  `user_notification_channels` et `notification_deliveries`.
- La spec demandait un type de menu « Notification » ; il n’y en a pas. La
  cloche est un composant global et les préférences sont un composant de page.
- La spec demandait une relance des livraisons ; elle reste supprimée. Le job de
  fan-out est le seul rejoué : deux tentatives techniques avec backoff, et une
  relance manuelle possible depuis Jobs, car il est idempotent.
- La spec prévoyait `payloadFields` ; il n’y en a pas.
- La génération des notifications d’interface est asynchrone ; l’audience
  reste résolue en synchrone, avec un `limit` obligatoire. Les livraisons
  externes passent par la file depuis le lot 3.
- Les textes sont rendus par le job de fan-out ; le lien est figé à l’émission
  et transporté dans le payload, car un job n’a pas de routes.
- Les notifications d’automatisation par Space restent distinctes des
  notifications utilisateur. Aucun pont n’est prévu.
- La spec prévoyait un email opt-in porté par la définition ; le lot 3 retient
  un canal email global réglable par l’utilisateur, désactivé par défaut. Aucun
  champ `email` n’est ajouté à `EventDefinition`, et `defaultChannels` reste
  une information d’interface.
- L’interface est réglable par événement : `notifications.ui` vaut 1 par défaut
  et la préférence UI peut le mettre à 0. Les index de la boîte filtrent
  `user_id` puis `ui` avant la date ou l’état.
- Il n’y a plus de `channel_id = 0` : l’email est une ligne globale
  `user_notification_channels` (id 2), les connexions personnelles commencent à
  1000. Les livraisons ne portent pas de clé étrangère vers les connexions.
- Le formulaire déclaratif des canaux d’extension est livré : champs typés,
  validation serveur, secret chiffré et rendu automatique dans l’écran des
  préférences.

## État du chantier

Le lot 0 est livré : contrats PHP (`Core/Event`, `Core/Notification`,
`Core/ExtensionApi/Event`, `Core/ExtensionApi/Notification`), contrôle de
permission des canaux, tests unitaires et guide
[NOTIFICATIONS.md](../../NOTIFICATIONS.md).

Le lot 1 est livré : registres branchés dans `Core\Plugin` à
`onPrepareExtensions`, catalogue `CoreEventDefinitions`, table `event_log`,
`EventJournalListener` critique (priorité 10, tous les types déclarés),
`AclUserResolver` borné par un `limit` obligatoire et résolu par une seule
requête récursive, purge horaire par Space déléguée à
`EventLogHelper::purgeExpired()` et premiers événements
`core.user.role.assigned`/`core.user.role.removed` émis par
`WFAdminUser::applyRole()`, donc aussi depuis les actions d’automatisation.
`EventEmitter` résout l’audience décrite par `EventAudience`
(permission/rôle/objet) avec le plafond `notification_max_recipients` ; une
liste directe reste possible mais marginale. La rétention du journal est dans
la section `notifications` du formulaire `plugin.core.config` (version 3). La
purge horaire applique aussi les rétentions des notifications et des
livraisons.

Le lot 2 est livré : table `notifications` (`Mig_1_1_16`), écouteur
`NotificationFanoutListener` critique (priorité 20, tous les types déclarés),
job `core.notification_fanout` (priorité normale, deux tentatives, transaction
propre et insertion idempotente), rendu `NotificationTextRenderer`,
`NotificationHelper`, API personnelle `/notifications/api`, cloche et panneau
montés par le registre public `data-page-vue`, deux options de template
(`notification_bell_enabled`, `notification_bell_icon`, formulaire version 14).
Le job crée une notification par destinataire, applique `notifyActor` et écarte
les comptes bloqués, de service ou supprimés. Aucune préférence, connexion,
livraison ni page d’administration n’est créée par ce lot.

Le lot 3 est livré : `Mig_1_1_17` crée `user_notification_channels` avec les
lignes globales `ui` (id 1) et `email` (id 2) et des connexions personnelles
dont les identifiants commencent à 1000, `notification_preferences` et
`notification_deliveries`. Le transport HTTP et les canaux Telegram, Slack et
Discord ont quitté `plg_automation` pour `Core/Notification/Transport` ;
`AutomationNotificationSender` les utilise. Le fan-out crée les livraisons et
les jobs `core.notification_delivery` (priorité basse, un seul essai) dans la
même transaction que les notifications, avec les préférences par connexion.
Le job de livraison envoie l'email par le modèle `plg_core__notification` ou
un canal externe, reste idempotent et ne rejoue jamais un envoi terminé. L'API
personnelle `/notifications/api/preferences` et le composant d'éditeur de page
`core.notification-preferences` livrent la matrice, le CRUD des connexions, le
test d'envoi et la purge des canaux interdits. L'email est un canal global
réglable, sans modification d'adresse ; aucun canal externe n'est actif par
défaut.

Le lot 4 est livré : page d'administration dédiée « Journal » (onglets
Événements et Livraisons, filtres par Space, détail en lecture seule,
catalogue des définitions, aucune relance), permission `SYS_EVENT_READ` par
Space ajoutée au seul rôle Root par `Mig_1_1_18` et non délégable, purge
horaire de `notification_retention_days` et
`notification_delivery_retention_days` par Space, et API d'administration
contrôlée dans `WFAdminJournal`. Le formulaire déclaratif des connexions de
canaux d'extension complète le lot 3.

Les événements de comptes du Core complètent le catalogue : création,
modification, blocage/déblocage, suppression, mot de passe, SSO, adhésion à
un espace et appartenances de groupes. Les événements personnels sont
notifiables sans lien : `link` reste facultatif, la cloche n'ouvre aucune
page et l'e-mail retombe sur l'URL du site. Les appartenances de groupes
sont journalisées sans notification pour éviter le volume d'un remplacement
en masse. Les groupes, rôles, pages, menus et la navigation suivent le
même contrat : journal dans la transaction métier, notifications pour les
changements structurants, journal seul pour les sauvegardes de contenu de
page et d'entrée de menu. Les espaces, modèles d'e-mail, fournisseurs SSO,
comptes de service et jetons d'API suivent le même contrat ; les langues
d'espace, traductions, configurations IA ou d'extension et le profil du
compte restent en journal seul.

Les décisions structurantes sont prises :

- page d’administration dédiée « Journal », sans modification du shell
  Système ;
- `SYS_EVENT_READ` par Space, ajoutée au rôle Root par migration de données ;
- bot Telegram de site dans la configuration chiffrée de `plg_core` du Space
  racine ;
- tous les écouteurs critiques par défaut, avec possibilité explicite de
  `critical: false` ;
- journal synchrone dans la transaction métier, génération des notifications
  asynchrone par le job `core.notification_fanout` ;
- audience résolue en synchrone et bornée par un `limit` obligatoire ;
- aucun rejeu métier ni de livraison ; le job de fan-out est rejoué deux fois au
  plus et relançable depuis Jobs ;
- permission facultative par type de canal, vérifiée à la configuration des
  préférences sur le Space principal, sans contrôle à la livraison, avec purge
  des canaux interdits à l’ouverture des préférences ;
- une préférence vise une connexion, pas seulement un type de canal :
  `channel_id` référence `user_notification_channels` et fait partie de la clé
  unique, pour régler séparément deux webhooks du même fournisseur ;
- l’affichage dans l’interface est réglable par événement via la colonne
  `notifications.ui`, active par défaut ; une notification masquée reste en base
  pour ses livraisons externes.

Tous les lots prévus sont livrés. Les suites du chantier restent des
évolutions possibles : de nouveaux types de champs dans le formulaire
déclaratif, un monitoring plus poussé des livraisons ou une optimisation du
fan-out quand aucun canal n'est actif.
