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
  `/lms/api/lesson/acceptance`) et `WFLmsLessonProgress` ; les composants
  partagent `frontend/src/public/progressStore.js`.
- Composant de page `lms.link` pour lier un cours ou une leçon depuis une page.

Le contenu des leçons est prévu en texte riche (`lms_lessons.content`). Le
champ `content_type` et `page_id` préparent l’option Page, sans l’activer dans
ce lot.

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
