# Journal d’événements et notifications

Ce guide décrit le journal d’événements métier et les contrats PHP des
notifications utilisateur. La conception, les lots et les schémas de tables sont
dans le [chantier Journal et notifications](IA/ArchivedWorks/EVENT_LOG_NOTIFICATIONS.md).

**État : lots 0 à 5 livrés.** Les registres sont branchés dans `Core\Plugin`,
les tables `event_log`, `notifications`, `user_notification_channels`,
`notification_preferences` et `notification_deliveries` existent. Le journal,
le resolver d’audience, la purge, le catalogue d’événements métier du Core
(comptes, attributions, groupes et rôles, espaces, pages, menus, e-mails,
sécurité, journal technique), le fan-out, la boîte de réception, la cloche,
les préférences par connexion, les envois email, Telegram, Slack, Discord, ntfy
et webhook, le composant d’éditeur de page, la page d’administration
« Journal » et la rétention des notifications et livraisons sont opérationnels.

Le pipeline est en deux temps : le journal et l’enfilement du fan-out sont
**synchrones** dans la transaction métier ; les notifications, les livraisons
et les jobs de livraison sont créés **après le commit** par le job
`core.notification_fanout`. Les envois externes sont alors exécutés par
`core.notification_delivery`.

## Où se trouve quoi

Les chemins sont relatifs à
`src/releases/vdev/core_extensions/Core/`.

| Élément | Emplacement | Rôle |
| --- | --- | --- |
| `Event` | `ExtensionApi/V1/Event/Event.php` | Occurrence : type, Space, acteur, objet, données, audience, lien |
| `EventActorType` | `ExtensionApi/V1/Event/EventActorType.php` | `user`, `system`, `anonymous` |
| `EventDefinition` | `ExtensionApi/V1/Event/EventDefinition.php` | Catalogue et textes d’un type d’événement |
| `EventDefinitionRegistry` | `Event/EventDefinitionRegistry.php` | Enregistrement des définitions, refus des doublons |
| `EventListenerDefinition` | `ExtensionApi/V1/Event/EventListenerDefinition.php` | Écouteur : types, classe, priorité, criticité |
| `EventListenerRegistry` | `Event/EventListenerRegistry.php` | Index des écouteurs par type, tri par priorité |
| `EventDispatcher` | `Event/EventDispatcher.php` | Exécution synchrone, profondeur bornée |
| `EventEmitter` | `Event/EventEmitter.php` | Point d’émission ; résout l’audience et applique le plafond |
| `EventAudience` | `ExtensionApi/V1/Event/EventAudience.php` | Spécification d’audience : permission, rôle, objet ou liste directe |
| `CoreEventDefinitions` | `Event/CoreEventDefinitions.php` | Catalogue des types émis par le Core |
| `EventJournalListener` | `Event/EventJournalListener.php` | Écrit la ligne `event_log`, affecte `Event::$logId` |
| `IEventProvider` | `ExtensionApi/V1/Event/IEventProvider.php` | Déclaration des types par une extension |
| `IEventListenerProvider` | `ExtensionApi/V1/Event/IEventListenerProvider.php` | Déclaration des écouteurs par une extension |
| `IEventListener` | `ExtensionApi/Event/IEventListener.php` | Contrat d’un écouteur |
| `EventLogHelper` | `Helper/Event/EventLogHelper.php` | Écriture, relecture et purge du journal par Space |
| `AclUserResolver` | `Helper/Acl/AclUserResolver.php` | Résolution inverse d’audience, bornée par `limit` |
| `NotificationFanoutListener` | `Notification/NotificationFanoutListener.php` | Enfile le fan-out dans la transaction métier |
| `NotificationFanoutJobHandler` | `Notification/NotificationFanoutJobHandler.php` | Crée notifications, livraisons et jobs de livraison après le commit, par lots |
| `NotificationDeliveryJobHandler` | `Notification/NotificationDeliveryJobHandler.php` | Envoie une livraison, un seul essai |
| `CoreNotificationChannels` | `Notification/CoreNotificationChannels.php` | Canaux intégrés `ui`, `email`, Telegram, Slack, Discord, ntfy et webhook générique |
| `CurlNotificationTransport` | `Notification/Transport/CurlNotificationTransport.php` | Transport HTTP borné, sans redirection, HTTPS et épinglage DNS |
| `TelegramChannel`, `SlackChannel`, `DiscordChannel` | `Notification/Transport/` | Envois externes, hôtes officiels |
| `NtfyChannel`, `GenericWebhookChannel` | `Notification/Transport/` | ntfy et webhook générique, destination libre gardée |
| `WebhookUrlGuard` | `Notification/Transport/WebhookUrlGuard.php` | HTTPS et adresse publique, résolution épinglée |
| `WebhookTemplateRenderer` | `Notification/Transport/WebhookTemplateRenderer.php` | Rendu des placeholders `@@TEXT@@`, `@@TITLE@@`, `@@BODY@@`, `@@URL@@` |
| `INotificationSender` | `ExtensionApi/V1/Notification/INotificationSender.php` | Classe d’envoi d’un canal d’extension |
| `NotificationChannelField` | `ExtensionApi/V1/Notification/NotificationChannelField.php` | Champ déclaratif d’une connexion d’extension |
| `NotificationTextRenderer` | `Notification/NotificationTextRenderer.php` | Rend le titre commun et le corps self/others |
| `NotificationHelper` | `Helper/Notification/NotificationHelper.php` | Boîte de réception : écriture, liste, compteurs, marquage |
| `NotificationConnectionHelper` | `Helper/Notification/NotificationConnectionHelper.php` | Connexions personnelles, secrets chiffrés, diagnostic |
| `NotificationPreferenceHelper` | `Helper/Notification/NotificationPreferenceHelper.php` | Matrice, enregistrement, défauts et purge des canaux interdits |
| `NotificationDeliverySender` | `Helper/Notification/NotificationDeliverySender.php` | Calcul de l’envoi d’un canal, partagé par le job et le test |
| `NotificationDeliveryHelper` | `Helper/Notification/NotificationDeliveryHelper.php` | Lecture d’administration et purge des livraisons |
| `NotificationSiteSettingsHelper` | `Helper/Notification/NotificationSiteSettingsHelper.php` | Jeton du bot Telegram d’installation |
| `NotificationRateLimitHelper` | `Helper/Notification/NotificationRateLimitHelper.php` | Débit des écritures personnelles et des tests |
| `WFNotification` | `WF/WFNotification.php` | Opérations personnelles de la boîte de réception |
| `NotificationController` | `Controllers/NotificationController.php` | API `notifications/api` et préférences |
| `WFNotificationPreferences` | `WF/WFNotificationPreferences.php` | Opérations personnelles des préférences et connexions |
| `WFAdminJournal` | `WF/WFAdminJournal.php` | Contexte, listes et détail du journal par Space |
| `AdminJournalController` | `Controllers/Admin/AdminJournalController.php` | API d’administration `administrator/api/journal` |
| `NotificationPreferences` | `PageComponents/NotificationPreferences.php` | Composant d’éditeur de page |
| `NotificationChannelDefinition` | `ExtensionApi/V1/Notification/NotificationChannelDefinition.php` | Type de canal, longueur de message, permission |
| `NotificationChannelRegistry` | `Notification/NotificationChannelRegistry.php` | Catalogue des canaux |
| `INotificationChannelProvider` | `ExtensionApi/V1/Notification/INotificationChannelProvider.php` | Déclaration des canaux par une extension |
| `NotificationChannelAccessHelper` | `Helper/Notification/NotificationChannelAccessHelper.php` | Vérifie qu’un compte peut utiliser un canal |

Les extensions utilisent la façade (`$this->coreServices->events()->emit(...)`,
`$this->coreServices->users()`, etc.) ; les accès typés internes suivants restent
disponibles pour le code Core et ses workflows :
`$this->coreEventEmitter`, `$this->coreEventLogHelper`,
`$this->coreAclUserResolver`, `$this->coreNotificationHelper`,
`$this->coreNotificationConnectionHelper`, `$this->coreNotificationPreferenceHelper`,
`$this->coreNotificationDeliverySender`, `$this->coreNotificationRateLimitHelper`,
`$this->coreNotificationSiteSettingsHelper`, `$this->coreNotificationDeliveryHelper`,
`$this->coreNotificationChannelRegistry` et `$this->coreEventDefinitionRegistry`,
dans `TraitCoreSharedHelpers`.

Tables créées : `event_log` par `Mig_1_1_15`, `notifications` par
`Mig_1_1_16`, puis `user_notification_channels`, `notification_preferences` et
`notification_deliveries` par `Mig_1_1_17`. La même migration ajoute
`notifications.ui` et adapte les trois index de lecture de la boîte.
`Mig_1_1_19` accorde `NOTIFICATION_CHANNEL_WEBHOOK` au rôle Root sur une base
existante ; une installation neuve la reçoit par les prérequis de `ROOT`.

Côté interface, la cloche et les préférences sont des composants publics montés
hors de la racine Vue de la page, sous `src/ria/src` :
`stores/notifications.js`, `components/page/NotificationBell.vue`,
`components/features/notifications/NotificationBell.vue`,
`stores/notification_preferences.js` et
`components/page/NotificationPreferences.vue`. Côté administration,
`stores/admin_journal.js` et
`components/administrator/journal/index.vue` portent la page « Journal ».

## Événements des formulaires

`plg_form` déclare `form.definition.created`, `form.definition.published`,
`form.definition.archived`, `form.response.submitted`, `form.response.updated`
et `form.response.deleted`. Le cycle de vie vise les comptes ayant
`plg_form__VIEW` sur le Space ; les réponses visent `plg_form__RESPONSE_READ`.
L’auteur de l’action n’est pas notifié de sa propre action (`notifyActor=false`).

La charge utile ne contient que le Space, les identifiants du formulaire, de la
version et de la réponse, ainsi que le titre d’administration du formulaire.
Aucune réponse, adresse, valeur de champ ou donnée personnelle n’est copiée
dans l’événement ou la notification. Les notifications suivent les préférences
du compte et apparaissent dans le groupe **Formulaires**.

## Branchement dans Core

`Core\Plugin` implémente `IEventProvider` et `IEventListenerProvider`. À
`onPrepareExtensions`, sont d’abord collectées toutes les définitions de
toutes les extensions, puis tous les écouteurs, et enfin
`EventListenerRegistry::assertEventTypesKnown()` refuse un écouteur qui vise un
type inconnu. L’ordre est explicite : un écouteur ne peut pas être branché sur
un type déclaré plus tard.

`Core\Plugin` enregistre l’écouteur `plg_core.event_journal` (priorité 10,
critique) et l’écouteur `plg_core.notification_fanout` (priorité 20, critique)
sur **tous les types déclarés**. Le registre n’accepte pas de joker : la liste
est construite à partir du catalogue complet, une fois les définitions
connues. Les types du Core sont dans `CoreEventDefinitions`, pour que les
prochains événements n’alourdissent pas le plugin.

## Déclarer un type d’événement

Une extension implémente `IEventProvider` et enregistre ses définitions pendant
`onPrepareExtensions`.

```php
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventDefinition;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventRegistry;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\IEventProvider;

final class Plugin extends BasePlugin implements IEventProvider
{
    public function coreOnRegisterEventTypes(EventRegistry $registry): void
    {
        $registry->register(new EventDefinition(
            id: 'core.user.role.assigned',
            label: 'Rôle attribué',
            description: 'Un rôle est attribué à un compte.',
            uiPreferencesGroup: 'Attributions et adhésions',
            category: EventDefinition::CATEGORY_USER,
            severity: EventDefinition::SEVERITY_INFO,
            notifiable: true,
            title: 'Rôle attribué',
            bodySelf: 'Vous avez attribué le rôle {role.name} à {user.name}.',
            bodyOthers: '{actor.name} a attribué le rôle {role.name} à {user.name}.',
            link: fn (Event $event): string => $this->url('AdministratorHome') . '#/user_assignments',
        ));
    }
}
```

Règles de validation, appliquées à la construction :

- identifiant stable de 2 à 5 segments, `^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*){1,4}$`,
  100 caractères au maximum ;
- `label` et `description` obligatoires ;
- `category` : `user` ou `technical` ; `severity` : `info`, `warning` ou `error` ;
- `log` vaut `true` par défaut, `notifiable` vaut `false`, `notifyActor` vaut
  `true` ;
- une définition `notifiable` exige `log = true`, `title`, `bodySelf` et
  `bodyOthers` ; le `link` reste facultatif ;
- `uiPreferencesGroup` est facultatif ; il donne le thème d’affichage dans
  l’écran des préférences. La valeur est trimée, puis refusée si elle est vide,
  dépasse 100 caractères ou contient un caractère de contrôle. Sans groupe,
  l’événement est rangé dans « Autres », ou « Technique » pour la catégorie
  `technical` ;
- `defaultChannels` est une liste de canaux proposés par défaut, sans doublon et
  sans validation contre le registre des canaux.

La définition **ne porte pas d’audience**. Le workflow émetteur décrit la
source (`EventAudience`) et `EventEmitter` résout les destinataires à
l’émission.

## Émettre un événement

Un workflow appelle l’émetteur après ses écritures et **avant le commit**. Un
écouteur critique qui échoue fait remonter l’exception et annule la transaction
métier.

```php
$this->coreServices->events()->emit(
    type: 'core.user.role.assigned',
    spaceId: $spaceId,
    data: [
        'user' => ['id' => $userId, 'name' => $userName],
        'role' => ['id' => $roleId, 'name' => $roleName],
        'actor' => ['id' => $actorId, 'name' => $actorName],
    ],
    audience: EventAudience::globalPermission(Permissions::USER_ROLES_READ, $spaceId),
    actorId: $actorId,
    subjectType: 'user',
    subjectId: $userId,
);
```

Le workflow **décrit** l’audience, il ne calcule ni liste de comptes ni limite :
c’est `EventEmitter` qui appelle `AclUserResolver` avec le plafond configuré
(`plafond + 1`). Une liste directe reste possible avec
`EventAudience::users([…])`, mais c’est un cas marginal : la plupart des
émetteurs désignent un droit et un Space. Une audience au-delà du plafond est
journalisée et ne produit aucune notification ; elle n’est jamais tronquée.

La charge utile est vérifiée par `Event` :

- map à clés textuelles, profondeur 4, 100 entrées par tableau, chaînes de
  500 caractères, JSON de 65 535 octets au maximum ;
- aucun objet PHP ni ressource ;
- clés manifestement sensibles refusées (`password`, `secret`, `token`,
  `cookie`, `authorization`, `api_key`, `private_key`, `session`).

Le chemin interne est calculé par le `link` au moment de l’émission, quand le
routeur est disponible : c’est le seul moment où il peut l’être, car
l’`Application` d’un job n’a pas de routes. Il est validé : pas de schéma, pas
d’hôte, pas de `//`, pas d’antislash, pas de caractère de contrôle, pas de `..`.

Le lien est **facultatif**, y compris pour un événement `notifiable` : une
notification sans destination stable, par exemple une action personnelle ou une
information qui n’a pas d’écran dédié, reste valide. Le callable peut donc
retourner `null` ; `notifications.url_path` reste vide et la cloche n’ouvre
aucune page au clic. La définition n’est jamais refusée à cause de l’absence de
lien. Pour le canal e-mail, un lien absent retombe sur l’URL du site, comme tout
chemin absent ou invalide.

Si un écouteur émet un nouvel événement, la chaîne est bornée à 8 niveaux. Au-delà,
l’émission enfant est refusée et `EVENT_DEPTH_EXCEEDED` est journalisé.

## Écouter un événement

```php
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\Event;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventListenerCatalog;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventListenerDefinition;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\IEventListener;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\IEventListenerProvider;

final class Plugin extends BasePlugin implements IEventListenerProvider
{
    public function coreOnRegisterEventListeners(EventListenerCatalog $registry): void
    {
        $registry->register(new EventListenerDefinition(
            id: 'catalog.listener.publish_mail',
            eventTypes: ['catalog.entry.published'],
            listenerClass: SendCatalogMailListener::class,
            priority: 50,
            critical: true,
        ));
    }
}

final class SendCatalogMailListener extends BaseApplicationItem implements IEventListener
{
    use TraitAllHelpers;

    public function handle(Event $event): void
    {
        // Effet métier de l’extension.
    }
}
```

Contrat :

- la classe est instanciée par le dispatcher avec l’`Application`, comme un
  handler de job ; elle doit étendre `BaseApplicationItem` et implémenter
  `IEventListener` ;
- un identifiant d’écouteur est unique et refusé s’il est déjà pris ;
- les types écoutés doivent être déclarés. La vérification a lieu après
  l’enregistrement de toutes les définitions ;
- priorité de 0 à 1000, ordre croissant, puis ordre d’enregistrement ;
- `critical: true` par défaut : une exception remonte et annule le métier ;
  `critical: false` journalise `EVENT_LISTENER_FAILED` et continue la chaîne.

L’écouteur de journal du Core, `plg_core.event_journal`, couvre tous les types
déclarés. Une extension n’a donc pas à s’y brancher.

## Journal d’événements

`EventJournalListener` écrit `event_log` quand `EventDefinition::$log` vaut
`true` et affecte `Event::$logId`. Il est **critique** : une erreur d’écriture
annule la transaction métier. Un événement `log = false` reste dispatché aux
autres écouteurs mais ne produit ni ligne de journal ni notification.

La table `event_log` décrit une occurrence :

| Colonne | Contenu |
| --- | --- |
| `space_id` | Space réel, jamais le Space de session |
| `event_type` | Identifiant déclaré |
| `category`, `severity` | Repris de la définition |
| `actor_id`, `actor_type` | Compte acteur, ou `system`/`anonymous` sans compte |
| `subject_type`, `subject_id` | Objet concerné, facultatif |
| `data` | Charge utile JSON, références et libellés courts |
| `created_at` | Date UTC |

Index : `(space_id, created_at)`, `(space_id, event_type, created_at)`,
`(actor_id, created_at)` et `(created_at)`. Aucun index sur `data`, ni sur
`subject_type`/`subject_id` au premier lot. La suppression d’un compte met
`actor_id` à `NULL` ; la suppression d’un Space supprime ses lignes.

### Rétention et purge

La rétention se configure **par Space** dans la section « Journal d’événements
et notifications » du formulaire `plugin.core.config` (version 3). La valeur
`0` conserve tout. La purge est un hook `onCronHour` du Core qui délègue à
`EventLogHelper::purgeExpired()` :

- lit la configuration de `plg_core` une fois pour tous les Spaces ;
- ne purge que les Spaces dont `event_log_retention_days` est strictement
  positif ;
- supprime par lots de 500, avec au plus 20 lots par Space et par passage ;
- journalise `EVENT_LOG_PURGE` avec le Space et le nombre de lignes.

Le même hook applique `notification_retention_days` et
`notification_delivery_retention_days` par Space :

- `0` conserve tout ; la purge ne s'exécute que sur une valeur positive ;
- les notifications sont supprimées par `space_id` et `created_at`, par lots de
  500 et au plus 20 lots par Space ; leurs livraisons suivent par cascade ;
- les livraisons restantes sont purgées séparément avec leur propre rétention,
  sans toucher aux notifications ;
- chaque purge journalise `NOTIFICATION_PURGE` avec le Space et
  `kind = notification` ou `kind = delivery`.

`notification_retention_days` et `notification_delivery_retention_days` sont
appliqués par cette purge horaire.

## Résoudre une audience

L’audience est résolue **synchronement**, dans la transaction métier, par
`EventEmitter` au moment de l’émission. Le workflow décrit seulement sa source
dans `EventAudience` ; le job de fan-out ne recalcule jamais les droits. La
définition d’événement ne porte aucune règle d’audience.

```php
EventAudience::globalPermission(string $permission, int $spaceId)
EventAudience::permissionOnObject(string $permission, string $extension, string $object,
    int $objectId, int $spaceId)
EventAudience::globalRole(int $roleId, int $spaceId)
EventAudience::roleOnObject(int $roleId, string $extension, string $object,
    int $objectId, int $spaceId)
EventAudience::users(list<int> $userIds)   // cas marginal, liste directe
```

`EventEmitter` appelle `AclUserResolver::resolve()` avec `plafond + 1`.
`notification_max_recipients` vaut `2000` par défaut dans
`ConfigurationBase` ; une valeur inférieure à 1 est ramenée à 1 à la lecture
(`EventEmitter::maxRecipients()`).

`AclUserResolver` expose les quatre méthodes bornées :

```php
usersWithGlobalPermission(string $permission, int $spaceId, int $limit): array
usersWithPermissionOnObject(string $permission, string $extension, string $object,
    int $objectId, int $spaceId, int $limit): array
usersWithGlobalRole(int $roleId, int $spaceId, int $limit): array
usersWithRoleOnObject(int $roleId, string $extension, string $object,
    int $objectId, int $spaceId, int $limit): array
```

Règles :

- `limit` est obligatoire ; une valeur inférieure à 1 lève une
  `InvalidArgumentException`, pour qu’aucun appelant ne demande une liste
  illimitée ;
- un Space ou un objet invalide retourne une liste vide ; une permission mal
  formée est refusée ;
- les ancêtres du Space sont pris en compte, comme `AclHelper` ;
- un droit sur objet réunit les affectations globales, celles du type
  (`object_id IS NULL`) et celles de l’instance ;
- un rôle affecté à un groupe parent profite aux membres de ses descendants ;
- les comptes bloqués et de service sont écartés, les identifiants dédupliqués.

### Une seule requête, quel que soit le nombre de groupes

Chaque compte possède un groupe personnel (type 1). Un rôle attribué à 3 000
comptes désigne donc 3 000 groupes : il ne faut ni une requête par groupe, ni
le chargement de l’arbre complet en PHP.

La résolution tient en une requête : une CTE récursive part des affectations
utiles (`role_id`, `space_id`, et le périmètre d’objet), descend l’arbre des
groupes (`user_groups.parent_id`), puis joint `user_groups_map` et `users` pour
poser le `LIMIT` sur l’énumération finale des comptes.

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

Les ensembles intermédiaires ne sont pas tronqués ; seul le `LIMIT` final
borne la liste. Les `IN` sur les rôles et les Spaces sont découpés par 1 000
identifiants par sécurité, jamais par groupe. `STRAIGHT_JOIN` impose l’ordre
affectations → groupes → comptes : sans lui, l’optimiseur peut partir d’un scan
de `users` et perdre l’intérêt du `LIMIT`. La descente force
`idx_user_groups_parent1` ; `EXPLAIN` montre la graine sur `acl_map` par l’index
du rôle, puis la jointure des comptes par clé primaire.

### Événements de comptes

Les workflows qui écrivent réellement le compte émettent les événements
suivants :

- `core.user.created` par `WFAdminUser::createUser()`, `WFUser::registerUser()`
  et la création d’un compte dans `WFSso::resolveUser()`. L’audience est
  `USERS_READ` sur le Space du compte et le lien pointe vers `#/users`. La
  charge utile porte le compte, `origin` (`admin`, `local` ou `sso`) et le Space.
  Les comptes de service ne passent pas par ces parcours et ne déclenchent donc
  pas cet événement.
- `core.user.updated`, `core.user.blocked`, `core.user.unblocked` et
  `core.user.deleted` par `WFAdminUser`. Un changement de blocage remplace
  l’événement générique pour ne pas doubler la notification. L’audience reste
  `USERS_READ` ; le lien pointe vers `#/users`.
- `core.user.password.updated` par `WFAdminUser::updatePassword()` et
  `WFMyAccount::changePassword()`, `core.user.password.reset` par
  `WFPasswordReset::resetPassword()`. L’audience est la personne concernée
  (`EventAudience::users([$userId])`) et le lien est nul.
- `core.user.sso.linked` par un rattachement explicite ou automatique à un
  compte existant, `core.user.sso.unlinked` par `WFAdminUser::unlinkSso()` ou
  `WFMyAccount::unlink()`. L’audience est la personne concernée et le lien est
  nul.
- `core.user.space.joined` par `WFUser::joinCurrentSpace()` et par l’adhésion
  d’un compte existant dans `WFSso::ensureEligible()`. L’audience est
  `USERS_READ` sur l’espace rejoint.
- `core.user.group.assigned` et `core.user.group.removed` par
  `WFAdminUser::applyGroup()`. Ces deux types sont **journal seul** : ils ne
  créent pas de notification, car un remplacement en masse peut produire une
  ligne par appartenance.

L’identifiant `core.user.created` est aussi le nom du déclencheur
d’automatisation. Les deux registres restent séparés : le journal métier et
l’outbox d’automatisation sont deux historiques distincts.

### Attribution de rôle

`WFAdminUser::applyRole()` émet `core.user.role.assigned` ou
`core.user.role.removed` après l’écriture du rôle, donc pour l’interface comme
pour l’action d’automatisation `core::addRole`/`core::removeRole`. Le workflow
décrit l’audience avec
`EventAudience::globalPermission(Permissions::USER_ROLES_READ, $spaceId)` ;
l’émetteur la résout avec le plafond global. La charge utile porte
`user`, `role` et `actor` (libellés courts). Le lien pointe vers
`/administrator#/user_assignments` ; un run d’automatisation, initialisé sans
routes, obtient un chemin nul et l’émission continue. Un appel sans compte
(run d’automatisation sans session) utilise l’acteur `system` et le libellé
« Système ».

### Groupes et rôles

Les définitions de groupes et de rôles émettent leurs propres événements :

- `core.group.created`, `core.group.updated`, `core.group.roles.changed` et
  `core.group.deleted` par `WFUserGroup`. Un changement de rôles remplace
  l’événement générique et conserve les champs modifiés dans `fields`. L’audience
  est `USER_GROUPS_READ` sur le Space du groupe ; le lien pointe vers
  `#/user_groups`.
- `core.role.created`, `core.role.updated`, `core.role.permissions.changed` et
  `core.role.deleted` par `WFRole`. Une modification de permissions remplace
  l’événement générique et porte le nombre de permissions ajoutées et retirées.
  L’audience est `ROLE_READ` ; le lien pointe vers `#/roles`.
- Les changements de rôles d’un groupe et de permissions d’un rôle sont émis
  **avant** le remplacement des affectations, pour que l’audience reste
  résolvable dans la transaction.

### Pages

`WFPage` émet les événements de cycle de vie suivants :

- `core.page.created` après la création ; `core.page.updated` à chaque
  sauvegarde de contenu réelle, en **journal seul**.
- `core.page.published`, `core.page.unpublished`, `core.page.trashed` et
  `core.page.restored` selon l’ancien et le nouveau statut. Une restauration
  depuis l’archive ou la corbeille remplace la publication ou la dépublication.
- `core.page.archived` en journal seul et `core.page.deleted` pour la
  suppression définitive.
- L’audience est `PAGE_READ` sur le Space de la page, avec le lien `#/pages`.
  Les transitions de statut ne sont émises que si le statut change réellement.

### Menus et navigation

`WFMenu` et `WFSpace::saveSpaceNavigation()` émettent :

- `core.menu.created`, `core.menu.updated` et `core.menu.deleted` ;
- `core.menu.item.created` et `core.menu.item.updated`, en **journal seul** ;
- `core.menu.item.status.changed` lorsqu’une entrée change réellement de statut,
  et `core.menu.item.deleted` pour sa suppression définitive ;
- `core.space.navigation.updated` après l’enregistrement de la navigation d’un
  Space.

L’audience des menus est `MENU_READ` sur leur Space, avec le lien `#/menus` ;
celle de la navigation est `SPACE_ADMIN`, avec le lien `#/spaces`.

### Espaces et e-mails

- `core.space.created`, `core.space.updated` et `core.space.deleted` par
  `WFSpace`. L’audience est `SPACE_ADMIN` sur l’espace concerné, ou sur son
  parent pour une création ou une suppression ; le lien pointe vers `#/spaces`.
  La suppression est écrite dans le Space **parent** : `event_log.space_id` est
  supprimé en cascade avec le Space supprimé.
- `core.space.languages.updated` après l’enregistrement des langues, en
  **journal seul**.
- `core.email_template.created` et `core.email_template.deleted` par
  `WFEmailTemplate`, avec l’audience `EMAIL_TEMPLATE_EDIT` et le lien
  `#/email_templates`. `core.email_template.saved` couvre l’enregistrement ou la
  restauration d’un contenu, en **journal seul**.

### Sécurité

- `core.sso.provider.created`, `core.sso.provider.updated` et
  `core.sso.provider.deleted` après la création, la modification ou la
  suppression d’un fournisseur, avec l’audience `SSO_CRUD` et le lien
  `#/sso_providers`. La suppression est refusée tant qu’un compte reste lié au
  fournisseur ; l’événement n’est alors pas émis.
- `core.service_account.created`, `core.service_account.deleted`,
  `core.api_token.created` et `core.api_token.revoked`, avec l’audience `ROOT`
  et le lien `#/service_accounts`. Pour les événements de jeton, l’identifiant
  est dans `subject_id` et le libellé dans `data.name`.
- Les charges utiles ne contiennent ni configuration SSO, ni secret client, ni
  jeton d’API : seulement les identifiants, libellés, protocoles et états
  utiles au journal.

### Journal technique

Ces événements sont journalisés sans notification, avec `audience: null` :

- `core.translation.changed` par `WFLanguage`, avec la clé, l’action et la ou
  les langues ; les valeurs traduites ne sont jamais copiées.
- `core.ai.provider.created`, `core.ai.provider.updated`,
  `core.ai.provider.deleted` et `core.ai.models.updated` par `WFAi`, avec le
  fournisseur et les cas d’usage, jamais la clé API ni l’URL interne.
- `core.extension.config.updated` par `WFExtensions`, avec l’extension et le
  Space, jamais la configuration enregistrée.
- `core.account.updated`, `core.account.integration.connected` et
  `core.account.integration.disconnected` pour le profil et les intégrations
  OAuth personnelles, sans adresse e-mail, jeton ni secret.

Les opérations sur les médias, les polices et les installations d’extensions
restent dans les journaux applicatifs : leurs effets de bord fichiers ne
peuvent pas être annulés par un écouteur critique.

## Génération asynchrone des notifications

`NotificationFanoutListener` et le job `core.notification_fanout` sont livrés :

- le listener vérifie `Event::$logId`, `notifiable = true`, une audience non
  vide et inférieure ou égale à `notification_max_recipients` ;
- il enfile un `JobRequest` de type `core.notification_fanout`, avec une clé de
  déduplication `notification_fanout:<event_id>` ; un échec d’enfilement est
  critique et annule le métier, comme une écriture de journal manquée ;
- le handler relit `event_log` et la définition, retire l’acteur si
  `notifyActor = false`, écarte les comptes bloqués, de service et supprimés,
  rend les textes avec `event_log.data`, crée les notifications par lots de 500
  dans sa propre transaction et reste idempotent ;
- il calcule aussi le drapeau `notifications.ui` de chaque destinataire : il
  vaut `1` par défaut, et une préférence UI par événement peut le passer à `0`.
  La ligne reste en base pour les livraisons externes ;
- dans la même transaction, il lit les préférences par connexion, crée les
  `notification_deliveries` des canaux activés et enfile les jobs
  `core.notification_delivery`. Un échec d’enfilement marque seulement cette
  livraison `failed` avec `enqueue_failed` et n’annule pas le lot.

Le job a deux tentatives techniques et une priorité normale. Le compteur des
notifications, des livraisons, des enfilements en échec et des destinataires
écartés figure dans le message du `JobResult` et dans le log
`NOTIFICATION_FANOUT_DONE`. Un payload qui dépasse le plafond est refusé avant
toute écriture.

Payload, références seulement :

```json
{
  "event_id": 123,
  "space_id": 4,
  "event_type": "core.user.role.assigned",
  "url_path": "/administrator#/user_assignments",
  "recipient_user_ids": [5, 8, 12]
}
```

## Canaux et connexions

`Core\Plugin` implémente aussi `INotificationChannelProvider` et enregistre les
canaux intégrés de `CoreNotificationChannels` à `onPrepareExtensions` :

| Canal | Longueur maximale | Rôle | Permission |
| --- | --- | --- | --- |
| `ui` | 65535 | Boîte de réception, jamais d’envoi externe | — |
| `email` | 65535 | Adresse du compte destinataire | — |
| `telegram` | 4096 | Bot de site ou jeton personnel | — |
| `slack` | 4000 | Webhook `hooks.slack.com` | — |
| `discord` | 2000 | Webhook `discord.com` ou `discordapp.com` | — |
| `ntfy` | 4096 | Topic ntfy, serveur public ou auto-hébergé | — |
| `webhook` | 65535 | Webhook HTTP générique à modèle | `plg_core__NOTIFICATION_CHANNEL_WEBHOOK` |

Le webhook générique est le seul canal intégré qui porte une permission : il
peut joindre une URL HTTPS quelconque, donc il reste réservé aux comptes
disposant de `NOTIFICATION_CHANNEL_WEBHOOK`, accordée au seul rôle Root par
`Mig_1_1_19` et non délégable depuis l’éditeur de rôles. Les autres canaux
intégrés sont ouverts à tous. Une extension peut déclarer un canal, sa classe
d’envoi (`INotificationSender`, instanciée sans argument) et son formulaire de
connexion ; son identifiant ne peut pas être l’un des sept identifiants
réservés à Core.

`user_notification_channels` porte deux natures de lignes :

- `user_id IS NULL` : les canaux globaux `ui` (id 1) et `email` (id 2), créés
  par `Mig_1_1_17`, non supprimables et sans secret ;
- `user_id` renseigné : les connexions personnelles Telegram, Slack, Discord,
  ntfy et webhook générique, dont les identifiants commencent à 1000.

`NotificationConnectionHelper` crée, met à jour et supprime une connexion. Le
libellé est unique par compte et par fournisseur ; un compte peut avoir
plusieurs webhooks Discord ou plusieurs webhooks génériques. `config` est
toujours un objet JSON : Telegram y porte `auth_mode` et `chat_id`, ntfy un
objet vide `{}`, le webhook générique `method`, `body_type` et `body` ; Slack et
Discord un objet vide `{}`. Le secret est chiffré avec `CryptHelper`, usage
`notification:channel:v1`, et n’est jamais renvoyé par les lectures publiques.
La permission du canal est vérifiée à la création et à la modification, avec le
Space principal du compte ; jamais à la livraison.

Les secrets d’une connexion à plusieurs champs (ntfy, webhook générique, canal
d’extension) forment une map JSON chiffrée. `decryptSecrets()` la relit et
accepte encore un ancien secret scalaire sous la clé `secret`.

### Canal d'extension

Une extension déclare ses champs avec `NotificationChannelField` :

```php
new NotificationChannelDefinition(
    id: 'sms',
    label: 'SMS',
    maxMessageLength: 480,
    senderClass: SmsSender::class,
    configFields: [
        new NotificationChannelField('endpoint', 'URL du service', 'url', required: true, maxLength: 300),
        new NotificationChannelField('api_key', 'Clé API', 'secret', required: true, maxLength: 200),
        new NotificationChannelField('format', 'Format', 'select', false, 20, ['text' => 'Texte', 'json' => 'JSON']),
    ],
    validator: function (array $config, array $secrets): void {
        // Exception si la combinaison n'est pas utilisable.
    },
);
```

Types de champ : `text`, `url` (HTTPS uniquement), `number`, `select` et
`secret`. La longueur, le caractère obligatoire, les options et une expression
de contrôle facultative sont validés côté serveur. Les champs non secrets vont
dans `config` ; les champs secrets forment un objet JSON chiffré dans `secret`
et sont transmis déchiffrés à `INotificationSender::send()` sous forme de map.
Le formulaire commun les rend automatiquement pour les canaux ajoutables ; les
canaux intégrés gardent leurs formulaires spécialisés. Un champ secret vide
conserve la valeur enregistrée lors d'une modification.

Telegram accepte deux modes dans `config.auth_mode` :

- `site` : le jeton du bot d’installation est stocké chiffré dans la
  configuration de `plg_core` du Space racine, sous
  `notification_telegram_bot_token`, usage
  `notification:telegram:site:v1` ; la connexion ne porte que `chat_id` ;
- `user` : la connexion porte son propre jeton dans `secret` et son `chat_id`.

Le jeton attendu est celui fourni par BotFather, au format
`7920000000:AAG4JTS0Lix…`. Le Chat ID est numérique (`00000000000`,
`-100…`) ou public (`@nom`, `t.me/nom`) ; le formulaire normalise le nom en
`@nom`. Un jeton collé dans le champ Chat ID, ou l'inverse, produit un message
d'erreur explicite.

Slack et Discord n’acceptent que leurs hôtes officiels, sans redirection, avec
un délai court et une réponse bornée. Le test d’envoi ignore l’état de la
connexion et les préférences : il sert à valider une adresse avant activation.

### ntfy

Une connexion ntfy porte `topic_url` et `token` dans son secret chiffré. Le
formulaire accepte l’URL complète du topic (`https://ntfy.sh/mon-topic` ou un
serveur auto-hébergé) et un jeton d’accès facultatif, envoyé en
`Authorization: Bearer`. L’URL doit inclure le topic : publier à la racine du
serveur enverrait un autre format. Le topic vaut mot de passe : l’URL n’est pas
réaffichée à l’édition, et un champ vide conserve la valeur enregistrée.

Le message part en POST sur l’URL du topic, avec le titre dans l’en-tête
`Title`, le titre et le texte dans le corps, et le lien interne dans `Click`.
Les titres sont ramenés sur une ligne avant l’envoi : un retour chariot ne peut
pas injecter d’en-tête.

### Webhook générique

Le webhook générique envoie un message à une URL HTTPS fournie par le compte.
Il est réservé à la permission `NOTIFICATION_CHANNEL_WEBHOOK` et propose :

| Champ | Contenu |
| --- | --- |
| `endpoint` | URL secrète, avec placeholders facultatifs |
| `method` | `post` (défaut) ou `get` |
| `body_type` | `json` (défaut) ou `form`, pour un POST |
| `body` | Modèle de corps, obligatoire pour un POST |
| `authorization` | Valeur secrète de l’en-tête `Authorization`, facultative |

L’URL et l’en-tête d’autorisation sont chiffrés ; la méthode, le format et le
modèle de corps restent dans `config` et sont réaffichés à l’édition. Le modèle
accepte quatre placeholders :

| Placeholder | Valeur |
| --- | --- |
| `@@TEXT@@` | Titre et corps, sur deux lignes |
| `@@TITLE@@` | Titre seul |
| `@@BODY@@` | Corps seul |
| `@@URL@@` | Lien interne absolu, ou vide |

L’encodage dépend du contexte. Dans l’URL et un corps de formulaire, la valeur
est encodée en pourcentage (`text=@@TEXT@@`). Dans un corps JSON, elle est
échappée pour être écrite entre guillemets par le modèle :
`{"msg": "@@TEXT@@", "_tel": "+33600000000"}`. Un corps JSON rendu qui ne se
relit pas est refusé en `invalid_template` avant tout envoi. Un placeholder
inconnu, un modèle POST vide ou un corps JSON invalide sont refusés dès
l’enregistrement de la connexion.

Exemple d’URL avec identifiants et texte :

```text
https://exemple.test/sendmsg?user=identifiant&pass=motdepasse&msg=@@TEXT@@
```

Exemple de corps JSON :

```json
{"msg": "@@TEXT@@", "_tel": "+33600000000"}
```

Les identifiants placés dans l’URL ou dans `authorization` restent chiffrés et
ne sont jamais journalisés. Un POST sans modèle de corps est refusé à
l’enregistrement ; le test d’envoi utilise un texte neutre.

### Garde de destination

ntfy auto-hébergé et le webhook générique acceptent une URL fournie par
l’utilisateur : c’est une surface SSRF. `WebhookUrlGuard` impose HTTPS, refuse
les identifiants dans l’URL et les fragments, et exige une adresse **publique**.
Une IP littérale privée, réservée ou de bouclage est refusée dès
l’enregistrement ; un nom d’hôte est résolu à l’envoi, toutes ses adresses
doivent être publiques, et l’adresse retenue est épinglée avec
`CURLOPT_RESOLVE`. Un DNS changeant ne peut donc pas viser le réseau interne
entre la vérification et la connexion.

Le transport ne suit aucune redirection, ne parle qu’en HTTPS, borne la réponse
à 64 Kio et applique un délai court. Un refus produit un code stable :
`address_refused` (adresse interne), `dns_failed` (nom introuvable),
`invalid_config` (URL mal formée) ou `invalid_template` (corps rendu invalide).
Aucune URL, aucun secret et aucun corps distant ne sont journalisés.

## Préférences par événement et par canal

La matrice renvoie `ui_group` pour chaque événement notifiable. L’écran de
préférences regroupe les lignes par ce libellé, dans l’ordre de première
apparition du groupe dans le registre : les thèmes du Core gardent ainsi leur
ordre de domaine. Un événement qui ne déclare pas de groupe est affiché dans
« Autres », ou dans « Technique » pour la catégorie `technical`.

La réponse porte aussi `core_providers` et `extension_providers` : ce sont les
types de connexion que le compte peut créer, déjà filtrés par permission. Le
webhook générique n’y figure que si le compte possède
`NOTIFICATION_CHANNEL_WEBHOOK` ; l’option disparaît donc de l’écran pour un
compte non autorisé. Une connexion existante d’un canal devenu interdit est
supprimée à l’ouverture des préférences, comme décrit plus bas.

`notification_preferences` porte une ligne par `(user_id, event_type, channel,
channel_id)`. `channel_id` référence une ligne de `user_notification_channels` :
`1` pour l’interface, `2` pour l’email global, une connexion personnelle sinon. Une préférence vise
donc une connexion précise, pas seulement un type.

Sémantique :

- aucune ligne : l’interface est **active** avec les deux cases ; les canaux
  externes, email compris, sont **désactivés**. C’est l’opt-in de l’email comme
  des canaux externes ;
- `enabled = 0` : canal désactivé ;
- `include_self` : recevoir les notifications de ses propres actions ;
- `include_others` : recevoir les notifications des actions des autres ;
  quand le canal est activé, `include_self = 0` et `include_others = 1` sont
  les valeurs par défaut ;
- `ui` est réglable : une préférence par événement peut masquer la
  notification dans la cloche, ou ne garder que les actions du compte ou celles
  des autres ;
- `notifyActor = false` retire l’acteur de l’audience avant les préférences ;
- la suppression d’une connexion supprime ses préférences par cascade ; les
  lignes du canal email global restent.

L’enregistrement de la matrice vérifie que chaque couple canal/connexion
appartient au compte, que l’événement est notifiable et que le canal est
autorisé. Une ligne identique aux défauts est supprimée. Les écritures et les
tests d’envoi sont bornés par `NotificationRateLimitHelper`, avec une fenêtre
glissante stockée dans la session authentifiée.

À l’ouverture des préférences, `NotificationPreferenceHelper::matrix()` purge
d’abord les canaux devenus interdits : préférences et connexions personnelles
du fournisseur sont supprimées en base, avec le log
`NOTIFICATION_CHANNEL_PURGED`. La purge fait partie du chargement : une erreur
empêche l’affichage.

## Livraisons externes

`NotificationDeliveryJobHandler` traite une livraison :

- payload minimal `{"delivery_id": 123}` ; la notification, le compte et la
  connexion sont relus à l’exécution ;
- priorité basse, **un seul essai** ; un échec est terminal, sans relance ;
- une livraison `sent`, `skipped`, `failed` ou restée `processing` après un
  crash ne renvoie rien : la file pouvant livrer au moins une fois, la
  protection contre un double message prime ;
- la préférence est revérifiée avant l’envoi quand la ligne `event_log` est
  encore présente ; l’acteur permet de choisir `include_self` ou
  `include_others` ;
- email : `MailHelper::sendTemplate('plg_core__notification', …)` avec
  `jobId` et `userId` pour `mail_logs` ; SMTP désactivé → `skipped` /
  `smtp_disabled` ; le titre est mis sur une seule ligne et le chemin interne
  devient une URL absolue du Space ;
- Telegram, Slack, Discord : transport Core, timeout, pas de redirection ;
- ntfy : POST sur l’URL du topic, `Title` et `Click`, jeton éventuel en
  `Authorization: Bearer` ;
- webhook générique : GET ou POST selon `config.method`, corps et URL rendus
  avec les placeholders, en-tête `Authorization` éventuel ;
- ntfy et webhook générique passent par la garde de destination publique et
  épinglent la résolution DNS ;
- un secret illisible donne `failed` / `secret_invalid`, un webhook refusé
  `failed` / `http_error` ; un refus de destination donne `address_refused` ou
  `dns_failed`, un corps rendu invalide `invalid_template`. Le code seul est
  journalisé, jamais le secret, le message ni le corps distant.

`notification_deliveries` est un historique : `channel_id` n’a pas de clé
étrangère, une livraison survit à la suppression de la connexion. `data`
contient un code, éventuellement un statut HTTP, jamais l’adresse email ni le
webhook. Les index servent le diagnostic par statut, par canal et par Space.

## API des préférences et composant

Les routes personnelles complètent `/notifications/api` :

| Route | Méthode | Rôle |
| --- | --- | --- |
| `/notifications/api/preferences` | GET | Matrice effective ; purge les canaux interdits |
| `/notifications/api/preferences/save` | POST | Enregistre la matrice (`rows`, JSON) |
| `/notifications/api/preferences/connections/save` | POST | Crée ou modifie une connexion (`data`, JSON) |
| `/notifications/api/preferences/connections/delete` | POST | Supprime une connexion (`id`) |
| `/notifications/api/preferences/test` | POST | Teste une connexion (`id`) |

Le compte vient de la session. Les POST utilisent le jeton CSRF commun et les
réponses sont `private, no-store`. Un compte ne peut ni lire, ni modifier, ni
tester la connexion d’un autre. L’email global se teste vers l’adresse du
compte.

Le composant d’éditeur de page `core.notification-preferences` (libellé
« Préférences de notifications », catégorie « Compte ») monte le composant
public `core/notification-preferences`, enregistré dans le registre public.
Pour un visiteur non connecté, il affiche une invitation ; sinon il charge la
matrice, propose les cases « Mes actions » / « Actions des autres », le CRUD
des connexions Telegram, Slack, Discord, ntfy et webhook générique, le test d’envoi et la colonne email
globale. L’adresse email n’est pas modifiable dans cet écran.

## Boîte de réception et cloche

L’API personnelle est servie sous `/notifications/api` :

| Route | Méthode | Rôle |
| --- | --- | --- |
| `/notifications/api` | GET | Liste paginée par keyset (`before`, `beforeId`, `limit`) et compteurs |
| `/notifications/api/count` | GET | Compteurs seuls, relus par le badge |
| `/notifications/api/seen` | POST | Marque comme vues les notifications affichées (`ids`) |
| `/notifications/api/handled` | POST | Marque une notification comme traitée (`id`) |
| `/notifications/api/handled-all` | POST | Marque toutes les notifications du compte comme traitées |

Toutes ces lectures et marquages filtrent `ui = 1` : une notification masquée
par la préférence UI reste en base pour ses livraisons, mais n’apparaît ni dans
la liste, ni dans le badge, ni dans « Tout marquer comme traité ».

Le compte vient de la session, jamais d’un paramètre. Les lectures ne portent
pas de transaction ; les mutations en gardent une. Une notification d’un autre
compte ne se lit ni ne se modifie. Les index de la boîte filtrent `user_id`
puis `ui` : `(user_id, ui, created_at, id)` pour la liste et le keyset,
`(user_id, ui, seen_date)` pour le badge et le marquage vu, et
`(user_id, ui, handled_date, id)` pour les non-traitées et « Tout marquer
comme traité ».

La template principale porte trois options : `notification_bell_enabled`
(défaut vrai), `notification_preferences_menu_item_id` et
`notification_bell_icon`. La cloche n’est montée que pour un visiteur
connecté. Une valeur absente vaut `true`, pour que les Spaces existants la
reçoivent sans migration de leur configuration. Le panneau affiche tous les
Spaces, avec le titre du Space de chaque ligne ; il marque comme vues les
notifications affichées et propose « Tout marquer comme traité ». Les lignes
non lues (dont `handled_date` est vide) portent une puce pleine, retirée au
clic ou après cette action. Le bouton occupe la hauteur du header et reprend
les couleurs de survol du menu ; sur mobile, le panneau se rattache au header
pour ne pas déborder.

`notification_preferences_menu_item_id` désigne l’élément de menu de la page
qui contient le composant **Préférences de notifications**. Quand il est
défini, le panneau affiche en pied le lien « Gérer mes préférences de
notification ». L’URL est résolue dans le contexte du Space et de la langue
courants par `MenuRouteHelper::getUrlForContext()`, via
`MenuHelper::getPublicUrlFromMenuItem()` : un élément non publié, masqué dans
cette langue ou protégé par un rôle que le visiteur n’a pas ne produit aucun
lien. Le catalogue ne propose que les éléments du Space configuré, et
`assertConfigSubmissionAllowed()` refuse un identifiant d’un autre Space.

## Administration du journal

La permission `SYS_EVENT_READ` est vérifiée **par Space**. Elle est ajoutée au
seul rôle Root par `Mig_1_1_18`, n'est pas `RoleCrudManageable` et hérite comme
les autres permissions : un droit accordé sur un Space parent vaut pour ses
descendants. La page n'est pas un onglet du shell Système ; c'est une page
d'administration dédiée, accessible depuis le menu si la session possède le
droit sur au moins un Space.

La page `/administrator#/journal` anime deux onglets :

- **Événements** : filtres Space, type, catégorie, acteur et date ; liste
  paginée avec le texte d'une notification, détail en lecture seule avec la
  charge utile JSON et catalogue des définitions ;
- **Livraisons** : filtres Space, canal, statut et date ; liste paginée avec le
  texte envoyé affiché brut (le HTML reste du texte, jamais rendu), le code
  stable et le statut HTTP, sans aucune relance.

API, réservée à la session administrative et contrôlée dans `WFAdminJournal` :

| Route | Méthode | Rôle |
| --- | --- | --- |
| `/administrator/api/journal` | GET | Spaces autorisés et catalogue des définitions |
| `/administrator/api/journal/events` | GET | Liste filtrée et paginée |
| `/administrator/api/journal/events/{id}` | GET | Détail d'un événement |
| `/administrator/api/journal/deliveries` | GET | Liste filtrée et paginée |

Le texte de la liste est celui d'une notification de l'événement, choisi de
préférence chez un destinataire autre que l'acteur (`bodyOthers`), avec repli
sur le corps de l'acteur s'il est le seul destinataire. Il est affiché brut,
comme celui des livraisons : un corps HTML reste du texte et n'est jamais rendu.
Les listes ne renvoient pas la charge utile complète ; le détail d'un événement
est une lecture ciblée qui recharge son Space avant de vérifier le droit. Une
ligne d'un Space non autorisé est refusée, comme un filtre sur ce Space. Le
payload du job de fan-out reste visible uniquement dans l'administration des
jobs, réservée à ROOT.

## Lots du chantier

| Lot | Contenu |
| --- | --- |
| 2 | Livré : `notifications`, `NotificationFanoutListener`, job `core.notification_fanout`, cloche, panneau |
| 3 | Livré : connexions, préférences, livraisons, job `core.notification_delivery`, email, Telegram, Slack, Discord, composant d’éditeur de page et purge des canaux interdits |
| 4 | Livré : page d’administration « Journal », `SYS_EVENT_READ`, rétention des notifications et livraisons, monitoring et tests de sécurité |
| 5 | Livré : canaux `ntfy` et webhook générique, permission `NOTIFICATION_CHANNEL_WEBHOOK` (`Mig_1_1_19`), garde de destination publique et rendu des placeholders |

## Vérifications

```bash
./docker/dev/php.sh releases/vdev/vendor/bin/phpunit \
  --configuration releases/vdev/phpunit.xml \
  tests/Unit/Plugins/Core/Event tests/Unit/Plugins/Core/Notification \
  tests/Unit/Plugins/Core/Acl

./docker/dev/php.sh releases/vdev/vendor/bin/phpunit \
  --configuration releases/vdev/phpunit.xml \
  tests/Integration/AclUserResolverIntegrationTest.php \
  tests/Integration/EventEmissionIntegrationTest.php \
  tests/Integration/EventLogIntegrationTest.php \
  tests/Integration/NotificationFanoutIntegrationTest.php \
  tests/Integration/NotificationInboxIntegrationTest.php \
  tests/Integration/NotificationDeliveryIntegrationTest.php \
  tests/Integration/NotificationPreferencesIntegrationTest.php \
  tests/Integration/NotificationExtensionChannelIntegrationTest.php \
  tests/Integration/NotificationBuiltInChannelIntegrationTest.php \
  tests/Integration/JournalAdminIntegrationTest.php \
  tests/Integration/NotificationRetentionIntegrationTest.php
```

Les tests unitaires couvrent les validations de définitions (dont le thème
`uiPreferencesGroup`), la charge utile, les chemins internes, les registres,
l’ordre et la criticité des écouteurs, la
profondeur, le calcul du lien, les canaux intégrés, leurs longueurs et leur
permission, la classe d’envoi d’un canal d’extension, le rendu des placeholders,
la garde d’adresse publique, le contrôle de permission au Space
principal, la spécification d’audience (liste directe sans SQL, délégation avec
la limite reçue, plafond ramené à 1) et le contrat de refus du resolver
(`limit`, permission mal formée, périmètre invalide sans accès SQL).

Les tests d’intégration couvrent l’écriture transactionnelle du journal,
`log = false`, l’annulation par rollback, la purge par Space et par date, la
résolution d’audience (héritage Space, héritage groupe, comptes bloqués et de
service, borne finale, droit global/type/instance) et l’émission des
événements de rôle à travers l’API d’administration, l’émission sans routes
d’un run d’automatisation et les attributions précises sur les groupes
personnels. Le fan-out est couvert de bout en bout : journal, job enfilé,
création par destinataire, textes self/others, rejeu idempotent, comptes
bloqués et de service, acteur exclu, événement purgé ou définition non
notifiable. La boîte couvre la pagination par keyset, les compteurs, le
marquage vu/traité et le refus des notifications d’un autre compte. Les
préférences couvrent les défauts, les connexions, le masquage UI, le champ
`ui_group` et le refus d’une connexion d’un autre compte ; les canaux
d’extension couvrent le
formulaire déclaratif, le secret chiffré et le test d’envoi. La page Journal
couvre le contexte, les filtres, le détail et le refus d’un Space non autorisé ;
les canaux intégrés couvrent le topic ntfy chiffré, le modèle de webhook, le
refus sans permission et la purge d’une connexion devenue interdite ; la
rétention couvre `0`, les notifications et les livraisons par date. Les tests
d’intégration nécessitent une base préparée avec
`tools/test_db_prepare.php --reset` après une migration.
