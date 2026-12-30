# Extension LMS

Extension installée `plg_lms`, destinée à remplacer l’ancien composant Joomla
`com_tylms`. Les lots 1A à 1D fournissent le socle, les pages d’administration,
le catalogue administrable et les tests du WF.

## Ce qui est disponible

- Tables `lms_categories`, `lms_courses`, `lms_course_publications`,
  `lms_topics`, `lms_lessons`, `lms_lesson_progress`,
  `lms_lesson_acceptances` et `lms_orders`.
- Permissions `plg_lms__VIEW`, `plg_lms__EDIT`, `plg_lms__ORDERS`,
  `plg_lms__ACCEPTANCES` et `plg_lms__ADMIN`, accordées à ROOT par migration.
  Prérequis exige `ACCEPTANCES` (données personnelles) et Paramètres `ADMIN`.
- Pages d’administration intégrées au shell `/administrator`, dans la section
  **LMS** : Catégories, Cours, Topics, Leçons, Commandes, Prérequis et
  Paramètres. Elles utilisent les routes `#/lms/categories` à
  `#/lms/settings` ; l’éditeur de leçon a ses routes `#/lms/lessons/new` et
  `#/lms/lessons/{id}`.
- Section **LMS** dans la barre latérale du shell admin. L’affichage est
  filtré par permission ; aucun type de menu public, aucun écran autonome et
  aucune redirection `/administrator/lms` ne sont conservés.
- Écran LMS avec barre latérale et URL par rubrique (`#/categories`,
  `#/courses`, `#/topics`, `#/lessons`, `#/orders`, `#/acceptances`,
  `#/settings`).
- Catalogue : catégories à deux niveaux, cours et publications multi-Spaces,
  avec listes filtrées et éditeurs.
- Topics et leçons : listes filtrées, éditeur de leçon en page complète
  (contenu riche, vidéo/audio, type gratuit/payant, prérequis,
  `[ALL_LESSONS]`).
- Prérequis : validations préalables en lecture seule. Commandes : page en
  attente du lot des commandes.
- Vue de configuration `lms/config`, avec une section qui explique l’accès par
  la barre latérale admin. Les réglages réels seront ajoutés avec leurs
  composants.
- Composant « Liste des cours » dans la catégorie LMS de l’éditeur : cours
  publiés d’un espace, filtres par catégorie, vedette et accès, tri, prix,
  description, progression et pagination.
- Fiche cours publique `/{locale}/lms/course/{courseId}/{slug}` : titre, fil
  d’Ariane et contrôle d’accès, servie par `LmsPublicController` et
  `WFLmsPublic`.
- Page leçon publique `/{locale}/lms/lesson/{lessonId}/{slug}` : contenu,
  barre latérale, progression, validation, portail d’acceptation, TTS et
  impression, coches Vue et barre de progression. Les écritures passent par
  `LmsLessonApiController` (`/lms/api/lesson/progress`,
  `/lms/api/lesson/acceptance`, `/lms/api/lesson/accept-self`) et
  `WFLmsLessonProgress` ; les composants
  partagent `frontend/src/public/progressStore.js`.
- Composant de page `lms.link` pour lier un cours ou une leçon depuis une page.

Le contenu des leçons est prévu en texte riche (`lms_lessons.content`). Le
champ `content_type` et `page_id` préparent l’option Page, sans l’activer dans
ce lot.

## Marqueurs historiques des leçons

L’import conserve les anciens marqueurs dans `lms_lessons.content` ; il ne
convertit que `{{DIAGRAM}}` vers la syntaxe Core `[[DIAGRAM]]`. Le rendu
public passe par `LmsLessonFormatter`, puis par `ShortCodeHelper` pour les
briques Core.

Sont évalués à l’affichage : `[LESSON]`, `[ALL_LESSONS]`, `[CONTENTS]`,
`[SECTION_BUILDER]` avec `[SB_*]`/`[SBNOT_*]`, `[NOTE]`, `[TEXT_AL]` et
`/**...**/`, `[YT]`, `[URL]`, `[EXT]`, `[VIDEO]`, `[AUDIO]`, `[LESSON_BTN]`,
`[COURSE_BTN]`, `[IF_ACCEPTED]`, `[IF_NOT_ACCEPTED]`, `[ACCEPT_BTN]`,
`[ACCEPTED_DATE]` et les variables `{USER_*}`. Les accès par niveau Joomla
sont résolus vers les rôles TyCMS du Space propriétaire ; sans numéro, le
comportement historique reste public.

Les inclusions vérifient la publication, les rôles et l’accès payant de la
leçon ou du cours cible. Les boucles `[LESSON]`/`[ALL_LESSONS]` sont coupées et
les leçons imprimables ne se réincluent pas. `[SECTION_BUILDER]` rend des
onglets Bootstrap avec une version plate pour l’impression ; les filtres de
sections des leçons incluses sont respectés.

Ne sont pas interprétés : `[PAGE]`, `[MODULE]`, `[SURVEY]`, `{VAR_*}`, les
vidéos/audios `sec_*` de l’ancien composant et les champs Joomla `jc_*` autres
que le prénom/nom déjà mappés. `[ACCEPT_BTN]` passe par le composant
`lms/lesson-accept-self` et l’action `/lms/api/lesson/accept-self`.

## Prérequis des cours et messages d’acceptation

Les prérequis existent à deux niveaux, comme dans l’ancien composant Joomla :
`lms_courses.required_lesson_ids` et `lms_lessons.required_lesson_ids`. L’import
conserve séparément les `lessons_acceptance` du cours et de la leçon, puis
`LmsPublicHelper::publishedLesson()` fusionne les deux listes en excluant la
leçon courante. Le formulaire de cours permet de choisir des leçons d’un autre
cours ; le formulaire de leçon le permet aussi. La migration LMS 1.0.3 ajoute
les colonnes nécessaires ; le Space Root a été réimporté.

Les deux messages du portail d’acceptation sont configurés sur la catégorie de
publication du cours : `acceptance_message` (message général) et
`acceptance_lesson_template` (ligne de chaque prérequis). Les champs sont
localisés. La résolution suit la catégorie, sa catégorie parente, le réglage LMS
du Space, puis le défaut intégré. Le formulaire de configuration LMS du Space
porte les deux modèles de secours.

Le portail n’a plus de case ni de bouton : il affiche le message et les liens
vers les prérequis manquants. L’acceptation se fait sur la leçon préalable, via
son `[ACCEPT_BTN]`.

Les placeholders repris de Joomla sont `%user_name%`, `%user_email%`, `%user_id%`,
`%user_username%`, `%acceptance_lessons%`, `%title%`, `%url%` et
`%course_title%`. `%acceptance_lessons%` produit une liste de liens vers les
prérequis manquants.

## Développement

`DEV_EXTENSION=plugins/Lms` dans `docker/dev/.env`, puis
`./docker/dev/start.sh`. Le Core charge alors le frontend sur le Vite dédié.

Build indépendant :

```bash
./docker/dev/extension-npm.sh plugins/Lms ci
./docker/dev/extension-npm.sh plugins/Lms run build
```

Les bundles sont dans `src/public/assets/plg_lms/build` et leur manifeste dans
`src/public/assets/plg_lms/.vite`. Les médias statiques à côté sont conservés.
Voir le [contrat des extensions](../../../../Docs/EXTENSIONS.md).

Pour produire le ZIP de production signé, préparer la clé et la configuration
selon le [guide de build](../../../../build_extensions/README.md), puis lancer :

```bash
./build_extensions/build.sh plugins/Lms
```

`version.json` est la source de vérité de la version du LMS ; `version.md`
contient les notes embarquées dans le paquet. Le build ignore le frontend de
développement dans le ZIP et fournit les seuls bundles nécessaires à l’exécution.
