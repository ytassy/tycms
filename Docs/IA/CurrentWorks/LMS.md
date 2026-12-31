# Chantier LMS

Conception de l’extension installée `plg_lms`, qui remplace l’ancien composant
Joomla `com_tylms`, son module de navigation `mod_ty_lms_nav` et l’addon SP Page
Builder `tylmscourses`. L’extension n’est pas une extension Core : elle vit sous
`src/extensions/plugins/Lms` et sera distribuée par le catalogue d’extensions.

Les anciens codes de référence sont dans `0_ressources/LMS/` :

- `com_tylms/administrator/sql/install.mysql.utf8.sql` pour le schéma ;
- `com_tylms/administrator/config.xml` pour les réglages ;
- `com_tylms/site/src/View/Lesson` et `site/tmpl/lesson` pour la page de leçon ;
- `site/src/Helper/LmsHelper.php`, `LmsLessonFormatterHelper.php` et
  `LmsLessonFormatterHelperSectionBuilder.php` pour le chargement et le rendu ;
- `mod_ty_lms_nav` pour la navigation ;
- `tylmscourses` pour la liste des cours de l’éditeur.

**Statut : conception validée, lots 1A à 1C livrés.** Le dépôt contient
l’extension, ses pages d’administration, le canevas « Liste des cours » et la
vue de configuration.
Les lots 0A (titre et fil d’Ariane) et 0C (redirections d’URL) sont livrés dans
Core. Les lots 1A, 1B et 1C livrent le socle de l’extension, le catalogue et
les parcours : tables, permissions, catégories à deux niveaux, cours,
publications multi-Spaces, topics, leçons et validations préalables. Les
composants Vue sont des pages du shell admin, regroupées dans la section
« LMS » de sa barre latérale, avec une route par écran. Aucun écran autonome
ni type de menu public n’est conservé. Aucune page cours/leçon publique n’est
encore exposée.

## 1. Objectif et périmètre

L’objectif est de retrouver les usages de l’ancien LMS dans TyCMS, sans recopier
Joomla :

- un catalogue de formations organisé en catégories, cours, topics et leçons ;
- des cours visibles dans un ou plusieurs Spaces ;
- des leçons dont le contenu est édité dans les pages LMS du shell : texte riche en V1,
  éditeur de pages en V2 ;
- un accès gratuit éventuellement réservé à un rôle, ou payant conditionné par
  une commande ;
- un fil d’Ariane configurable, affiché par la template ;
- une reprise des données Joomla par un outil idempotent, avec redirections.

### 1.1 Décisions retenues

| Sujet | Décision |
| --- | --- |
| Type d’extension | Extension installée `plg_lms`, dossier `Lms`, jamais une extension Core. |
| Catégories | Une seule table, deux niveaux maximum : catégorie racine puis sous-catégorie. |
| Espace | Chaque cours a un Space propriétaire qui porte les droits. Il peut être publié dans d’autres Spaces. |
| Langues | Une entrée par cours, catégorie ou leçon, avec des champs localisés. |
| Contenu des leçons | Texte riche localisé en V1. Le type de contenu `rich_text` ou `page` est prévu ; l’option Page est reportée en V2, avec l’éditeur de page et des pages gérées. |
| Pages publiques | Routes dédiées de l’extension pour la fiche cours et la leçon ; la liste des cours reste un composant de page. |
| Fil d’Ariane | Configuration sur la catégorie racine : une entrée de menu « programme » puis les niveaux cours / topic / leçon à afficher. |
| Accès | Cours gratuit, éventuellement réservé à un rôle ; cours payant, accessible avec une commande. Pas de paiement en ligne en V1. |
| Migration | Outil CLI idempotent, mode simulation, conservation des identifiants Joomla dans des colonnes `legacy_id`. |
| Redirections | Système générique dans Core, alimenté par l’import, sans table ni règle codée en dur dans LMS. |
| Visites | Travail séparé, en dernier lot, avec un dataset Dataviz inspiré des anciennes API. |

La capture de production confirme la hiérarchie du fil d’Ariane :
« Revenir au programme > 1 - Les fondamentaux > Nourrir la vie (Yang Sheng) ».
Dans cet exemple, « 1 - Les fondamentaux » est le cours et « Nourrir la vie »
la leçon. La catégorie n’est pas affichée comme un niveau du fil ; elle porte la
configuration du fil (menu racine et niveaux à afficher).

### 1.2 Fonctions abandonnées, remplacées ou reportées

- **EPUB** : aucune table, licence ou génération en V1/V1+. Le sujet est
  reporté en V2, sans engagement de reprise.
- **IA** : aucun correcteur ou appel IA propre au LMS en V1/V1+. Le correcteur
  orthographique du composant global de texte riche reste la seule assistance
  active ; toute IA propre au LMS est reportée en V2.
- **Achats en ligne** : pas de Stripe, PayPal ou autre prestataire en V1. La
  table des commandes et l’import des anciennes commandes sont conservés.
- **Niveaux d’accès Joomla** : la valeur `access` de Joomla n’est pas reprise
  comme telle ; les droits suivent les rôles du Space. La première conception ne
  conservait qu’un rôle au niveau de la publication du cours, ce qui interdisait de
  réserver quelques leçons dans un cours ouvert. Un rôle facultatif par topic et par
  leçon a donc été ajouté (§ 3.4, § 3.5, § 7.1).
- Les marqueurs `[TEXT_AL]` et `/**al**/` : remplacés par la visibilité par rôle des
  composants et des lignes de page.
- **`[SECTION_BUILDER]`** : remplacé par les composants Core Tabs et Accordéon ;
  aucun moteur de sections propre au LMS n’est repris.
- **`[PAGE]`, `[MODULE]`** : pas d’inclusion de page ou de module dans une
  leçon. Les blocs utiles deviennent des composants de page.
- **Quizz PHP de l’ancien composant** : remplacés par `plg_form` si un
  questionnaire est nécessaire ; aucun moteur de quizz LMS parallèle.
- **`in_epub`, `epub_templates`, `epub_licenses`, `objects_backups`** : tables
  supprimées du modèle cible.
- **`checked_out`, `language`, `access`** : colonnes Joomla inutiles ; les
  droits, la langue et le verrouillage suivent les contrats TyCMS.
- **Module `mod_ty_lms_nav`** : non porté. Le fil d’Ariane est rendu par la
  template et les liens de retour par la page cours ou le fil.

### 1.3 Décisions ajoutées après la première revue

1. **Interface d’administration** : pages LMS intégrées au shell admin, dans
   une section **LMS** de sa barre latérale, via `registerAdminPage()`. Pas
   d’écran autonome ni de type de menu public (§ 4.5).
2. **Rôle d’un cours gratuit** : facultatif. Vide signifie accès public ;
   renseigné signifie accès réservé au rôle (§ 7.2).
3. **Contenu des leçons** : texte riche en V1, avec `plg_lms__EDIT` seul. Le
   choix `content_type = page` est prévu et stocké, mais l’option Page n’est
   pas implémentée en V1 (§ 6).
4. **Traductions Joomla** : table de correspondance fournie à l’import pour
   fusionner les entrées d’une même formation (§ 9.3).
5. **Fonctions avancées** : la liste est répartie entre V1, V1+ et V2 au
   § 10.3. L’option Page, le PDF, les quizz/diplômes, Stripe, EPUB/IA, le SEO
   avancé et les auteurs par cours sont en V2.

## 2. Architecture de l’extension

```text
src/extensions/plugins/Lms/
  Plugin.php                 # déclarations, migrations, permissions, pages
  Permissions.php            # plg_lms__VIEW, EDIT, ORDERS, ACCEPTANCES, ADMIN
  Migrations/                # schéma et données initiales
  Models/                    # ORM des entités LMS
  WF/                        # règles métier, ACL, transactions déléguées au runner
  Helpers/                   # lectures, rendu, import, URLs, fil d’Ariane
  Controllers/               # routes publiques, API d’administration, CLI
  Views/                     # pages HTML cours et leçon
  PageComponents/            # liste des cours, liens LMS, composants de contenu
  Console/                   # outil d’import Joomla
  frontend/                  # Vue ESM : configuration, écran admin, widgets publics
```

Les namespaces suivent le dossier : `YTassy\Tycms\Plugins\Lms\...`. L’extension
déclare :

- `coreOnRegisterPageComponents()` pour la liste des cours et les composants
  LMS ;
- `coreOnRegisterAclPermissions()` pour ses permissions ;
- `coreRegisterConfigForm()` pour les réglages par Space ;
- `getControllers()` pour les routes publiques et d’API ;
- `onRegisterRoutes()` si une convention de route publique le demande ;
- des pages du shell admin via `registerAdminPage()` du frontend, avec route,
  composant et section de barre latérale (§ 4.5) ;
- `_getMigrations()` et `uninstallExtension()`.

Les contrôleurs restent minces. Les WF portent les ACL et les règles métier.
Les helpers portent les requêtes et les transformations. Les migrations créent
les tables et accordent les permissions à ROOT. Les date/heure sont en UTC.

### 2.1 Permissions

| Permission | Usage |
| --- | --- |
| `plg_lms__VIEW` | Voir les pages LMS, les catégories, cours, topics et leçons du Space. |
| `plg_lms__EDIT` | Créer et modifier catégories, cours, topics et leçons. |
| `plg_lms__ORDERS` | Consulter et créer des commandes, changer leur statut. |
| `plg_lms__ACCEPTANCES` | Consulter les acceptations de leçons : compte, leçon et empreinte. |
| `plg_lms__ADMIN` | Réglages de l’extension et opérations sensibles. |

`EDIT` requiert `VIEW`, `ORDERS` requiert `VIEW`, `ACCEPTANCES` requiert `VIEW`
et `ADMIN` requiert `EDIT`. Les acceptations portent l’identité et l’adresse du
compte : leur consultation reste un droit distinct de `VIEW`, pour ne pas
exposer ces données personnelles à un profil qui consulte seulement le
catalogue. La page Paramètres réclame `ADMIN`.

ROOT reçoit les cinq permissions par la migration. Les autres rôles les
reçoivent manuellement dans leur Space. Les permissions restent globales au
Space : il n’y a pas d’ACL par cours dans la V1. Un cours est modifiable
seulement dans son Space propriétaire.

## 3. Modèle de données

Règles communes :

- `space_id` porte le Space réel de la ressource et une clé étrangère vers
  `spaces` ; les suppressions de Space restent explicites et contrôlées.
- Les textes localisés sont des objets JSON `{ "fr": "...", "en": "..." }`
  stockés dans des colonnes `json`, avec une chaîne simple acceptée pour une
  valeur commune. La projection est explicite au rendu ; une langue absente
  reste vide.
- Les identifiants Joomla sont conservés dans `legacy_id`, jamais utilisés
  comme clé primaire.
- `created`, `modified` et les dates métier sont en UTC.
- Les suppressions physiques sont réservées aux parcours explicites ; le statut
  `published` sert au retrait courant.

### 3.1 `lms_categories`

| Colonne | Type | Règle |
| --- | --- | --- |
| `id` | bigint unsigned | Clé primaire. |
| `space_id` | bigint unsigned | Space propriétaire, FK `spaces`. |
| `parent_id` | bigint unsigned null | Catégorie racine, FK `lms_categories`, suppression refusée si enfants. |
| `title` | json | Titre localisé, obligatoire. |
| `description` | json null | Description localisée facultative. |
| `slug` | varchar(191) null | Réservé aux futures pages de catégorie ; non utilisé par les routes V1. |
| `published` | tinyint(1) | Publication. |
| `ordering` | int | Ordre dans le parent. |
| `breadcrumb_menu_item_id` | bigint unsigned null | Entrée de menu « programme », uniquement sur une catégorie racine. |
| `breadcrumb_show_course` | tinyint(1) | Afficher le cours dans le fil. Défaut 1. |
| `breadcrumb_show_topic` | tinyint(1) | Afficher le topic dans le fil. Défaut 0. |
| `breadcrumb_show_lesson` | tinyint(1) | Afficher la leçon dans le fil. Défaut 1. |
| `legacy_id` | bigint unsigned null | Identifiant Joomla. |
| `created_by`, `created`, `modified_by`, `modified` | | Traçabilité. |

Règles :

- Une catégorie racine a `parent_id NULL`. Une sous-catégorie a un parent racine.
  Une sous-catégorie ne peut pas être parente. Le WF et le formulaire refusent
  un troisième niveau.
- La configuration du fil d’Ariane n’est lue que sur la catégorie racine ; une
  sous-catégorie hérite de sa racine. L’interface ne montre ces champs que sur
  une racine.
- Le menu référencé doit appartenir au même Space que la catégorie. La
  suppression du menu met la référence à `NULL`.
- Index : `(space_id, parent_id, ordering)` et `(space_id, published)`.

### 3.2 `lms_courses`

| Colonne | Type | Règle |
| --- | --- | --- |
| `id` | bigint unsigned | Clé primaire. |
| `space_id` | bigint unsigned | Space propriétaire et espace des droits d’édition. |
| `title` | json | Titre localisé. |
| `slug` | varchar(191) | Slug stable, unique par Space propriétaire. |
| `short_description` | json null | Accroche localisée, texte simple. |
| `description` | json null | Description riche localisée, purifiée à l’enregistrement. |
| `image` | varchar(500) null | Référence média du Space. |
| `video_url` | varchar(500) null | Vidéo de présentation facultative. |
| `price` | decimal(10,2) | `0` = cours gratuit ; valeur positive = cours payant. |
| `sale_price` | decimal(10,2) null | Prix affiché Promotion uniquement. |
| `currency` | char(3) | Devise d’affichage et de commande, défaut `EUR`. |
| `featured` | tinyint(1) | Mise en avant dans la liste. |
| `published` | tinyint(1) | Publication globale. |
| `ordering` | int | Ordre manuel de la liste. |
| `legacy_id` | bigint unsigned null | Identifiant Joomla. |
| `created_by`, `created`, `modified_by`, `modified` | | Traçabilité. |

Règles :

- `price > 0` définit un cours payant. `sale_price` ne change pas cette nature.
- L’image et la description sont purifiées et contrôlées avec les services
  médias du Core.
- Un cours ne porte pas directement `coursecategory_id` : sa ou ses catégories
  sont dans `lms_course_publications`.
- Index : `(space_id, published, ordering)`, unique `(space_id, slug)`.

### 3.3 `lms_course_publications`

| Colonne | Type | Règle |
| --- | --- | --- |
| `id` | bigint unsigned | Clé primaire. |
| `course_id` | bigint unsigned | FK `lms_courses`, cascade. |
| `space_id` | bigint unsigned | Space de publication, FK `spaces`. |
| `category_id` | bigint unsigned | Catégorie du Space de publication, FK `lms_categories`. |
| `access_role_id` | bigint unsigned null | Rôle gratuit requis, uniquement pour un cours gratuit. |
| `ordering` | int | Ordre dans la catégorie de publication. |
| `legacy_category_id` | bigint unsigned null | Ancienne catégorie Joomla, pour la migration. |
| `created`, `modified` | | Traçabilité. |

Règles :

- Unique `(course_id, space_id)`. Le Space propriétaire du cours doit toujours
  avoir une publication ; elle est créée avec le cours.
- La catégorie doit appartenir au Space de publication. Le rôle doit appartenir
  à ce Space ou à un de ses parents.
- Pour publier un cours dans un autre Space, l’éditeur doit détenir
  `plg_lms__EDIT` dans le Space propriétaire **et** dans le Space cible, ou être
  ROOT. Cela évite d’injecter un cours dans le catalogue d’un autre Space.
- Un cours payant n’utilise pas `access_role_id` : la commande est la seule
  condition. Le formulaire masque le rôle quand le cours est payant.
- La suppression d’une catégorie est refusée tant qu’une publication la
  référence ; le WF propose de déplacer le cours.
- Index : `(space_id, category_id, ordering)`, `(course_id)`.

### 3.4 `lms_topics`

| Colonne | Type | Règle |
| --- | --- | --- |
| `id` | bigint unsigned | Clé primaire. |
| `course_id` | bigint unsigned | FK `lms_courses`, cascade contrôlée. |
| `title` | json | Titre localisé. |
| `description` | json null | Description localisée facultative. |
| `access_role_id` | bigint unsigned null | Rôle requis pour voir le topic et ses leçons, dans le Space propriétaire du cours ; FK `acl_roles`. |
| `published` | tinyint(1) | Publication. |
| `ordering` | int | Ordre dans le cours. |
| `legacy_id` | bigint unsigned null | Identifiant Joomla. |
| `created_by`, `created`, `modified_by`, `modified` | | Traçabilité. |

Index `(course_id, ordering)`. Un topic ne peut pas être déplacé vers un autre
cours sans déplacer ses leçons ; l’opération est contrôlée par le WF.

### 3.5 `lms_lessons`

| Colonne | Type | Règle |
| --- | --- | --- |
| `id` | bigint unsigned | Clé primaire. |
| `course_id` | bigint unsigned | FK `lms_courses`. |
| `topic_id` | bigint unsigned | FK `lms_topics`, doit appartenir au même cours. |
| `title` | json | Titre localisé. |
| `slug` | varchar(191) | Slug stable, unique dans le cours. |
| `content_type` | enum(`rich_text`,`page`) | Type de contenu ; défaut `rich_text`. L’option `page` est prévue mais refusée à la publication en V1. |
| `content` | json null | Contenu HTML localisé pour `rich_text`, purifié à l’enregistrement. |
| `page_id` | bigint unsigned null | Page TyCMS du contenu, réservée à `content_type = 'page'` ; FK `pages`, `ON DELETE SET NULL`. |
| `video_url` | varchar(500) null | Média principal facultatif, rendu par le lecteur Core. |
| `lesson_type` | enum(`free`,`paid`) | Aperçu gratuit ou leçon payante ; défaut `free`. |
| `access_role_id` | bigint unsigned null | Rôle requis pour voir la leçon, dans le Space propriétaire du cours ; FK `acl_roles`. |
| `required_lesson_ids` | json null | Liste de leçons à accepter avant d’ouvrir celle-ci. |
| `in_all_lessons` | tinyint(1) | Inclure dans l’impression de tout le cours ; défaut 1. |
| `published` | tinyint(1) | Publication. |
| `ordering` | int | Ordre dans le topic. |
| `legacy_id` | bigint unsigned null | Identifiant Joomla. |
| `created_by`, `created`, `modified_by`, `modified` | | Traçabilité. |

Règles :

- Pour `rich_text`, le contenu localisé est stocké dans `content` et purifié
  avec le sanitizer commun avant l’enregistrement. Sa taille est bornée comme
  celle d’un champ de texte riche.
- Pour `page`, la leçon doit avoir une page publiée du même Space propriétaire.
  Ce mode n’est pas implémenté en V1 : une leçon `page` ne peut pas être
  publiée tant que le lot Page n’est pas livré. La valeur est conservée pour
  éviter une migration de schéma plus tard.
- `required_lesson_ids` est borné (50 maximum), refuse l’auto-référence et les
  identifiants inexistants. Les cycles ne sont pas détectés en V1 ; ils rendent
  les leçons concernées inaccessibles et sont signalés comme limite.
- Une leçon ne peut pas changer de cours sans changer de topic ; le WF valide
  l’appartenance.
- Index `(course_id, topic_id, ordering)`, `(course_id, published, ordering)`,
  unique `(course_id, slug)`.

### 3.6 `lms_lesson_progress`

| Colonne | Type | Règle |
| --- | --- | --- |
| `id` | bigint unsigned | Clé primaire. |
| `user_id` | bigint unsigned | FK `users`, cascade. |
| `lesson_id` | bigint unsigned | FK `lms_lessons`, cascade. |
| `status` | tinyint | 1 = validée. L’absence de ligne signifie non commencée. |
| `completed_at` | datetime null | Date de validation. |
| `created`, `updated` | | Traçabilité. |

Unique `(user_id, lesson_id)`. La progression est partagée entre les Spaces :
elle porte sur la leçon, pas sur la publication. L’état « leçon modifiée depuis
la validation » n’est pas écrit en base. Il est calculé en comparant
`completed_at` avec la dernière modification de la leçon et de son contenu. Cette
décision supprime la mise à jour en masse des statuts de l’ancien
`markAsUpdated()`.

### 3.7 `lms_lesson_acceptances`

| Colonne | Type | Règle |
| --- | --- | --- |
| `id` | bigint unsigned | Clé primaire. |
| `user_id` | bigint unsigned | FK `users`, cascade. |
| `lesson_id` | bigint unsigned | FK `lms_lessons`, cascade. |
| `accepted_at` | datetime | Date de l’acceptation. |
| `content_hash` | char(64) null | Empreinte du contenu accepté, sans en conserver le texte. |
| `ip_hash` | char(64) null | Empreinte salée de l’IP, pour la preuve technique. |
| `user_agent` | varchar(255) null | Agent utilisateur tronqué. |
| `data` | json null | Contexte minimal éventuel, sans contenu de leçon. |

Unique `(user_id, lesson_id)`. L’ancien code stockait une copie complète du
texte de la leçon ; elle n’est pas reprise, pour limiter les données
personnelles et le poids. Une acceptation ne se supprime pas lors d’une
modification de la leçon : elle prouve l’acceptation d’une version identifiée
par `content_hash`.

### 3.8 `lms_orders`

| Colonne | Type | Règle |
| --- | --- | --- |
| `id` | bigint unsigned | Clé primaire. |
| `space_id` | bigint unsigned | Space d’achat, pour les droits et les états. |
| `user_id` | bigint unsigned null | Compte acheteur, FK `users`, `ON DELETE SET NULL`. |
| `buyer_email` | varchar(191) null | Adresse au moment de la commande, pour l’historique. |
| `course_id` | bigint unsigned | FK `lms_courses`, suppression refusée si commandes. |
| `status` | enum(`pending`,`paid`,`refunded`,`canceled`) | Seul `paid` accorde l’accès. |
| `amount` | decimal(10,2) | Montant payé ou attendu. |
| `currency` | char(3) | Devise. |
| `discount_code` | varchar(100) null | Code de réduction. |
| `discount_amount` | decimal(10,2) null | Montant de la réduction. |
| `provider` | varchar(50) null | Prestataire futur ; vide pour une commande manuelle. |
| `provider_ref` | varchar(191) null | Référence du prestataire, sans donnée de carte. |
| `invoice_ref` | varchar(191) null | Référence de facture. |
| `paid_at` | datetime null | Date de paiement. |
| `access_until` | datetime null | Fin d’accès facultative ; `NULL` = accès permanent. |
| `note` | text null | Note interne, sans secret. |
| `legacy_id` | bigint unsigned null | Identifiant Joomla. |
| `created_by`, `created`, `modified_by`, `modified` | | Traçabilité. |

Règles :

- Aucune donnée de carte, aucun jeton de paiement en clair.
- Une commande `paid` avec `access_until NULL` ou futur accorde l’accès au cours,
  dans tous les Spaces où il est publié. Un remboursement ou une annulation
  retire l’accès.
- Une commande payante ne se supprime pas : elle change de statut. Le cours
  concerné ne peut pas être supprimé physiquement.
- Index `(course_id, user_id, status)`, `(user_id, created)`, `(space_id, status)`.

### 3.9 `lms_lesson_views` — lot 6

Table de journal brut, séparée de la progression :

- `id`, `space_id`, `course_id`, `lesson_id`, `user_id` (compte connecté),
  `viewed_at`, `viewed_date` générée, `source` ;
- une ligne par utilisateur et par leçon et par jour, pour limiter le volume ;
- aucune IP, aucun contenu de leçon ;
- rétention configurable et purge par CRON dans le lot 6 ;
- dataset Dataviz `lms.lesson_views` avec comptages par cours, leçon, jour et
  Space. Le dataset ne remplace pas la progression.

### 3.10 Tables abandonnées

`ty_lms_epub_licenses`, `ty_lms_epub_templates`, les tables `ty_survey` et
`ty_survey_history`, `ty_lms_objects_backups`, `ty_lms_lesson_view` et
`ty_lms_lesson_view_log` ne sont pas recréées telles quelles. Les commandes,
acceptations et progressions sont reprises dans les tables ci-dessus. Les quizz
passent par `plg_form`.

### 3.11 Cycle de vie et suppressions

- Un cours ou une leçon se retire par `published = 0` ; les pages publiques
  répondent 404 ou masquent la ressource.
- La suppression définitive d’un cours est un parcours explicite, avec
  confirmation et contrôle des commandes. Elle supprime topics et leçons, et
  leurs textes riches. Si l’option Page est active, les pages gérées sont
  traitées dans le même parcours.
- En V1, la suppression d’une leçon supprime son texte riche. Avec l’option
  Page, la page gérée reste masquée jusqu’à la suppression définitive, qui la
  supprime si aucun autre élément ne la référence.
- ROOT seul peut désinstaller l’extension ; `uninstallExtension()` supprime les
  tables LMS, ses textes riches, ses pages gérées éventuelles, sa configuration
  et ses permissions, après confirmation du parcours Core.

## 4. Contrats à ajouter dans Core et dans les templates

### 4.1 Titre et fil d’Ariane

Il n’existe aujourd’hui aucun fil d’Ariane dans TyCMS. La template Main affiche
seulement le `page_title` de l’entrée de menu courante. Une route d’extension
n’a pas d’entrée de menu courante : elle a donc besoin d’un titre et d’un fil
transmis avec la réponse.

Contrat livré, compatible avec l’existant :

```text
Core\ExtensionApi\V1\Template\BreadcrumbItem
  label : string
  url   : ?string      (interne, null pour l’élément courant)

Core\ExtensionApi\V1\Template\Breadcrumb
  items : list<BreadcrumbItem>   (10 maximum)
```

- `ContentTemplate` accepte deux paramètres facultatifs à la fin de son
  constructeur : `?string $title = null` et `?Breadcrumb $breadcrumb = null`.
  Le reste du constructeur ne change pas.
- `BaseController::renderAndGetTemplateResponse()` peut aussi accepter ces deux
  valeurs pour une réponse construite à partir d’une chaîne ou d’un
  `PageRenderResult`. La signature actuelle reste valide.
- Le rendu appartient à la template, pas à Core. MainTemplate expose
  `renderBreadcrumb()` : il échappe les libellés, marque le dernier élément
  avec `aria-current="page"` et produit le balisage du sous-header. Une autre
  template peut l’ignorer ou produire un balisage différent. Core ne transporte
  que les données.
- MainTemplate lit `$content->title` et `$content->breadcrumb` dans `base.php`.
  Le sous-header est rendu dès qu’un titre ou un fil existe. Le `<h1>` utilise
  le titre du contenu, sinon le `page_title` du menu. Le titre du navigateur
  utilise le titre du contenu quand il existe, sinon celui du menu ou du Space.
- Les URL du fil doivent être internes et commencer par `/`. Elles sont
  validées à la construction de `BreadcrumbItem` ; le renderer de la template
  échappe à nouveau le libellé et l’URL avant insertion.
- Aucun fil d’Ariane n’est déduit automatiquement des menus pour les pages
  ordinaires dans ce lot : le contrat est opt-in. Une généralisation aux pages
  de menu pourra être décidée séparément.

Le fil LMS est construit par l’extension puis transmis dans `ContentTemplate`.
La template ne connaît ni les catégories ni les cours.

### 4.2 Pages gérées par une extension — option Page, V2

Cette section ne concerne pas la V1 en texte riche. Elle prépare l’option
`content_type = page` et le moment où une leçon utilisera l’éditeur de page.

Une page de leçon ne doit pas apparaître dans l’écran **Pages**, ni être
proposée comme cible de menu ou de pied de page. Le champ existant
`pages.user_defined` ne suffit pas : il distingue les pages système des pages
utilisateur, mais ne permet pas de retrouver l’extension propriétaire ni de
filtrer les sélecteurs sans ambiguïté.

Proposition pour ce lot futur :

- Migration Core : ajouter `pages.managed_by varchar(100) NULL` avec index.
  `NULL` = page ordinaire ; `plg_lms` = page gérée par le LMS.
- `PageHelper::savePage()` accepte un propriétaire géré optionnel, utilisé
  seulement par du code d’extension de confiance. L’API d’administration ne
  transmet jamais `managed_by` depuis le navigateur.
- L’écran **Pages** filtre `managed_by IS NULL`. Les pages gérées ne sont pas
  listées, mais restent lisibles par identifiant pour l’éditeur.
- Les catalogues `catalog.core_page_item` et `catalog.core_all_page_item`
  excluent les pages gérées : elles ne peuvent pas devenir une entrée de menu
  ou un pied de page.
- `PageHelper::getPage()` reste accessible par identifiant pour le rendu LMS.
- L’éditeur de page accepte un lien profond
  `/administrator/pages?page=<id>&return=<url-interne>` : il ouvre directement
  la page, et le bouton « Liste » revient à l’URL de retour si elle est
  autorisée. L’URL de retour doit être interne et commencer par
  `/administrator/`.
- La création d’une leçon `page` crée sa page gérée, avec un document v3
  initial et un nom technique lisible.
- Les pages gérées sont supprimées par le parcours de l’extension
  propriétaire, pas par la corbeille Pages.

Le point non résolu reste l’autorisation d’écriture : `WFPage::save()` exige
`PAGE_CRUD`. Pour que `plg_lms__EDIT` suffise, il faut un contrat Core
d’édition de page gérée, avec un contrôle du Space réel, de l’extension
propriétaire, de la révision, de la purification et de l’historique. Ce
contrat n’existe pas aujourd’hui et ne doit pas être improvisé dans le
contrôleur LMS.

Si ce contrat est refusé, la solution de repli est de réutiliser
`user_defined = 0` et de filtrer l’écran Pages dessus. Elle est moins précise :
elle ne distingue pas les pages système du Core des pages d’une extension et
oblige à des conventions fragiles.

### 4.3 Routes publiques d’extension et langue

Les routes de menu sont enregistrées sous `/{locale}/...`. Les routes de
contrôleur sont enregistrées sans préfixe. Pour éviter un nouveau contrat de
routeur, la convention suivante suffit :

- une route publique d’extension déclare `{locale}` comme premier segment et
  une contrainte de format (`[a-z]{2,3}(?:-[a-z0-9]{2,8})?`) ;
- le WF vérifie que `locale` correspond à la langue publique active du Space
  courant ; sinon 404 ;
- les URL sont construites avec le routeur et incluent la langue ;
- les anciens chemins sans préfixe passent par le système de redirections.

Exemple :

```text
GET /{locale}/lms/course/{courseId}/{slug}
GET /{locale}/lms/lesson/{lessonId}/{slug}
```

Cette convention n’ajoute aucune dépendance du routeur framework vers Core.
Elle doit être documentée dans le guide des contrôleurs pour les extensions.

### 4.4 Redirections génériques

Le système est générique et vit dans Core. LMS ne code aucune redirection.

Table `redirects` (livrée) :

| Colonne | Type | Règle |
| --- | --- | --- |
| `id` | bigint unsigned | Clé primaire. |
| `space_id` | bigint unsigned | Space de la redirection. |
| `source_path` | varchar(1024) | Chemin source, query incluse. |
| `source_hash` | char(64) | SHA-256 du chemin normalisé, pour l’unicité. |
| `target_path` | varchar(1024) | Destination interne. |
| `status_code` | smallint | 301 ou 302. |
| `active` | tinyint(1) | Activation. |
| `hits` | bigint unsigned | Compteur. |
| `last_hit_at` | datetime null | Dernier accès. |
| `created_by`, `created`, `modified_by`, `modified` | | Traçabilité. |

Unique `(space_id, source_hash)`. Index `(space_id, active)`.

Résolution :

- après l’échec de la résolution d’une route, et pour `GET`/`HEAD` seulement,
  Core cherche une redirection active pour le Space courant et le chemin
  demandé (path + query) ;
- une redirection trouvée répond 301/302 ; aucune redirection n’est enchaînée ;
- une route active gagne toujours : une redirection ne masque pas une page
  existante ;
- la destination doit être interne (`/...`), sans schéma, hôte, `//`, `\`,
  caractère de contrôle ni CRLF ; aucune redirection ouverte ;
- une seule requête SQL indexée par chemin ; pas de log par hit, seulement
  compteurs et erreurs de configuration ;
- l’onglet **Redirections** de l’écran **Système** permet de lister, créer,
  modifier, activer/désactiver et supprimer les redirections d’un Space. La permission
  `REDIRECT_MANAGE` est accordée à ROOT par défaut ; le WF vérifie le Space
  réel. Le contrat d’usage est dans [Redirections](../../REDIRECTS.md).

L’import Joomla alimente cette table (§ 9). Il ne modifie pas la table à la
main dans le code.

### 4.5 Pages LMS dans le shell d’administration

Les écrans LMS sont des **pages du shell d’administration**. Les composants Vue
sont montés dans la zone de contenu du shell, sous la barre latérale commune ;
ils ne disposent ni d’un en-tête ni d’une navigation propres. L’écran autonome
`/administrator/lms` et son contrôleur ont été supprimés : il n’y a ni
redirection ni double mode.

Le contrat `registerAdminPage()` du frontend permet à une extension de déclarer
un composant, une route et une section de barre latérale. Le shell ajoute la
route au routeur, filtre la section par permission et par extension chargée,
puis monte le composant. Le contrôleur/WF de la page conserve son ACL serveur ;
l’affichage n’est jamais une autorisation.

Contrat des pages :

- section « LMS » : Catégories, Cours, Topics, Leçons, Commandes, Prérequis et
  Paramètres ;
- routes de fragment : `/administrator#/lms/categories`,
  `#/lms/courses`, `#/lms/topics`, `#/lms/lessons`, `#/lms/orders`,
  `#/lms/acceptances`, `#/lms/settings` ;
- éditeur de leçon : `#/lms/lessons/new` et `#/lms/lessons/{id}`, routes
  masquées de la barre latérale ;
- accès aux pages filtré par `plg_lms__VIEW`, `plg_lms__ORDERS` pour
  Commandes, `plg_lms__ACCEPTANCES` pour Prérequis et `plg_lms__ADMIN` pour
  Paramètres ; le contrôleur API et le WF refont le contrôle ;
- composants réutilisés : `LmsCatalogue` (section catégories/cours),
  `LmsTopicsPage`, `LmsLessonsPage`, `LmsLessonEditorPage`, `LmsOrdersPage`,
  `LmsAcceptancesPage`, `LmsSettingsPage` ;
- l’API d’administration reste sous `/administrator/api/lms` ;
- réutilisation du mixin, des stores, des modales, des tableaux et du client
  API du Core ;
- la vue de configuration de l’extension explique que les pages sont dans la
  section LMS du shell.

L’extension ne déclare ni type de menu public ni page autonome. Le shell admin
reste seul responsable de la navigation ; le contrat de page pourra être étendu
sans changer les API ni les WF.

### 4.6 Dataset des visites

Aucun contrat Core n’est nécessaire : `plg_dataviz` expose déjà
`IDatasetProvider`. L’extension LMS déclarera son dataset au lot 6, en
respectant la portée Space et la permission `plg_lms__VIEW`.

## 5. Pages publiques, URLs et navigation

### 5.1 Routes

| Méthode | Chemin | État |
| --- | --- | --- |
| `GET` | `/{locale}/lms/course/{courseId}/{slug}` | Fiche cours, lot 2. |
| `GET` | `/{locale}/lms/course/{courseId}` | Redirection 301 vers le slug courant. |
| `GET` | `/{locale}/lms/lesson/{lessonId}/{slug}` | Leçon, lot 3. |
| `GET` | `/{locale}/lms/lesson/{lessonId}` | Redirection 301 vers le slug courant. |
| `POST` | `/lms/api/lesson/progress` | Validation d’une leçon, API JSON, CSRF par en-tête. |
| `POST` | `/lms/api/lesson/acceptance` | Acceptation des leçons préalables, API JSON. |
| `GET` | `/{locale}/lms/course/{courseId}/print` | Impression de tout le cours, lot 7. |

Les deux écritures sont des API JSON appelées par les composants Vue de la
page ; le jeton CSRF passe par l'en-tête `X-CSRF-Token` du client commun. Elles
renvoient l'état obtenu (statut, leçons acceptées, prérequis restants) et
n'imposent aucune redirection.

Les coches, la barre de progression, la lecture vocale, l'impression et le
portail d'acceptation sont des racines Vue montées par `data-page-vue`. Elles
partagent un état (`frontend/src/public/progressStore.js`) initialisé une fois
par le JSON `#lms-lesson-state` rendu par le serveur. Un visiteur non connecté
ne déclenche aucune écriture : ses coches sont conservées dans `localStorage`
et la barre de progression les compte.

La liste des cours reste dans un composant de page ; elle n’a pas de route
propre. La page qui l’accueille est une page TyCMS classique, avec son entrée
de menu, sa langue et son titre.

Les routes de leçon et de cours sont servies par des contrôleurs minces :

```text
Contrôleur public
  → WF public : locale, Space, publication, accès, slug, contenu, acceptance
  → Helper : chargement et préparation du rendu
  → Vue HTML : cours ou leçon
  → ContentTemplate(titre, fil d’Ariane)
  → Template du Space
```

Le paramètre `slug` est comparé au slug canonique. Un slug différent ou absent
répond 301 vers l’URL canonique. Un cours ou une leçon introuvable, non publié,
non publié dans le Space courant ou inaccessible répond 404, sauf le cas
« payant non acheté » qui affiche la fiche avec les leçons gratuites et un
message.

### 5.2 Page cours

La fiche cours rend :

- le titre localisé, la description courte et la description riche ;
- l’image ou la vidéo de présentation ;
- la progression de l’utilisateur ;
- un bouton « Commencer » vers la première leçon accessible ;
- les topics et leçons, avec statut, validation, verrou d’acceptation et
  indicateur « leçon modifiée » ;
- les leçons payantes masquées ou marquées verrouillées quand le cours est
  payant et non acheté ;
- le fil d’Ariane de la template.

Le formulaire d’achat n’existe pas en V1. Un cours payant non acheté affiche un
message explicite et, pour un administrateur, le rappel que la commande peut
être créée manuellement.

### 5.3 Page leçon

La page leçon rend :

- le titre, la vidéo principale, le fil d’Ariane ;
- une barre d’outils : validation, impression, synthèse vocale, lien vers
  l’éditeur du contenu pour un profil autorisé ;
- le contenu de la leçon selon `content_type` : le HTML localisé purifié pour
  `rich_text`. Une leçon sans contenu ou en option `page` répond 404 tant que
  l’option Page n’est pas livrée ;
- le portail d’acceptation si des leçons préalables ne sont pas acceptées : la
  page remplace le contenu par la liste des leçons à accepter, une case à cocher
  et un formulaire POST. Un visiteur non connecté est invité à se connecter ;
- la barre latérale : titre du cours, progression, topics et leçons visibles,
  leçon courante, états « validée » et « à revoir », liens précédent / suivant ;
- les boutons de validation, sous forme de formulaire POST sans JavaScript.

Le HTML du texte riche est purifié à l’enregistrement ; le rendu ne le
repurifie pas. En V1, la page leçon n’ouvre pas l’éditeur de page : le contenu
est saisi dans le champ de texte riche de l’éditeur de leçon.

Une leçon publiée mais encore sans contenu répond 404 et n’est pas listée dans
le programme du cours : elle ne produit jamais de lien mort pendant la saisie.

### 5.4 Fil d’Ariane LMS

Algorithme :

1. Charger la publication du cours dans le Space courant et sa catégorie.
2. Remonter à la catégorie racine (deux niveaux maximum).
3. Lire `breadcrumb_menu_item_id` sur la racine ; sans référence, ne rien
   afficher.
4. Résoudre l’URL publique du menu pour le Space et la langue courants. Si le
   menu n’est plus visible ou autorisé, ne rien afficher.
5. Ajouter le cours si `breadcrumb_show_course` vaut 1.
6. Sur une leçon, ajouter le topic si `breadcrumb_show_topic` vaut 1, puis la
   leçon si `breadcrumb_show_lesson` vaut 1.
7. L’élément courant n’a pas d’URL ; les éléments précédents en ont une.

Exemple avec la configuration de la capture (`show_course = 1`,
`show_topic = 0`, `show_lesson = 1`) :

```text
Revenir au programme  >  1 - Les fondamentaux  >  Nourrir la vie (Yang Sheng)
```

Le libellé « Revenir au programme » est celui de l’entrée de menu choisie. Une
catégorie de niveau 2 hérite de la configuration de sa racine. Un cours publié
dans un autre Space utilise la catégorie et le menu de ce Space.

### 5.5 SEO et cache

- Le `<title>` du navigateur reprend le titre du cours ou de la leçon quand la
  route n’a pas d’entrée de menu.
- Les URL canoniques sont celles du § 5.1 ; un slug obsolète redirige en 301.
- Les pages publiques ne sont pas mises en cache partagé : l’accès dépend du
  compte, du rôle et des commandes. Les réponses peuvent rester privées et sans
  cache.
- Les liens `hreflang`, les métadonnées de description et les images sociales
  sont hors V1 ; ils seront traités avec le SEO multilingue.

## 6. Contenu des leçons

### 6.1 Modèle retenu pour la V1

La V1 utilise un **texte riche localisé** stocké dans `lms_lessons.content`.
Le champ est édité dans les pages LMS, avec le type de champ commun
`core.rich_text`, et purifié par le sanitizer commun avant l’enregistrement.
Le rendu réutilise le HTML déjà purifié.

Le schéma prévoit dès maintenant deux types de contenu :

- `rich_text` : implémenté en V1 ;
- `page` : page TyCMS de type 2, avec composants Core et LMS, implémentée plus
  tard.

Le choix est stocké dans `lms_lessons.content_type`. L’interface montre les
deux options, mais l’option Page est désactivée ou refusée à la publication
tant que le lot Page n’est pas livré. Une leçon ne peut pas être publiée avec
un type de contenu non implémenté.

### 6.2 Édition et limites vérifiées

En V1, l’édition du texte riche ne demande que `plg_lms__EDIT`. Elle ne passe
pas par l’API de l’éditeur de page et ne demande pas `PAGE_CRUD`.

**Constat vérifié dans le code actuel.** L’éditeur de page n’est pas
réutilisable tel quel par une extension :

- `WFPage::save()` exige `PAGE_CRUD`, un jeton de révision et le parcours de
  l’API d’administration des pages ;
- la normalisation, la purification, l’historique et la compilation CSS sont
  portés par `WFPage` et ses helpers ;
- `PageWorkspace.vue` et le store `admin_pages` sont internes au bundle Core ;
  l’extension peut utiliser le store par `useApplication()`, mais pas monter
  le composant d’éditeur sans un nouveau contrat ;
- un auteur qui n’a que `plg_lms__EDIT` ne peut donc pas créer ni enregistrer
  une page par l’API existante.

Un contrat Core d’édition de page gérée serait possible, mais il devrait
contrôler le Space réel, l’extension propriétaire, la révision, la
purification, l’historique et la suppression. Ce n’est pas un simple
contournement de `PAGE_CRUD` ; c’est un chantier à part.

**Conséquence :** la V1 reste sur le texte riche. L’option Page est prévue dans
le schéma et l’interface, mais son implémentation attend un lot dédié. Si ce
lot est retenu, il faudra soit :

- exposer un composant Vue Core d’édition de page intégrable dans une page LMS
  du shell, avec un store et des événements de sauvegarde contrôlés ;
- ou ouvrir l’éditeur de page par un lien profond
  `/administrator/pages?page=<id>&return=<url-interne>`, avec un retour vers
  l’éditeur de leçon.

L’intégration complète dans les pages LMS du shell est possible, mais elle
n’existe pas aujourd’hui et ne doit pas être supposée acquise.

### 6.3 Correspondance avec les anciens marqueurs

La V1 en texte riche ne fournit pas de moteur de marqueurs. L’import convertit
ce qu’il peut en HTML statique, liens ou médias, et signale le reste. Le
tableau ci-dessous décrit la cible lorsque l’option Page sera livrée ; il
sert aussi de guide de migration pour les contenus qui seront convertis plus
tard.

| Ancien marqueur | Cible Page (plus tard) | V1 texte riche |
| --- | --- | --- |
| `[CONTENTS]` | Barre latérale de la page leçon ; pas de composant de corps. | Retiré ; la barre latérale reste. |
| `[ALL_LESSONS]` | Route d’impression de tout le cours, lot 7. | Signalé, non rendu. |
| `[LESSON, id]` | Inclusion de leçon, lot 7. | Signalé. |
| `[LESSON_BTN]`, `[COURSE_BTN]` | Composant LMS « lien cours/leçon ». | Converti en lien statique si l’URL est connue, sinon signalé. |
| `[PRINT_BTN]` | Bouton de la barre d’outils. | Remplacé par le bouton de la coquille. |
| `[VIDEO]`, `[AUDIO]` | Composants Core Vidéo et Audio. | Converti en HTML/média si possible, sinon signalé. |
| `[YT]`, `[URL]`, `[EXT]` | Composants Core Vidéo, Bouton, Image ou Iframe. | Converti en lien ou iframe autorisée, sinon signalé. |
| `[IFRAME]` | Composant Core Iframe, si l’origine est autorisée. | Conservé si l’origine est autorisée, sinon signalé. |
| `[NOTE]` | Notes de bas de page, lot 7. | Converti en texte ou signalé. |
| `[TEXT_AL]`, `/**al**/` | Visibilité par rôle des composants et des lignes. | Contenu conservé et signalé pour affectation manuelle. |
| `[ACCEPT_BTN]`, `[IF_ACCEPTED]`, `[IF_NOT_ACCEPTED]` | Portail d’acceptation de la coquille. | Portail de la coquille ; marqueurs retirés. |
| `[SECTION_BUILDER]` | Composants Core Tabs et Accordéon. | Signalé ; contenu aplati en HTML. |
| `[PAGE]` | Non repris ; découpage en composants. | Signalé. |
| `[MODULE]` | Non repris. | Signalé. |
| `[SURVEY]` | `plg_form` intégré. | Signalé. |

Aucun marqueur n’est interprété silencieusement en production. Le rapport
d’import liste chaque marqueur rencontré et l’action effectuée.

### 6.4 Notes, impression et TTS

- **TTS** : bouton client utilisant `speechSynthesis` sur le contenu de la
  leçon, désactivable par Space. Aucun service distant. Proposé en V1.
- **Impression** : styles d’impression de la page leçon et du cours. Une
  version simple peut être livrée avec le lot 3 ; l’impression avancée et
  l’impression de toutes les leçons sont des décisions du lot 7.
- **Notes** : les notes de bas de page de l’ancien moteur ne sont pas reprises
  automatiquement. Une convention ou un composant sera décidé au lot 7.
- **Anciens en-têtes/pieds d’impression** : non repris tels quels. Le réglage
  d’impression du LMS sera réduit avant d’ajouter des champs.

## 7. Accès, rôles et commandes

### 7.1 Principe

L’accès se calcule dans cet ordre :

1. le cours est publié ;
2. une publication existe pour le Space courant et sa catégorie est publiée ;
3. si le cours est gratuit (`price = 0`) :
   - sans `access_role_id`, il est public, y compris pour un visiteur ;
   - avec `access_role_id`, l’utilisateur doit avoir ce rôle dans le Space de
     publication (ou un parent) ;
4. si le cours est payant (`price > 0`) :
   - une commande `paid` de l’utilisateur pour ce cours accorde l’accès ;
   - sans commande, la fiche reste consultable et seules les leçons `free`
     sont accessibles.

L’accès à une leçon ajoute :

- la leçon et son topic sont publiés ;
- le contenu de la leçon est disponible : texte riche renseigné en V1, page
  publiée pour l’option Page future ;
- toutes les leçons de `required_lesson_ids` sont acceptées ;
- pour un cours payant non acheté, `lesson_type` doit valoir `free`.

Un cours gratuit ouvre toutes ses leçons, même celles marquées `paid` : la
distinction n’a de sens que pour un cours payant. C’est le comportement de
l’ancien composant et il est conservé.

Un rôle facultatif peut restreindre un cours (par sa publication), un topic ou
une leçon, y compris dans un cours ouvert. Le rôle est choisi et vérifié dans le **Space propriétaire du
cours**, même quand le cours est publié ailleurs : un rôle n’existe que dans
son Space, et le rattacher au Space de consultation le rendrait inopérant. Un
cours, topic ou leçon dont le rôle n’est pas détenu est **masqué** : il
n’apparaît ni dans la liste des cours, ni dans le programme, et la progression
ne compte pas ses leçons. Un topic dont toutes les leçons sont masquées
disparaît.

Ce rôle s’ajoute aux conditions du cours et ne les remplace pas : une leçon
payante d’un cours payant non acheté reste listée et verrouillée.

### 7.2 Rôle des cours gratuits

Décision : `access_role_id` est facultatif. Vide signifie accès public ;
renseigné signifie accès réservé aux membres du rôle. C’est la lecture la plus
souple de « Gratuit + Rôle défini ou pas gratuit + Commande ». Le formulaire
n’impose donc pas de rôle aux cours gratuits ; l’import ne choisit pas de rôle
par défaut.

Les visiteurs non connectés peuvent lire un cours gratuit public. Ils ne
peuvent ni valider une leçon, ni accepter une leçon prérequise, ni acheter. La
validation locale de l’ancien `local_check` n’est pas reprise en V1 : elle
créait une progression qui n’était pas rattachée au compte.

### 7.3 Commandes

- La commande manuelle est le seul moyen d’accorder un accès payant en V1.
- L’écran Commandes permet de filtrer par Space, cours, compte et statut, de
  créer une commande payée et de changer son statut.
- Une commande payée est journalisée avec un code stable ; aucune donnée de
  carte n’est stockée.
- L’import des anciennes commandes remplit la même table et conserve
  `legacy_id`.
- Le paiement Stripe ou un autre prestataire viendra plus tard ; la table
  contient déjà les champs de fournisseur et de référence, sans les exploiter.

### 7.4 Journalisation

Codes prévus, sans contenu utilisateur :

- `LMS_COURSE_SAVED`, `LMS_LESSON_SAVED`, `LMS_CATEGORY_SAVED` ;
- `LMS_PUBLICATION_REFUSED` (droits ou catégorie hors Space) ;
- `LMS_ORDER_GRANTED`, `LMS_ORDER_STATUS_CHANGED` ;
- `LMS_PAGE_CREATED`, `LMS_PAGE_MISSING` ;
- `LMS_IMPORT_STARTED`, `LMS_IMPORT_CHUNK`, `LMS_IMPORT_REPORT`,
  `LMS_IMPORT_FAILED` ;
- `LMS_BREADCRUMB_CONFIG_INVALID` en avertissement de configuration ;
- `REDIRECT_INVALID_TARGET`, `REDIRECT_LOOKUP_FAILED` pour le système Core.

Les lectures ordinaires et les visites de leçons ne sont pas journalisées à
chaque requête.

## 8. Administration

### 8.1 Écran principal

Les pages LMS sont regroupées dans la section **LMS** de la barre latérale du
shell admin, avec une route par écran :

- **Catégories** : arborescence à deux niveaux, filtres et tableau ;
- **Cours** : liste filtrée, publications multi-Spaces ;
- **Topics** : liste filtrée et éditeur ;
- **Leçons** : liste filtrée et éditeur en page complète ;
- **Commandes** : lot des commandes ;
- **Prérequis** : validations préalables, en lecture seule, sous la
  permission `plg_lms__ACCEPTANCES` ;
- **Paramètres** : aide d’accès et réglages à venir, sous la permission
  `plg_lms__ADMIN`.

Les URL sont des fragments du shell : `/administrator#/lms/categories` à
`#/lms/settings`. L’éditeur de leçon est une page (`#/lms/lessons/new` ou
`#/lms/lessons/{id}`).

Les pages utilisent la zone de contenu commune et réutilisent les composants
Core : tableau de données, modales, formulaires déclaratifs, mixin, stores et
client API. Aucun nouveau framework d’interface. Aucun écran autonome ni
navigation propre à LMS ne subsiste.

### 8.2 Éditeurs

- **Catégorie** : titre localisé, parent, publication, ordre, description. Sur
  une racine seulement : menu du fil, affichage du cours, du topic et de la
  leçon. Édition en modale depuis la liste.
- **Cours** : titre, slug, descriptions localisées, image, vidéo, prix, devise,
  vedette, publication, ordre ; liste des publications (Space, catégorie,
  rôle gratuit). Édition en modale depuis la liste.
- **Topic** : titre, description, cours, publication, ordre. Édition en modale.
- **Leçon** : page d’édition complète avec cours/topic, titre localisé, slug,
  vidéo/audio, `[ALL_LESSONS]`, type gratuit/payant, prérequis, statut, ordre
  et contenu riche localisé. `content_type` vaut `rich_text` ; `page` reste
  prévu et refusé à l’enregistrement.
- **Commande** : compte, cours, montant, devise, statut, note ; lot suivant.

Les formulaires complexes peuvent être des formulaires PHP déclaratifs avec un
panneau Vue propre à l’extension, comme le permettent les contrats existants.

### 8.3 Droits d’édition du contenu

Décision V1 : l’édition du texte riche d’une leçon exige seulement
`plg_lms__EDIT` dans le Space propriétaire. Elle ne passe pas par l’éditeur de
page et ne demande pas `PAGE_CRUD`.

L’option Page, quand elle sera livrée, posera une question séparée :
`PAGE_CRUD` en plus de `plg_lms__EDIT`, ou contrat Core d’édition de page
gérée. Le constat vérifié est au § 6.2 : `WFPage::save()` exige
`PAGE_CRUD`, et l’éditeur de page n’est pas exposé aux extensions. Aucun
contournement n’est mis dans le contrôleur LMS.

Le bouton « Éditer le contenu » de la V1 ouvre donc le champ de texte riche
dans l’éditeur de leçon, pas l’atelier de pages.

### 8.4 Suppression et corbeille

- Les catégories, cours, topics et leçons utilisent `published` pour le retrait.
- La suppression définitive est un parcours explicite avec confirmation.
- En V1, les leçons n’ont pas de page gérée : leur contenu est un texte riche
  supprimé avec la leçon.
- Une commande ne se supprime pas ; elle change de statut.

## 9. Migration Joomla

### 9.1 Outil

Un outil CLI idempotent, exécuté localement avec accès en lecture à l’ancienne
base et accès en écriture à la base TyCMS cible. Il n’est exposé par aucune
route web. Il fonctionne par défaut en **simulation** et n’écrit qu’avec une
option explicite de validation.

Entrées :

- connexion MySQL en lecture seule à la base Joomla (ou un export SQL
  équivalent) ;
- identifiant du Space TyCMS cible ;
- dossier des médias Joomla et dossier des médias TyCMS ;
- table de correspondance éventuelle pour les traductions et les URL ;
- options : simulation, limites de lots, reprise, rapport.

Sorties :

- rapport lisible (console et JSON) par entité ;
- lignes importées, mises à jour, ignorées, en erreur ;
- liste des marqueurs non convertis, des utilisateurs absents et des médias
  manquants ;
- lignes de redirection générées ;
- aucun contenu utilisateur complet dans les logs.

### 9.2 Étapes

1. **Préflight** : compter catégories, cours, topics, leçons, commandes,
   acceptations, utilisateurs, médias ; vérifier la profondeur des catégories
   (deux niveaux), les langues et les chemins.
2. **Utilisateurs** : mapper par e-mail, sans création automatique. Un compte
   absent est signalé ; la commande ou la progression concernée est reportée.
3. **Catégories** : importer la hiérarchie, refuser ou signaler un troisième
   niveau. Conserver `legacy_id`.
4. **Cours** : importer les champs utiles, le prix, la publication, la vedette,
   l’image et la vidéo ; créer la publication dans le Space propriétaire.
   `epub_templates` et `print_*` sont ignorés.
5. **Topics et leçons** : importer l’ordre, la publication, `lesson_type`,
   `in_all_lessons`, les acceptations requises. `in_epub` est ignoré.
6. **Contenus de leçon** : importer le HTML dans `lms_lessons.content` en
   `content_type = rich_text`, purifié, avec conversion des marqueurs en HTML
   statique ou rapport. Les leçons importées restent en brouillon ; aucune
   n’est publiée automatiquement avant revue. La conversion en page v3 est
   reportée en V2, pour l’option Page.
7. **Médias** : copier les fichiers utiles dans le dossier média du Space,
   réécrire les références, refuser les chemins sortants et les fichiers
   exécutables. Les URL externes restent des URL si elles sont autorisées. Les
   flux HLS locaux et les clés chiffrées demandent une reprise manuelle et sont
   signalés.
8. **Commandes** : importer les commandes payées (`published = 1`) en `paid`,
   les autres en `pending` pour l’historique sans accès. Conserver les
   références de paiement dans les champs prévus, sans données de carte.
9. **Redirections** : générer les correspondances des anciennes URL de menu et
   des URL de composant par cours et par leçon ; signaler les URL non résolues.
   Aucune correspondance n’est codée dans le code.
10. **Rapport et réconciliation** : total source, total importé, écarts,
    doublons, marqueurs, utilisateurs et médias manquants.

### 9.3 Langues Joomla

L’ancien schéma porte une colonne `language` sur les catégories, cours, topics
et leçons. Le site peut contenir plusieurs entrées pour une même formation,
sans clé de traduction fiable dans Joomla.

Décision retenue : l’outil utilise une **table de correspondance** fournie
(`legacy_id` ou `legacy_group` → groupe de traduction). Il fusionne les entrées
d’un même groupe dans une seule entité TyCMS et remplit les champs localisés
par langue. Sans table de correspondance, il importe une entrée par langue et
le signale ; il ne devine jamais une fusion.

La table de correspondance est un fichier CSV ou JSON validé avant l’import.
Elle doit couvrir les catégories, cours, topics et leçons. Un groupe incomplet
ou ambigu est signalé, pas fusionné au hasard.

### 9.4 Conversion des contenus

En V1, l’outil importe le HTML de chaque leçon dans `lms_lessons.content`
(`content_type = rich_text`). Il :

- conserve les segments HTML statiques ;
- convertit les liens et médias simples lorsque la destination est sûre ;
- remplace les marqueurs de structure par du HTML statique ou les retire ;
- signale `[CONTENTS]`, `[ALL_LESSONS]`, `[SECTION_BUILDER]`, `[NOTE]`,
  `[LESSON]`, `[PAGE]`, `[MODULE]`, `[SURVEY]` et les marqueurs d’acceptation
  ou de rôle, avec l’action effectuée.

Un marqueur inconnu reste dans le texte et est signalé. Aucun marqueur n’est
interprété au rendu en production. Les leçons importées restent en brouillon
jusqu’à revue du rapport.

La conversion en page v3 avec composants Core/LMS est reportée en V2, pour
l’option Page. Elle réutilisera le tableau de correspondance du § 6.3 et
produira un rapport séparé.

### 9.5 Idempotence et reprise

- Les upserts utilisent `legacy_id` et les tables de correspondance.
- Un contenu de leçon déjà importé n’est pas dupliqué.
- Une nouvelle exécution met à jour les champs importables et ne supprime pas
  les éléments absents de la source sans décision explicite.
- Les traitements sont découpés par lots ; une erreur de lot est signalée avec
  l’identifiant source, sans laisser une transaction partielle.
- Avant toute écriture réelle : sauvegarde de la base cible, test sur une copie,
  et validation du rapport de simulation par le mainteneur.

### 9.6 Sécurité de l’import

- L’ancienne base n’est jamais modifiée.
- Le HTML importé est purifié avant stockage, avec le sanitizer commun.
- Les chemins de médias sont vérifiés : pas de `..`, pas de lien symbolique,
  pas d’exécutable, MIME contrôlé.
- Les utilisateurs ne sont pas créés automatiquement à partir d’adresses
  inconnues.
- Les commandes importées ne portent aucune donnée de paiement sensible.
- Aucun secret Joomla n’est copié.
- L’outil n’est pas accessible par le web.

## 10. Lots

### 10.1 Dépendances

```text
Lot 0 — contrats Core V1
  ├── 0A fil d’Ariane + titre
  └── 0C redirections génériques
        │
Lot 1 — référentiel LMS + pages d’administration + texte riche
  ├── Lot 2 catalogue + fiche cours
  ├── Lot 3 leçon + progression + acceptation
  └── Lot 4 accès + commandes
        │
Lot 5 — import Joomla + redirections
        │
V1+ : Lot 6 visites + dataset, Lot 7 impression et contenus avancés,
      Lot 8 vidéo avancée
        │
Lot 9 — finitions, build, recette

V2 — reporté, non séquencé :
  option Page, PDF, quizz/diplômes, Stripe, EPUB/IA, SEO avancé,
  auteurs par cours / ACL d’instance
```

Les lots 2 et 3 peuvent avancer en parallèle après le lot 1. Le lot 5 dépend
des contrats 0C et des lots 1 à 4. Les lots 6 à 8 sont V1+ et peuvent être
livrés après le socle. Le lot 9 clôt la V1/V1+. Les éléments V2 ne sont pas
planifiés et ne bloquent pas la V1.

### 10.2 Contenu des lots

**Lot 0 — Contrats Core V1**

- 0A (livré) : `Breadcrumb`, `BreadcrumbItem`, `ContentTemplate` titre et
  fil, `renderBreadcrumb()` et sous-header MainTemplate, options de style du
  fil (fond, bordure basse, marges intérieures) et CSS.
- 0C (livré) : table `redirects`, résolution après 404, sécurité des
  destinations, écran d’administration et permission Core.
- Tests unitaires des contrats et de leurs refus.
- Le contrat Core `registerAdminPage()` permet à LMS de monter ses composants
  dans le shell ; aucun type de menu public ni écran autonome n’est conservé.
- 0B (pages gérées) est reporté en V2 : la V1 en texte riche n’en a pas
  besoin.

**Lot 1 — Référentiel LMS et pages d’administration**

- **1A (livré)** : migrations et modèles des huit tables ; permissions
  `plg_lms__*` ; pages LMS dans le shell admin
  et section de barre latérale ; vue de configuration avec l’aide d’accès ;
  tests des permissions et de l’API.
- **1B (livré)** : CRUD catégories, cours et publications multi-Spaces ;
  champs localisés, image, vidéo, slug, prix, ordre ; API et écrans du
  catalogue ; formulaire de configuration sans paramètres provisoires.
- **1C (livré)** : CRUD topics et leçons ; `content_type`, `content`,
  `page_id` ; texte riche localisé, type gratuit/payant, prérequis,
  `in_all_lessons` ; barre latérale, URL par rubrique et éditeur de leçon en
  page complète.
- **1D (livré)** : WF/ACL complets et API d’administration ; tests unitaires
  du WF sur la profondeur des catégories, la publication multi-Spaces, le
  contenu des leçons et les permissions, dont le droit propre
  `plg_lms__ACCEPTANCES` pour la page Prérequis et `plg_lms__ADMIN` pour la
  page Paramètres.
- Le formulaire de configuration reste disponible ; le contrôle des écrans
  métier se poursuit dans les sous-lots.

**Lot 2 — Catalogue et fiche cours (livré)**

- Composant de page `lms.course-list` : catégories, sous-catégories, vedette,
  accès, trois critères d’ordre successifs, pagination, description, prix,
  progression, texte vide. Les options reprennent celles de l’ancien addon
  `tylmscourses` ; les cours sont triés en PHP sur le titre localisé, dans une
  lecture bornée à 500 cours, et la pagination utilise le paramètre `lms_page`
  de la page hôte.
- Rendu public de la fiche cours : `GET /{locale}/lms/course/{courseId}/{slug}`
  et `GET /{locale}/lms/course/{courseId}` qui répond 301 vers le slug courant.
  404 pour une langue servie par un autre préfixe, un cours absent ou non
  publié, une publication absente dans le Space, une catégorie dépubliée et un
  cours réservé à un rôle non détenu.
- Fil d’Ariane et titre transmis à la template : la racine est l’entrée de menu
  configurée sur la catégorie racine ; sans entrée de menu lisible dans la
  langue courante, aucun fil n’est transmis.
- Premier contrôle d’accès (gratuit, rôle, payant) partagé par la fiche et la
  liste ; le lot 4 finalise les commandes. Un cours payant non acheté garde sa
  fiche consultable et seule la leçon marquée `free` reste lisible.
- Tests de route, de fil, de liste et de refus : `LmsPublicWorkflowTest` et
  `LmsCourseListComponentTest`.

- Rôle facultatif par topic et par leçon : colonnes `access_role_id`, sélecteur
  dans l’éditeur de topic et de leçon, refus d’un rôle d’un autre Space et
  masquage des cours, topics et leçons réservés dans la liste publique, le
  programme et la progression.

L’édition de lot 2 ne publie pas encore les liens vers les leçons : la route de
leçon appartient au lot 3. La fiche cours affiche donc son programme sans lien
cliquable, et le bouton « Commencer » attend le lot 3.

**Lot 3 — Leçon, progression et acceptation (livré)**

- Route et vue leçon `/{locale}/lms/lesson/{lessonId}/{slug}`, 301 du slug
  obsolète, barre latérale, topics, liens précédent / suivant.
- Rendu du texte riche localisé, purifié à l’enregistrement ; 404 pour une
  leçon sans contenu ou en option `page`.
- Validation et acceptation par API JSON (`/lms/api/lesson/progress`, paramètre booléen `validated`,
  `/lms/api/lesson/acceptance`) appelées par les composants Vue, CSRF par
  en-tête ; idempotentes, réservées à un compte connecté. L’acceptation ne
  stocke que compte, leçon, date et empreinte du contenu, sans adresse IP ni
  agent.
- Progression : coche interrupteur par leçon (un clic valide, un second
  annule), rotation pendant l’écriture, barre de progression partagée mise à
  jour sans rechargement, état « contenu modifié depuis la validation » calculé
  par comparaison de dates. L’annulation supprime la ligne : l’absence de
  statut signifie « non commencée ». Un visiteur non connecté coche localement
  (`localStorage`) : la barre compte ses coches.
- Sous-header : les pages LMS portent un titre et un fil d’Ariane ; elles
  affichent leur titre en `h1` dans le contenu et passent
  `showSubHeaderTitle: false` pour ne pas le répéter. Le titre du navigateur
  reste renseigné.
- Barre latérale : la ligne entière d’une leçon est cliquable (lien étiré), la
  coche restant au-dessus du lien.
- Composants Vue `lms/voice-button` (lecture, pause, arrêt, voix, vitesse, ton
  et volume conservés dans le navigateur, passage lu surligné),
  `lms/print-button`, `lms/lesson-check`, `lms/course-progress` et
  `lms/lesson-acceptance`, avec un repli sans JavaScript.
- Fiche cours : liens vers les leçons et bouton « Commencer » vers la première
  leçon ouvrable.
- Composant de page `lms.link` : lien vers un cours ou une leçon, URL et
  libellé résolus au rendu.
- Structure des pages publiques reprise de l’ancien composant : grille
  30 % / 70 % (une colonne sous `lg`), barre latérale commune avec progression
  en pourcentage, avertissement « leçons modifiées », topics repliables et
  cases de validation cliquables. La case valide la leçon depuis la page
  courante : l’URL de retour est un chemin interne contrôlé.
- Navigation précédent / suivant en bas de la leçon, désactivée aux extrémités,
  avec la case de la leçon courante au centre. Les onglets d’administration
  « Leçon / Cours / Catégorie / Outils » de l’ancien composant ne sont pas
  repris : l’administration vit dans le shell, un lien mène à l’éditeur.
- Composant « Liste des cours » : largeur et marge des cartes, ouverture
  directe de la première leçon lisible, contenu riche pour l’état vide, et
  sélecteur multiple de catégories utilisant `DropdownList`
  (`ui.picker = dropdown-list`).
- Tests : `LmsPublicViewsTest` (câblage contrôleur → WF → vue, qui attrape un nom
  de classe de vue erroné), `LmsPublicWorkflowTest` (leçon, accès, portail, fil),
  `LmsLessonProgressWorkflowTest`, `LmsLinkComponentTest` et deux tests
  d’intégration sur la base dédiée (liste, progression et acceptation).

**Lot 4 — Accès et commandes (livré)**

- Écran **Commandes** (permission `plg_lms__ORDERS`) : liste filtrée par statut
  et par cours, création manuelle depuis un compte existant (identifiant ou
  e-mail) et un cours du Space courant, montant initialisé au prix du cours,
  changement de statut, note.
- Accès **permanent** : `access_until` reste vide. Une commande `paid` ouvre
  les leçons payantes ; `refunded` ou `canceled` révoque l’accès, la commande
  n’étant jamais supprimée. `paid_at` garde la première date de paiement.
- Une seule commande payée valable par compte et par cours : la création et le
  retour au statut `paid` sont refusés sinon.
- API `administrator/api/lms/orders` (`list`, `create`, `status`) avec la même
  permission, contrôlée aussi dans le WF.
- Tests : `LmsOrdersWorkflowTest` (permission, commande permanente, doublon,
  compte inconnu, statut inconnu, remboursement).

**Lot 5 — Import Joomla et redirections**

- Outil CLI, simulation, lots, reprise, rapport.
- Catégories, cours, topics, leçons en texte riche, médias, utilisateurs,
  commandes.
- Table de correspondance des traductions et fusion des entrées.
- Conversion des marqueurs en HTML statique et rapport.
- Génération des redirections.
- Tests sur fixtures et sur une copie de base.

**Lot 6 — Visites et dataset (V1+)**

- Table `lms_lesson_views`, journalisation d’une visite par jour.
- Rétention et purge.
- Dataset Dataviz, comptages et écran Visites.
- Tests du dataset et de la rétention.

**Lot 7 — Impression et contenus avancés (V1+)**

- Impression avancée de la leçon et du cours.
- Route d’impression de toutes les leçons (`[ALL_LESSONS]`).
- Notes de bas de page et inclusion de leçon, si retenues.
- En-têtes et pieds d’impression avancés. Le PDF PagedJS est reporté en V2.

**Lot 8 — Vidéo avancée (V1+)**

- Vidéo Bunny, HLS local et clés.
- Composants de lecture associés, sans refonte du lecteur Core.
- Tests des sources et des refus.

**V2 — éléments reportés, non séquencés**

- **V2.1 Option Page** : contrat Core `pages.managed_by`, pages gérées,
  composant d’éditeur intégrable ou lien profond, autorisation d’écriture
  `PAGE_CRUD` + `plg_lms__EDIT` ou contrat Core d’édition de page gérée,
  conversion du texte riche en document v3.
- **V2.2 PDF PagedJS** : export PDF avec en-têtes et pieds avancés.
- **V2.3 Quizz et diplômes** : quizz via `plg_form`, attestations et diplômes.
- **V2.4 Stripe et paiement en ligne** : prestataire, webhooks, statuts.
- **V2.5 EPUB et IA** : reprise éventuelle, sans engagement ; le correcteur
  orthographique du texte riche reste la seule assistance active avant.
- **V2.6 SEO avancé** : métadonnées par cours/leçon, `hreflang`, slugs
  localisés, images sociales.
- **V2.7 Auteurs et ACL d’instance** : auteurs par cours, droits par instance,
  délégation.

**Lot 9 — Finitions**

- Documentation des contrats livrés.
- Tests de non-régression et revue de sécurité.
- Build ESM, ZIP signé, installation propre et mise à jour.
- Recette sur une copie de la base de production et répétition de la migration.

### 10.3 Périmètre proposé

**V1 — socle utilisable**

- catégories, cours, topics, leçons, publications multi-Spaces ;
- champs localisés ;
- liste des cours, fiche cours, fil d’Ariane ;
- leçon en texte riche, barre latérale, navigation, progression, validation,
  acceptation ;
- accès gratuit avec rôle facultatif, payant avec commande manuelle ;
- pages LMS intégrées au shell admin ;
- import Joomla en texte riche avec table de traductions et redirections ;
- TTS simple et impression navigateur de base ;
- tests et documentation des contrats livrés.

**V1+ — après le socle**

- impression avancée, `[ALL_LESSONS]`, notes, inclusion de leçon ;
- visites et dataset Dataviz ;
- vidéo Bunny et HLS local avancés.

**V2 — reporté, non planifié**

- option Page et éditeur de page intégré ou lien profond ;
- PDF PagedJS ;
- quizz via `plg_form`, diplômes et attestations ;
- Stripe et paiement en ligne ;
- EPUB et IA propre au LMS, sans engagement ;
- SEO multilingue avancé, `hreflang`, slugs localisés, images sociales ;
- auteurs par cours et ACL d’instance sur les cours.

| Fonction | Proposition | Lot | À trancher |
| --- | --- | --- | --- |
| Écran admin | Pages intégrées au shell admin | 1 | Tranché |
| Pages LMS | Section de barre latérale et routes du shell | 1 | Livré |
| Contenu de leçon | Texte riche | 1 / 3 | Tranché |
| Option Page | Contrat Core + éditeur | V2.1 | Reporté |
| Catégories deux niveaux | Garder | 1 | Non |
| Publication multi-Spaces | Garder | 1 | Oui : rôle/langue par Space |
| Liste des cours | Composant de page | 2 | Oui : filtres et ordre |
| Fiche cours | Route dédiée | 2 | Non |
| Fil d’Ariane | Catégorie racine + template | 0A / 2 | Oui : topic affiché ou non |
| Rôle cours gratuit | Facultatif | 1 / 4 | Tranché |
| Progression | Statut + indicateur dérivé | 3 | Non |
| Validation de leçon | Garder | 3 | Non |
| Acceptation préalable | Garder | 3 | Non |
| TTS | V1 simple | 3 | Oui |
| Impression navigateur | V1 simple | 3 | Oui |
| Impression avancée | V1+ | 7 | Oui |
| `[ALL_LESSONS]` | V1+ | 7 | Oui |
| Notes de bas de page | V1+ | 7 | Oui |
| Inclusion de leçon | V1+ | 7 | Oui |
| PDF PagedJS | V2 | V2.2 | Reporté |
| Tabs / Section Builder | Core Tabs | 3 | Non |
| Vidéo Bunny | V1+ | 8 | Oui |
| HLS local | V1+ | 8 | Oui |
| Quizz | V2 | V2.3 | Reporté |
| Diplômes | V2 | V2.3 | Reporté |
| EPUB | V2, sans engagement | V2.5 | Reporté |
| IA propre au LMS | V2, sans engagement | V2.5 | Reporté |
| Stripe / paiement | V2 | V2.4 | Reporté |
| SEO avancé | V2 | V2.6 | Reporté |
| Auteurs / ACL instance | V2 | V2.7 | Reporté |
| Import commandes | Garder | 5 | Non |
| Traductions Joomla | Table de correspondance | 5 | Tranché |
| Visites / dataset | V1+ | 6 | Oui : détail/rétention |
| Redirections | Core | 0C / 5 | Non |
| Pages gérées | Core | V2.1 | Reporté |

## 11. Vérifications

### 11.1 Tests unitaires

- Profondeur des catégories : refus d’un troisième niveau, refus d’un parent
  d’un autre Space.
- Publication : Space propriétaire obligatoire, catégorie du bon Space, rôle
  du bon Space, refus d’un cours payant avec rôle.
- Accès : gratuit public, gratuit avec rôle, payant sans commande, payant avec
  commande payée, commande remboursée, `access_until`, cours non publié,
  publication absente, leçon payante en aperçu.
- Fil d’Ariane : racine sans menu, menu d’un autre Space, niveaux activés,
  cours/leçon courants, limite de taille, URL interne.
- Titre : priorité contenu, repli menu, absence de sous-header.
- Pages gérées : filtre de liste, exclusion des catalogues, création, lien
  profond et retour interne, refus d’une URL de retour externe.
- Redirections : normalisation du chemin et de la query, espace, activation,
  301/302, une seule redirection, destination externe refusée, route active
  prioritaire.
- Import : simulation sans écriture, idempotence, rapport de marqueurs,
  utilisateur absent, catégorie trop profonde, média sortant.
- Commandes : création, statut, accès, refus d’un utilisateur non autorisé.

Les refus du WF d’administration — profondeur, publication, contenu et
permissions — sont couverts par
`src/tests/Unit/Plugins/Lms/LmsCatalogueWorkflowTest.php`. Les helpers y sont
mockés : le test porte sur les contrôles métier, pas sur le SQL.

### 11.2 Tests d’intégration

- Migrations sur une base de test et sur une copie de base existante.
- CRUD LMS avec ACL par Space et CSRF.
- Routes publiques avec langue, slug, 404 et 301.
- Liste des cours publique sur une base réelle
  (`LmsPublicListIntegrationTest`) : les colonnes lues par la carte, le lien
  canonique, le filtrage en vedette, le tri alphabétique et le masquage d’un
  cours réservé à un autre rôle. Un SELECT incomplet est invisible pour un test
  unitaire qui mocke le helper.
- Rendu d’une leçon en texte riche, avec contenu localisé et contenu vide ;
  l’option Page sera couverte en V2.
- Progression et acceptation sur un compte de test.
- Import sur un petit jeu de fixtures Joomla.
- Redirections sur une base de test.

### 11.3 Essais manuels

À réserver au mainteneur, sur une copie ou un environnement de test :

- affichage du fil d’Ariane sur la fiche cours et la leçon, en desktop et en
  mobile ;
- édition du texte riche d’une leçon dans la section LMS du shell ;
- parcours d’une leçon gratuite, d’un cours gratuit avec rôle et d’un cours
  payant avec commande manuelle ;
- TTS et impression sur les navigateurs visés ;
- migration d’un échantillon réel et lecture du rapport.

Aucun test navigateur complexe n’est construit sans demande.

## 12. Documentation à tenir

À la livraison des contrats :

- `Docs/EXTENSIONS.md` : convention des routes publiques `{locale}`, fil
  d’Ariane transmis à la template, pages d’administration `registerAdminPage()`
  et section de barre latérale.
- `Docs/PAGE_EDITOR.md` : pages gérées et lien profond de l’éditeur, en V2.
- `Docs/ARCHITECTURE.md` : redirections génériques, résolution après 404,
  contrat des URL internes.
- `Docs/CONTROLLERS.md` : convention `{locale}` pour une route publique
  d’extension.
- `Docs/DATAVIZ.md` : dataset `lms.lesson_views` au lot 6.
- `Docs/IA/ETAT_DU_PROJET.md` et `Docs/IA/TRAVAUX_RESTANTS.md` : état réel de
  l’extension et limites.
- `version.md` : seulement les nouveautés utiles aux utilisateurs finaux.
- `version.json` de l’extension : compatibilité et version.
- Ce document : décisions et lots, sans journal daté.

## 13. Questions ouvertes

1. **Publication multi-Spaces** : rôle d’accès par Space et contenu de page
   écrit dans le Space propriétaire ; accepte-t-on que les rôles de page
   utilisent ceux du Space propriétaire, pas ceux du Space de publication ?
2. **Fonctions avancées** : la liste du § 10.3 (TTS, impression, notes,
   inclusion, Bunny/HLS en V1/V1+ ; Page, PDF, quizz, diplômes, Stripe, EPUB,
   IA, SEO, auteurs en V2) est-elle correcte ?
3. **Commandes** : accès permanent par défaut, remboursement révoquant
   l’accès ; faut-il une durée ou un renouvellement en V1 ?
4. **Slugs** : un slug par cours/leçon pour toutes les langues en V1, ou un
   slug localisé ?
5. **Topic dans le fil** : masqué par défaut ; à confirmer.
6. **Liste des cours** : filtres et ordres exacts à reprendre de l’addon
   `tylmscourses`.
