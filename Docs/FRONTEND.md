# Frontend et conventions d'interface

Ce guide rassemble les mécanismes à réutiliser pour garder des écrans cohérents.
Sources principales : [mixin global](../src/ria/src/application/mixin.js),
[store app](../src/ria/src/stores/app.js),
[registre des composants](../src/ria/src/application/registerGlobalComponents.js)
et [bootstrap et raccourcis](../src/ria/src/main.js).

## Répartition du code

| Emplacement dans `src/ria/src` | Rôle |
| --- | --- |
| `pages/` | Racines des vues RIA sélectionnées par le bootstrap. |
| `components/administrator/<domaine>/` | Écrans et composants d'administration métier. |
| `components/common/` | Contrôles et utilitaires partagés entre fonctionnalités, sans dépendance à un écran métier. |
| `components/common/forms/` | Renderer et adaptateurs des champs déclaratifs PHP. |
| `components/page/` | Points d'entrée Vue des composants de page publics, enregistrés par le bootstrap. |
| `components/features/<fonctionnalité>/` | Composants internes, comportements et utilitaires propres à une fonctionnalité. |
| `stores/` | État métier partagé et appels API par domaine. |
| `application/` | Contexte, mixin, API, ACL, bootstrap et registres communs. |
| `scss/` | Styles communs et styles des composants de page. |

`components/page/` conserve `MyAccount.vue`, `Authentication.vue`,
`SpaceSwitch.vue` et `AudioPlayer.vue`. Ces points d'entrée peuvent assembler
des composants de `features/` : les vues et modales du compte sont regroupées
dans `features/account/`, la logique audio dans `features/audio/`, les sources
vidéo dans `features/video/`, l'agrandissement des images dans
`features/imageLightbox/` et le carrousel dans `features/testimonials/`.
Les comportements sur le HTML PHP peuvent aussi être activés directement par
`main.js`, sans créer de composant Vue intermédiaire.

Les validations d'URL d'images, les couleurs et les styles de collections
partagés par plusieurs fonctionnalités et le canevas restent dans `common/`.
Le registre de montage public est dans `application/publicPageRegistry.js`.
Cette séparation garde les points d'entrée identifiables et évite de faire
dépendre les contrôles communs des composants de page. `pages/` reste réservé
aux racines RIA sélectionnées par le bootstrap ; il est distinct de
`components/page/`.

Les composants affichent les données, recueillent la saisie et déclenchent les
actions. Les appels API et l'état partagé vivent dans un store Pinia. Garder
localement l'état purement visuel : ouverture d'une modale, filtre temporaire,
chargement d'un panneau. Conserver une sélection par ID et recalculer l'objet
depuis les données du store après rechargement.

## Frontends des extensions

Les bibliothèques ESM des extensions sont chargées avant les montages Vue,
avec le runtime partagé et les points d’enregistrement de `@tycms/api/v1`.
Les pages RIA enregistrées par une extension reçoivent les mêmes mixins,
directives, composants et factories de stores que les pages Core.
Voir le [contrat des extensions](EXTENSIONS.md) pour les builds, l’Import Map,
les stores et le développement Docker. Une page ne crée qu'un contexte et
qu'une Pinia, partagés par toutes ses racines.

## URL des assets Core

La base `import.meta.env.BASE_URL` vient de Vite et correspond à
`/assets_core_v<APP_VERSION_STRING>/plg_core/`. Le lecteur de version et son
format sont décrits dans [l'architecture](ARCHITECTURE.md#organisation-du-projet).
Utiliser `application/coreAssets.js` pour obtenir la base validée, notamment
pour les imports Mermaid et les URL/CSP des aperçus. Une base absente ou
invalide provoque une erreur explicite ; les tests Node doivent fournir une
base versionnée dans les options des fonctions pures.

Les URL de polices SCSS utilisent `$core-assets-base`, injectée par Vite.
Ne pas réintroduire de chemin `assets_core_vdev` dans le code partagé entre
le développement et les versions livrées.

## Scripts publics personnalisés

La configuration de `plg_core` contient le champ `custom_js_directory`, réservé
à `ROOT` comme le reste de la configuration de l'extension. Il désigne un
dossier relatif à la racine publique (`src/public`), par exemple `scripts` pour
`/scripts/`. Le dossier est créé et géré par l'administrateur du serveur, hors
de l'écran **Médias** : Tycms ne l'écrit, ne le renomme et ne le supprime jamais.
Ses droits d'écriture doivent donc rester réservés à l'administrateur du serveur.
Un chemin vide désactive l'ajout. Le chemin est normalisé sans slash initial ni
final ; ses segments n'utilisent que lettres ASCII, chiffres, point, tiret et
souligné. Les segments `..` ou cachés, les URL et les liens symboliques sont refusés.
Un dossier qui recouvre la racine des médias est refusé pour qu'une opération de
l'écran Médias ne casse pas la déclaration.

`CustomScriptsHelper` ajoute tous les fichiers `.js` **directement** contenus
dans ce dossier, dans l'ordre alphabétique naturel stable (`2.js` avant `10.js`),
et ignore les sous-dossiers, les fichiers cachés et les liens. Chaque URL reçoit
la date de modification en `?v=` pour éviter un cache obsolète. Les balises sont
insérées avant `</body>` par `MainTemplate::pageScriptTags()`, via le contrat
`V1\Page\IPageScriptProvider` de `plg_core`. Les suffixes `.module.js` et `.defer.js`
ajoutent respectivement `type="module"` et `defer` ; un module reste différé même
sans suffixe `.defer.js`.

Le dossier est validé à l'enregistrement de la configuration. S'il devient
ensuite absent ou illisible, la page reste affichée et un avertissement
`CORE_CUSTOM_JS_DIRECTORY_INVALID` est journalisé ; aucune balise n'est produite.
Les scripts restent servis en same-origin et soumis à la CSP `script-src 'self'`.

## Accès publics V1 pour les extensions

Les composants d’extension importent explicitement leurs composants depuis
`@tycms/api/v1` et obtiennent les aides d’interface par `useUi()` dans
`setup()`. `useUi()` fournit le contexte (`api`, `acl`, `conf`, `tools`,
`stores`, `pubsub`), les modales, `askYesNoAsync`, `formatDate` et
`utcToLocal`. Exposer `return { ui: useUi() }` évite toute collision avec les
propriétés du mixin ; les composants utilisent ensuite `this.ui.stores`,
`this.ui.api`, etc. Le mixin décrit ci-dessous reste le mécanisme interne des
écrans Core et ne fait plus partie du contrat des extensions V1.

L’unique import d’API Core autorisé est `@tycms/api/v1` ; l’ancien alias
`@tycms/api` n’est plus servi. Les imports relatifs d’une extension restent dans
son dossier `frontend`, et un composant n’accède pas aux propriétés du mixin
global (`this.api`, `this.stores`, etc.). Le test Node
`extensionFrontendBoundary.test.js` contrôle ces règles.

## Accès fournis par le mixin global

Les composants Options API internes reçoivent ces propriétés calculées ; aucun
import du mixin n'est nécessaire dans chaque composant.

| Propriété | Usage |
| --- | --- |
| `stores` | Factories déjà enregistrées, par exemple `this.stores.useAdminMenusStore()`. |
| `app` | Contexte applicatif complet. Dans un composant Vue, ce n'est pas le store `app`. |
| `api` | Client HTTP commun. Les appels métier restent normalement dans les stores. |
| `acl` | `hasGlobalPermission('MENU_CRUD', spaceId)`, `isRoot()` ou `hasGlobalRole(roleId, spaceId)` pour une identité de rôle. |
| `conf` | Lecture de la configuration de bootstrap, notamment le Space, le CSRF et `getTemplateColors()` pour les couleurs déclarées par la template courante. |
| `tools` | Utilitaires communs décrits plus bas. |
| `pubsub` | Bus d'événements du contexte applicatif. |

Éviter de redéclarer ces noms dans `data`, `computed` ou les props d'un composant :
une collision avec le mixin peut remplacer l'accès attendu. Pour une donnée
métier, préférer un nom explicite comme `chatTools`.

L'ACL Vue aide à présenter l'interface ; elle ne remplace aucun contrôle PHP.
Passer le Space de la ressource quand il diffère du Space courant. Un nom de
permission sans `__` reçoit le préfixe `plg_core__` ; utiliser le nom qualifié
pour les permissions d'une autre extension. Les rôles et permissions hérités
des Spaces parents sont pris en compte. Utiliser `acl.isRoot()` pour le super
administrateur de l’installation : seule la permission ROOT du Space 1 compte,
quel que soit le rôle qui la porte. Ce contrôle ne donne pas implicitement
les autres permissions.

En Composition API, utiliser `useApplication()` depuis
[`application/context.js`](../src/ria/src/application/context.js) pour
retrouver le même contexte injecté. Une page crée **un seul contexte applicatif
et une seule Pinia**, partagés par toutes ses racines Vue (`data-vue-app` et
`data-page-vue`) : le bus, le client API et l'état des stores sont donc communs
à la page. Un store est résolu par le contexte (`application.bindStore(factory)`,
ou l'injection dans un composant), jamais par la Pinia « active » de Pinia, qui
est globale au document et dépend de l'ordre de montage. Un seul hôte de
dialogues (`AppDialogs`) est monté par page : un composant de page ne monte pas
`common_app`. Chaque racine Vue enregistre ses propres directives avant son
montage ; elles ne sont pas héritées d’une autre racine. `conf` expose `getSpace()`, `getUser()`,
`getLanguage()`, `getTimezones()`, `getAcl()`, `getExtensions()` et `getCsrfToken()`.
`getExtensions()` liste les identifiants des extensions chargées, par exemple
`plg_automation`, pour masquer une entrée d’administration dont l’extension est
désactivée. Le droit ACL reste la seconde condition.

## Raccourcis : classes ctrl-s et esc

```vue
<button type="button" class="btn btn-primary ctrl-s" @click="save">
    Enregistrer
</button>
<button type="button" class="btn btn-outline-primary" @click="saveAndClose">
    Enregistrer et fermer
</button>
<button type="button" class="btn btn-outline-secondary esc" @click="requestClose">
    Fermer
</button>
```

`Ctrl+S` déclenche le clic sur `.ctrl-s` et empêche l'enregistrement de la page
par le navigateur. Cette classe appartient au bouton principal **Enregistrer**,
qui garde l'éditeur ouvert. Ne pas la mettre aussi sur « Enregistrer et fermer ».
Le handler global prend le premier élément correspondant dans le document :
veiller à n'avoir qu'un bouton cible actif et à ne pas laisser un éditeur caché
intercepter le raccourci. TinyMCE transmet lui aussi Ctrl+S au bouton du document.
Le raccourci actuel utilise Ctrl ; aucun équivalent Cmd n'est déclaré.

`Échap` déclenche un bouton visible et actif `.esc` dans la fenêtre au premier
plan, déterminée par son z-index. Donner cette classe au bouton Fermer ou
Annuler. La fermeture doit passer par le même handler que le clic, avec
confirmation si le brouillon a changé. Une fenêtre bloquante sans cible `.esc`
empêche d'agir sur celle située derrière. La croix de `modal` possède déjà la
classe ; `b-dropdown` la met sur son bouton lorsque son menu est ouvert. Un
popover ouvert suspend le traitement global d'Échap.

## Attente, succès et messages

Les méthodes ci-dessous sont exposées directement par le mixin global.

| Méthode | Usage |
| --- | --- |
| `showModaleWait()` / `hideModaleWait()` | Voile commun bloquant les interactions pendant une opération. |
| `showModaleSuccess(text = null)` | Confirmation de réussite, masquée automatiquement après une seconde. |
| `showModaleInfo(text)` | Message d'information. |
| `showModaleConfirm(text)` | Message de confirmation visuelle ; n'attend pas une réponse Oui/Non. |
| `showModaleWarning(text)` / `showModaleDanger(text)` / `showModaleError(text)` | Message adapté à la gravité. |
| `showModaleException(text, exception)` | Présentation d'une exception, sans y ajouter de secret. |
| `hideModaleMessage()` / `hideModaleSuccess()` | Fermeture explicite du message correspondant. |

Patron pour une méthode de composant qui délègue à son store métier :

```js
async save() {
    this.showModaleWait()
    try {
        await this.store.save()
    } finally {
        // Fermer l'attente même si l'API échoue.
        this.hideModaleWait()
    }

    // Une erreur remonte avant cette ligne : aucun faux succès.
    this.showModaleSuccess()
}
```

Utiliser le voile commun pendant l'enregistrement ; ne pas désactiver chaque
champ pour cette attente. La lecture seule liée aux droits reste indépendante.
Le voile est un état unique : ne pas superposer deux opérations qui l'affichent,
la première fermeture le retirerait pour les deux.
Le client API affiche déjà les messages d'erreur structurés du serveur : éviter
de les afficher une seconde fois dans chaque appelant. Traiter séparément les
erreurs locales ou réseau qui demandent une information supplémentaire.

`setNextApiUi(textConfirm = null, useSuccessModale = true)` permet aussi au
client API de gérer attente et succès pour un appel. Son état est partagé dans
le store `app` jusqu'à sa remise à zéro : préférer le patron explicite ci-dessus
pour une séquence de plusieurs requêtes ou des appels concurrents. Ne pas
superposer les deux mécanismes pour la même action.

## Questions et saisie courte

```js
async requestClose() {
    if (this.dirty && !await this.askYesNoAsync('Abandonner les modifications ?')) return
    this.close()
}

async rename() {
    const name = await this.askInput('Renommer', 'Nom', this.currentName)
    if (name === null) return // Annulation ; une chaîne vide reste une saisie.
    await this.store.rename(name)
}
```

`askYesNoAsync(text)` renvoie une promesse de booléen. Attendre cette promesse
avant toute mutation ou navigation, y compris dans le parent qui appelle la
méthode de confirmation. Les variantes à callbacks `askYesNo(text, callback)`
et `askYes(text, callback)` restent disponibles ; la seconde appelle le callback
seulement pour Oui. `askInput(title, label, value = '')` renvoie la valeur ou
`null` à l'annulation. La validation métier reste au serveur.

Une seule question est affichée à la fois : une nouvelle question abandonne
l'attente précédente, qui reçoit `false`. `hideModaleQuestion(answer = false)`
résout l'attente en cours, et un texte absent répond `false` sans attendre. La
question est au-dessus du voile d'attente et du succès, sous les messages
d'erreur.

Pour un choix personnalisé, `showModaleQuestion(text, options, callback)`
alimente la même modale : `options` associe chaque valeur de réponse à son
libellé, et le callback reçoit la valeur choisie. Voir
[`modal_question.vue`](../src/ria/src/components/common/modales/modal_question.vue).
Utiliser ces dialogues communs plutôt que `window.confirm`.

Après une attente, revérifier la cible si l'utilisateur a pu changer de page,
de sélection ou de brouillon. Une confirmation ancienne ne doit pas s'appliquer
à une autre ressource. Les commandes communes de l'éditeur de pages appliquent
déjà cette règle ; les réutiliser.

## Stores et client API

Les stores suivent une factory `{ get(vueApp, application) }` enregistrée dans
[`application/stores.js`](../src/ria/src/application/stores.js). Exemple
réel : [`admin_menus.js`](../src/ria/src/stores/admin_menus.js).

```js
export const useExampleStore = {
    get(vueApp, application) {
        return defineStore('example', {
            state: () => ({ items: [], selectedId: null }),
            getters: {
                app: () => application.stores.useAppStore(),
            },
            actions: {
                async load() {
                    const result = await application.api.get('/chemin/api')
                    this.items = result.items ?? []
                },
            },
        })
    },
}
```

Importer `defineStore` depuis `pinia` et ajouter la factory au registre. Ne pas
mettre une instance de store dans `state`. Le getter `app` d'un store métier
désigne le **store global** : `this.app.showModaleWait()` et
`await this.app.askYesNo('…')`. Dans un composant, utiliser le mixin
`askYesNoAsync()` et les autres méthodes directement.

Les actions capturent `application.api` ; elles ne reçoivent pas `api` en
argument. Après une écriture, recharger ou mettre à jour les données du store
pour refléter le résultat serveur, puis retrouver la sélection par ID.

Le [client API](../src/ria/src/application/api.js) expose :

| Appel | Résultat / particularité |
| --- | --- |
| `get(url, params, false, options)` | Paramètres de requête, réponse JSON directement. |
| `post(url, params, false, options)` | Envoi des données ; `options` est facultatif. |
| `get(url, params, true)` | Téléchargement : `{ data, fileName, contentType }`, avec `data` de type Blob. |

Chaque requête est bornée dans le temps : 30 s pour une action courante, 10 min
avec `{ longRequest: true }` pour une opération lourde (téléversement, mise à
jour, migration), ou une valeur propre via `{ timeout }`. `{ silent: true }`
supprime la modale commune d'un appel d'arrière-plan qui présente son propre
message. Un serveur injoignable ou un délai dépassé affiche désormais un message
au lieu de rester muet. Une réponse HTML inattendue sur une route API
(redirection, page d'erreur) est rejetée et signalée, jamais traitée comme un
succès.

Le client sérialise les objets imbriqués des paramètres en JSON et modifie
l'objet de paramètres fourni. Construire un payload neuf, par exemple
`{ menuId, data: draft }`, au lieu de lui passer directement l'état réactif à
conserver. Un `FormData` est transmis tel quel. Le CSRF est ajouté aux POST de
même origine via `X-CSRF-Token` ; ne pas recréer un client axios métier qui
perdrait ce mécanisme et les messages communs. Les formats attendus par PHP
restent ceux déclarés dans les paramètres de la route.

## Sous-écrans d'administration par URL

Un écran d'administration dont la liste ouvre une édition utilise des routes du
shell au lieu d'une modale : la liste, la création et l'édition ont chacune leur
URL, sous le chemin de la page pour que la barre latérale reste active et
qu'un rechargement du navigateur retombe sur le même écran. Formulaires,
Dataviz, Menus, Espaces et SSO suivent ce contrat.

- Déclarer les routes dans [`main.js`](../src/ria/src/main.js) à côté de celles
  de la page, avec `meta: { page: '<page>' }`, et retirer la page des routes
  générées automatiquement pour ne pas déclarer deux fois le chemin de liste.
- L'écran racine lit la ressource affichée dans `$route.params` (identifiants
  numériques validés) et choisit le sous-écran ; il ne conserve pas la
  sélection dans le store, l'URL reste la source de vérité.
- Après une écriture : recharger le store, puis naviguer. La liste est alors
  reconstruite depuis le serveur, jamais depuis un instantané de formulaire.
- Le shell ne rend pas de `<router-view>` : l'option `beforeRouteLeave` d'un
  composant enfant n'est jamais appelée. Le formulaire expose `canLeave()` et
  la page l'appelle depuis `this.$router.beforeEach`, en retirant ce garde dans
  `beforeUnmount()` (voir `forms/index.vue` et `menus/index.vue`).
- Un sous-écran de formulaire garde les raccourcis communs : `ctrl-s` sur
  **Enregistrer**, `esc` sur **Retour**.

Largeurs : un conteneur à largeur maximale sur la racine de la page garde les
tableaux et leur barre d'outils groupés sur grand écran, et les tableaux
occupent 100 % de ce conteneur. Un formulaire de sous-écran se limite à 800 px
pour garder des champs lisibles.

## Cloche de notifications

La boîte de réception n'a ni page ni type de menu : la template principale
écrit un emplacement `data-page-vue="core/notification-bell"` dans son en-tête,
uniquement pour un visiteur connecté et si l'option `notification_bell_enabled`
est active. Le composant est enregistré par `main.js` dans le registre public, donc
monté hors de toute racine applicative Vue, y compris sur les pages RIA de
l'administration qui n'utilisent que le header de la template.

Le store `notifications` appelle `/notifications/api` : liste paginée par
keyset, compteurs, marquage vu/traité. Toutes les lectures et marquages
filtrent `ui = 1` ; une notification masquée par la préférence UI reste en base
pour ses livraisons. Le badge compte les `seen_date IS NULL AND ui = 1`.
À l'ouverture du panneau, les lignes affichées passent à `seen_date` ; un clic
sur une ligne ou « Tout marquer comme traité » renseigne `handled_date`. Le
badge est relu au chargement, au focus, au retour sur l'onglet et toutes les
soixante secondes lorsque la page est visible.

Chaque ligne non lue porte une puce pleine à droite du badge de Space, avec un
fond neutre très léger et un titre gras. Une notification est « lue » quand
`handled_date` est renseigné : le clic ou « Tout marquer comme traité » retire
la puce. Le badge, lui, compte les `seen_date IS NULL` ; il ne faut pas le
confondre avec le repère de non-lu, qui persiste après l'ouverture et jusqu'au
clic. La bordure gauche reste la sévérité (`warning`/`error`).

Le bouton occupe la hauteur du header et reprend `--theme-menu-hover-bg` et
`--theme-menu-hover-color` au survol. Sur mobile (moins de 992 px), la cloche
précède le hamburger et le panneau se rattache au header au lieu de la cloche,
pour occuper la largeur disponible sans déborder ; sur desktop, il reste
aligné sous la cloche et collé au header.

Le panneau affiche tous les Spaces de l'utilisateur, avec le titre du Space de
chaque ligne. Le corps est du texte brut : l'afficher par interpolation Vue,
jamais avec `v-html`. Le chemin interne `url_path` est déjà validé à l'émission
et sert de `href` à la ligne.

La cloche accepte aussi la prop `preferencesUrl` (chaîne vide par défaut). La
template y passe l'URL publique de l'élément de menu choisi pour la page des
préférences ; le panneau affiche alors en pied le lien « Gérer mes préférences
de notification ». La publication, la langue et l'ACL sont contrôlées côté PHP
lors du calcul de cette URL : Vue ne fait qu'afficher le `href` reçu.

## Préférences de notifications

Le composant d'éditeur de page `core.notification-preferences` monte le
composant public `core/notification-preferences`, enregistré dans
`main.js` par `registerPublicPageComponent`. Il s'adresse aux visiteurs
connectés : le PHP affiche une invitation pour les autres, et le composant Vue
rend le même message avant de charger l'API.

Le store `notification_preferences` appelle les routes personnelles
`/notifications/api/preferences` ; le compte vient de la session et le CSRF est
ajouté par le client commun. La matrice est renvoyée complète par le serveur
(événements, canaux globaux et connexions, valeurs effectives). L'écran
modifie les valeurs puis envoie toutes les lignes `rows` ; le serveur supprime
les lignes égales aux défauts. Une case activée propose « Mes actions » et
« Actions des autres ». La colonne `ui` est active par défaut et se règle comme
les autres ; les canaux externes sont désactivés par défaut. Les événements
sont regroupés dans la matrice par le libellé `ui_group` renvoyé par le
serveur ; l’ordre des thèmes suit leur première apparition dans le registre.

La section **Connexions** est placée avant la matrice des préférences, qui peut
devenir longue avec le temps. Elle liste le canal email global (test uniquement,
adresse du compte) et les connexions Telegram, Slack, Discord, ntfy et webhook
générique du compte. Le sélecteur de type est construit avec `core_providers` et
`extension_providers` renvoyés par la matrice : le webhook générique n'apparaît
que pour un compte qui possède `NOTIFICATION_CHANNEL_WEBHOOK`. La modale
d'ajout et de modification utilise `modal`, `input_switch` et les contrôles
Bootstrap communs ; un secret vide conserve la valeur enregistrée. Le test
d'envoi affiche un succès ou un avertissement à partir du code stable renvoyé
par l'API, jamais le secret. Aucun appel de cette section ne doit être protégé
par un `v-html` : titres et corps sont du texte brut.

## Tableau de bord Dataviz

Le composant d'éditeur de page `dataviz.dashboard` monte le composant public
`dataviz/dashboard`, enregistré dans `main.js` par
`registerPublicPageComponent`. Le PHP applique la visibilité de la page, la
publication du dashboard puis son rôle requis, et transmet la configuration,
les données initiales et l'indicateur `refresh_enabled`.

Le composant public affiche les onglets, les paramètres et les widgets dans une
grille de 12 colonnes. Le changement d'un paramètre appelle
`POST /dataviz/api/dashboard` avec `dashboard_id` et les valeurs ; le serveur
relit le dashboard publié et revérifie le rôle avant de renvoyer les données.
Aucune route publique de chart ou de dataset n'existe.

## Administration du journal

La page `journal` du shell d'administration est une page dédiée, pas un onglet
du Système. `pages/administrator/index.vue` l'importe, l'affiche quand
`page === 'journal'` et l'ajoute au menu avec la permission `SYS_EVENT_READ`.
`hasJournalPermission` vérifie le droit sur au moins un Space ; le service
d'API renvoie ensuite la liste des Spaces autorisés.

Le store `admin_journal` charge `/administrator/api/journal`, puis les routes
`events`, `events/{id}` et `deliveries`. L'écran propose un sélecteur de Space
et deux onglets : **Événements** (filtres type/catégorie/acteur/date, texte
brut d'une notification, détail JSON, catalogue des définitions) et
**Livraisons** (filtres
canal/statut/date, texte envoyé brut, code d'erreur, aucune relance). Le corps
est affiché par interpolation dans un `<pre>` : un contenu HTML reste visible
sous forme de texte et n'est jamais rendu. Les listes sont paginées côté
serveur.

## Composants globaux à réutiliser

Les noms ci-dessous viennent de `registerGlobalComponents()`. Les utiliser
directement dans les templates, sans import ni déclaration locale.

| Besoin | Nom enregistré | Repère |
| --- | --- | --- |
| Fenêtre d'édition | `modal` | Slots `header`, `body`, `footer` ; props `visible`, `width`, `closable`, `fullScreen`, `maxHeight` ; événement `close`. |
| Onglets d'interface | `tabs`, `tab` | `tabs :default-index="0"`, puis `tab label="…" icon="…"`. Le contenu reste monté avec `v-show`. |
| Formulaire défini en PHP | `form_renderer` | `v-model`, `definition`, `errors`, `context` ; [contrat](FORMS.md#rendu-vue). |
| Texte riche | `rich_text_editor` | TinyMCE auto-hébergé en mode GPL ; médias et IA selon le Space et les droits ; nettoyage d’un contenu collé et uniformisation des tableaux. |
| Source HTML / CSS / JSON / Mermaid / scénario | `code_editor` | CodeMirror, hauteur naturelle, lecture seule et vraies tabulations ; le mode `scenario` ajoute la coloration du langage, une complétion documentée et une aide à la signature. [Contrat](FORMS.md#champ-de-code). |
| Couleur et alpha | `color_input` | Contrôle partagé également par les formulaires ; [formats](FORMS.md#champ-couleur). |
| Booléen | `input_switch` | `v-model` booléen, `disabled`, événement `change`. |
| Icône | `icon_picker` | `v-model` des classes Font Awesome. |
| Sélection multiple par étiquettes | `checkboxes_dropdown` | Options `{ clé: libellé }`, `readOnly` ; les valeurs émises sont des chaînes. Reconvertir les IDs si le serveur exige des entiers. |
| Recherche puis ajout d'une option | `dropdown_list` | Événement `select` ; réutilisé par `core.select` avec `ui.picker`. |
| Menu / aide contextuelle | `b-dropdown`, `b-popover` | Composants internes ; ne pas supposer l'API d'une bibliothèque Bootstrap Vue externe. |
| Tableau en mémoire | `data-table` | Tri, filtres, sélection, pagination et export CSV optionnels. |
| Pagination pilotée par l'écran | `pagination` | Utile pour les listes paginées par l'API, comme les utilisateurs. |
| Suppression avec confirmation locale | `delete_btn` | Popover de confirmation puis événement `click`. Le parent réalise l'écriture. |
| Dépôt de fichiers | `file_dnd` | Contrôles de taille / extension, événement `files` ; la validation PHP reste nécessaire. |
| Copier du texte | `text_copy` | Événements `copied` et `copy-failed`, selon les possibilités du navigateur. |
| État / chargement | `saving_status`, `item_status`, `spinner` | Éviter de refaire ces indicateurs dans chaque écran. |
| Chat et lecteurs | `ai_chat`, `mediaplayer`, `sec_video` | Contrats dans [IA](AI.md) et [Médias](MEDIAS.md). |

Les autres noms, notamment `common_app`, `calendar`, `json_editor`, `CeItem`
et `CeHelperItem`, sont visibles dans le registre. Lire les props du composant
avant usage : certains contrôles ont des conventions distinctes de `disabled`.
`delete_btn` conserve son état de suppression après confirmation ; avec son
spinner par défaut, prévoir son retrait/recréation après succès ou vérifier
le comportement à rétablir en cas d'échec.

Exemple de fenêtre :

```vue
<modal :visible="editorOpen" width="800px" closable @close="requestClose">
    <template #header>Modifier</template>
    <template #body><!-- Champs du brouillon --></template>
    <template #footer>
        <button type="button" class="btn btn-primary ctrl-s" @click="save">Enregistrer</button>
        <button type="button" class="btn btn-outline-secondary esc" @click="requestClose">Fermer</button>
    </template>
</modal>
```

Le parent conserve `editorOpen` et décide de la fermeture : `modal` émet
`close`, sans modifier sa prop. `closeOnBg` est désactivé par défaut ; s'il est
activé, raccorder sa fermeture au même contrôle des modifications.

Pour `data-table`, définir les colonnes avec `key`, `label`, `sortable`, et
éventuellement `filter: 'search' | 'select' | 'custom'`. Les slots de cellule
et d'en-tête sont à vérifier dans le composant avant personnalisation. La
pagination et les filtres internes travaillent sur les éléments déjà chargés ;
ils ne remplacent pas une pagination serveur. Les libellés de colonne sont
rendus en HTML : ils doivent provenir du code de confiance.

Pour déplier un détail sous une ligne, combiner `clickable-row`,
`on-click-open-row` et le slot `nested_row` ; la prop `openedRows` permet
d'ouvrir une ligne depuis un bouton et l'événement `update:row-opened` signale
la ligne ouverte. Le contenu du détail reste à charger par l'écran, qui doit
ignorer une réponse si la ligne ouverte a changé entre-temps.

### Couleurs du texte enrichi

Toutes les instances de `rich_text_editor` utilisent le sélecteur de couleur
Jodit pour le texte et le surlignage, sans bouton de template séparé. Les
variables de `conf.getTemplateColors()` sont proposées en premier dans la
palette, sous forme d’entrées `var(--nom)`, suivies des 22 teintes fixes
historiques. Sans catalogue, seules ces 22 teintes restent affichées. Aucun
paramètre propre à l’éditeur de pages n’est nécessaire.

Le HTML conserve `var(--nom)` ; les variables suivent donc la template au rendu.
Pour les pastilles du sélecteur, les couleurs du thème du Space courant sont
résolues à l’initialisation en hexadécimaux. Cette capture sert uniquement à
l’aperçu et ne modifie pas le contenu enregistré. Après un changement de thème,
remonter l’éditeur pour actualiser cette capture.
Le document qui affiche le HTML doit fournir les définitions CSS correspondantes,
y compris hors du site ; une variable absente suit les règles CSS d’héritage.

La purification HTML commune conserve uniquement la forme exacte `var(--nom)`
sur les propriétés `color` et `background-color` des `span`. Le nom respecte
`--[a-zA-Z_][a-zA-Z0-9_-]{0,63}` et sa casse est conservée. Replis, commentaires,
URL, expressions et définitions de variables restent interdits. Cette validation
est syntaxique, sans accès à un Space ni au catalogue ; les styles structurés
des composants de page gardent leur validation supplémentaire par catalogue.

Le bouton « Code » placé à côté des actions de l’éditeur bascule entre le texte
enrichi et un éditeur CodeMirror en syntaxe HTML. Jodit reste monté et reprend
le HTML au retour ; les actions IA et de nettoyage lisent et remplacent le
contenu de la vue active. Le bouton source interne de Jodit est retiré, la vue
code étant portée par ce bouton. En vue code, les boutons « Formatter 2 espaces »
et « Formatter Tab » réindentent le HTML avec `js-beautify`, embarqué dans le
bundle sans appel réseau ; la correction reste annulable par `Ctrl+Z`. Les
espaces entre éléments inline peuvent changer le rendu, d’où un formatage à la
demande.

## Contrôles importés localement

Ces composants ne sont pas globaux ; les importer et les déclarer dans le
composant appelant, avec un chemin adapté à son emplacement.

| Composant / utilitaire | Usage |
| --- | --- |
| `common/MediaFileInput.vue` | Choix d'un fichier dans le Space explicite ; [options](FORMS.md#définir-un-formulaire). |
| `common/MediaPicker.vue` | Navigation et sélection ; `directoryOnly` pour choisir un dossier. |
| `common/LocalizedTextField.vue` | Chaîne / variantes par langue / clé ; [contrat](LOCALIZED_TEXT_FIELD.md). |
| `common/localizedText.js` | `selectLocalizedText(value, locale)` pour lire une variante sans modifier la valeur brute. |
| `common/Mermaid.vue` | Moteur partagé de diagrammes ; [contrat](SHORTCODES.md). |

Les formulaires et canevas de composants de page passent par leurs registres
explicites. Les mixins `pageComponentFormMixin.js` et
`pageComponentCanvasMixin.js` regroupent les besoins des composants Core ; ils
dépendent du store `admin_pages` et ne sont pas des mixins génériques pour
toutes les extensions. Voir [Composants de page](PAGE_COMPONENTS.md).

## Utilitaires du mixin et de tools

| Accès | Rôle / limite |
| --- | --- |
| `$ucFirst(text)` | Première lettre en majuscule ; `null` / vide donnent `''`. |
| `$date(date, format)` | Format Moment ; défaut `dddd DD/MM/YYYY à HH:mm`, `null` donne `''`. |
| `utcToLocal(value, options)` | Convertit une date UTC en heure locale du navigateur avec `Intl.DateTimeFormat` ; options de format surchargeables. |
| `tools.uuid()` | Identifiant aléatoire via `crypto.randomUUID()`. |
| `tools.escapeHtml(value)` | Échappe un texte destiné au HTML ; ne valide pas une URL. |
| `tools.html2text(html)` | Extrait le texte ; ne constitue pas un purificateur HTML. |
| `tools.getUrlParameters(name, url = null, decode = false)` | Lit un paramètre, renvoie `false` s'il est absent. `URLSearchParams` décode déjà la valeur ; éviter un second décodage involontaire. |
| `tools.setLocalStorageItem()` / `getLocalStorageItem()` | Préférences locales ; valeurs de type chaîne, sérialisation JSON à faire explicitement si nécessaire. |
| `tools.getLocalStorageItemBoolean(name, defaultValue)` | Seule la chaîne `'true'` donne `true` lorsqu'une valeur existe. |
| `tools.downloadFileFromContent(data, fileName, contentType)` | Crée puis libère une URL Blob de téléchargement. |
| `tools.quickPrintHtml(title, html, style)` | Impression de HTML fourni par le code ; n'assainit pas ses arguments. |

Ces helpers de date suivent la langue et le fuseau du navigateur. Pour un
contenu qui doit suivre la langue publique du Space, utiliser explicitement le
contexte documenté dans [Langues](LANGUAGES.md), sans supposer les deux identiques.
Ne stocker aucun secret dans localStorage.

Le rendu Markdown commun est fourni par
[`application/markdown.js`](../src/ria/src/application/markdown.js) :
`renderMarkdown(source)` utilise `marked` puis `DOMPurify`, sans HTML brut ni
images. Il est partagé par le chat IA et l’aperçu des fiches de catalogue.

`pubsub.on(event, callback)` renvoie une fonction de désabonnement : la conserver
et l'appeler dans `beforeUnmount` / `onBeforeUnmount`. `emit`, `off` et `once`
complètent le bus. L'état métier durable reste dans un store ; le bus sert aux
notifications entre composants du même contexte applicatif.

## Directives communes

Source : [`application/directives.js`](../src/ria/src/application/directives.js).
Elles sont enregistrées sur chaque application Vue.

| Directive | Comportement |
| --- | --- |
| `v-text-ml="text"` | Échappe le texte puis transforme les sauts de ligne en `<br>` ; utiliser `text ?? ''` pour effacer aussi une ancienne valeur devenue nulle. |
| `v-focus` | Donne le focus au montage ; aucun suivi ultérieur de la valeur. |
| `v-visibility="condition"`, `v-visible="condition"` | Bascule `visibility` en conservant la place dans la mise en page. |
| `v-pointer-event-none="condition"` | Retire les interactions au pointeur si vrai ; ne bloque pas toutes les interactions clavier. |
| `v-opacity-50="condition"` | Opacité à 50 % si vrai ; aucun contrôle d'accès. |
| `v-prevent-double` | Suspend les clics au pointeur pendant une seconde. |
| `v-single-click` | Coupe les clics au pointeur après le premier, sans réactivation automatique. |
| `v-single-click-icon` | Même principe, masque l'icône et ajoute un spinner ; prévu pour un élément ensuite retiré ou une navigation. |
| `v-propagate-to-input` | Le clic sur le conteneur actionne son premier lien, bouton ou input ; arrête la propagation. La valeur `false` au montage désactive ce raccordement. |
| `v-acl-perm` | Masque selon une permission ; accepte `'MENU_CRUD'` ou `{ perm: 'MENU_CRUD', spaceId }`. |
| `v-acl-role` | Masque selon un rôle ; accepte son ID ou `{ role: roleId, spaceId }`. |

Ces directives n'assurent ni idempotence, ni autorisation serveur. Les variantes
qui ne se réactivent pas peuvent bloquer une nouvelle tentative après erreur :
préférer le voile d'attente pour un enregistrement réutilisable. `v-acl-perm`
et `v-acl-role` masquent le DOM ; ne pas leur confier la protection de données
qui n'auraient pas dû être envoyées au navigateur.

## Styles et mixins SCSS

Réutiliser les classes Bootstrap et les utilitaires existants dans
[`styles/utils.scss`](../src/ria/src/scss/styles/utils.scss) et
[`styles/tools.scss`](../src/ria/src/scss/styles/tools.scss) avant de
créer une nouvelle classe générale. Garder les styles propres à un composant
près de celui-ci ; les styles publics de page ont leurs feuilles communes.

[`base/_mixins.scss`](../src/ria/src/scss/base/_mixins.scss) fournit
`flex($direction, $justify, $align, $gap)`, `truncate` et `respond-to($bp)`.
Les seuils de `respond-to` viennent de `base/_variables.scss` : `sm=480px`,
`md=768px`, `lg=1024px`. Ils diffèrent des breakpoints Bootstrap ; pour les
formats de l'éditeur, réutiliser `pagePreviewViewports` et la grille existante.
Charger explicitement les mixins avec `@use` dans la feuille qui les emploie,
sans supposer leur injection automatique dans les styles de chaque composant.

### Polices par défaut

Les styles Bootstrap communs utilisent Arial pour le texte et Georgia pour les
titres, avec leurs piles de repli système. Aucune police TTF n'est embarquée par
le thème. Les choix de Main réutilisent la [bibliothèque partagée](FONTS.md) :
les cinq polices système et les familles installées explicitement.

### Menu et pied de page de la template Main

Les champs « Menu principal » et « Page de pied de page » sont facultatifs et
valent `null` par défaut. Le sélecteur permet de revenir à cette valeur ; les
catalogues valident les identifiants proposés et acceptent `null` pour un champ
facultatif. Le menu principal et la page de pied de page doivent appartenir au
Space configuré ou à un de ses parents ; la page doit aussi être publiée. Les
catalogues ne listent que les éléments accessibles avec `MENU_READ` ou
`PAGE_READ`, et l'enregistrement refuse un menu ou une page hors de ce
périmètre. Sans menu, le header affiche une
invitation à le configurer ; sans page de pied de page, le footer n'est pas
rendu. Les valeurs déjà enregistrées restent utilisées. Sur une installation
neuve, la migration initiale fournit explicitement au Space racine la
configuration Main, avec le menu 1 et la page 3 ; les autres configurations
utilisent les défauts du formulaire.

### Couleurs de la template Main

L'onglet « Thème : couleurs » regroupe ses réglages sous sept repères visuels :
Palette du thème, Page et composants, Header, Menu, Bandeau du titre, Fil
d’Ariane et Footer.
Les repères utilisent les notes du formulaire (`core.note`), sans valeur
soumise ni stockée. Les couleurs du menu sont ordonnées par état : fond et
texte au survol, puis fond et texte actifs.

Dans « Thème : couleurs », les fonds de page et de composants sont indépendants :

- `theme_body_bg` (« Fond de page (body) ») définit `--theme-page-bg`.
  Seul le sélecteur `body` l'utilise par défaut.
- `theme_components_bg` (« Fond des composants ») définit `--bs-body-bg`
  et `--bs-body-bg-rgb`, utilisés par les champs, cartes, modales et autres
  composants Bootstrap ou de page qui référencent cette couleur de base.
  Les fonds des surfaces claires et secondaires restent des réglages distincts.

Sans `theme_components_bg`, le rendu reprend `theme_body_bg` (blanc par défaut).
Le hook `MainTemplate\Template::prepareConfigForEditor()` initialise aussi le
nouveau champ depuis l'ancienne couleur avant l'application des défauts du
formulaire : ouvrir puis enregistrer une configuration existante conserve son
apparence. Une fois les deux couleurs enregistrées, elles évoluent séparément.
Les valeurs restent validées en hexadécimal opaque par le formulaire et par
`CssHelper` avant leur insertion dans le CSS.

Les palettes de template proposent les deux variables. Les références déjà
enregistrées à `var(--bs-body-bg)` suivent le fond des composants ; utiliser
`var(--theme-page-bg)` pour suivre désormais le fond de page. Un composant
transparent laisse naturellement apparaître le fond placé derrière lui.
Le SCSS personnalisé est chargé après le thème et peut surcharger ces règles.

Le header, le bandeau du titre de page et le footer disposent chacun d'un fond
et d'une couleur de texte, toujours dans « Thème : couleurs » :

| Zone | Paramètres | Variables CSS | Cible de la template |
| --- | --- | --- | --- |
| Logo et navigation | `theme_header_bg`, `theme_header_color` | `--theme-header-bg`, `--theme-header-color` | `.main-template-header` et sa `.navbar` |
| Titre de page | `theme_subheader_bg`, `theme_subheader_color` | `--theme-subheader-bg`, `--theme-subheader-color` | `.main-template-subheader` |
| Fil d’Ariane | `theme_breadcrumb_bg`, `theme_breadcrumb_border_color`, `theme_breadcrumb_border_width`, `theme_breadcrumb_padding_y`, `theme_breadcrumb_padding_x` | `--theme-breadcrumb-bg`, `--theme-breadcrumb-border-color`, `--theme-breadcrumb-border-width`, `--theme-breadcrumb-padding-y`, `--theme-breadcrumb-padding-x` | `.main-template-breadcrumb` |
| Pied de page | `theme_footer_bg`, `theme_footer_color` | `--theme-footer-bg`, `--theme-footer-color` | `.main-template-footer` |

Sans réglage dédié, les fonds du header, du bandeau et du footer reprennent
`theme_surface_bg` ; le texte du header reprend `theme_body_color`, celui du
bandeau reprend `theme_heading_color` et celui du footer vaut `#212529`. Le fil
reprend le fond du bandeau tant qu’aucun fond propre n’est enregistré. Le hook
d’édition initialise ces reprises avant les défauts du formulaire, puis les
couleurs sauvegardées deviennent indépendantes. Les variables de fond et de
bordure du fil sont aussi proposées dans les palettes de l’éditeur ; les
épaisseurs et marges restent des nombres du formulaire.

Le fil d’Ariane possède son propre fond, sa bordure basse et ses marges
intérieures. L’épaisseur de bordure va de 0 à 10 px ; les marges intérieures
vont de 0 à 50 px en vertical et de 0 à 100 px en horizontal. Sans valeur
enregistrée, le fond reprend celui du bandeau, la couleur de bordure reprend
`theme_border_color` et l’épaisseur et les marges valent 0 : l’apparence
existante est conservée. Le rendu du fil appartient à MainTemplate ; une autre
template peut l’ignorer ou produire son propre balisage.

Les classes `bg-light` et `text-dark` sont retirées des zones concernées car
leurs règles prioritaires empêcheraient les nouvelles couleurs de s'appliquer.
La navigation conserve les opacités Bootstrap pour ses liens ordinaires (65 %)
et désactivés (30 %) ; le bouton mobile suit aussi la couleur du header.
Les couleurs des liens principaux au survol et à l'état actif possèdent leurs
réglages dédiés décrits ci-dessous. Les menus déroulants conservent leur propre
fond et leurs couleurs de composants Bootstrap.
Le texte du footer s'applique aussi aux titres et liens sans couleur spécifique.
Les couleurs explicitement définies dans la page de footer restent prioritaires ;
un bloc opaque peut aussi masquer son fond. Les sélecteurs sont propres à Main
pour ne pas toucher les headers et footers des modales ou composants de page.

### Couleurs des états du menu principal

Dans « Thème : couleurs », quatre paramètres définissent les couleurs des
entrées principales du menu du header :

| Paramètre | Variable CSS générée | Défaut sans réglage |
| --- | --- | --- |
| `theme_menu_hover_bg` | `--theme-menu-hover-bg` | Blanc `#FFFFFF` |
| `theme_menu_active_bg` | `--theme-menu-active-bg` | Fond du header |
| `theme_menu_hover_color` | `--theme-menu-hover-color` | Texte du header |
| `theme_menu_active_color` | `--theme-menu-active-color` | Texte du header |

Ces couleurs sont validées en hexadécimal opaque côté formulaire et rendu CSS.
Le hook d'édition initialise les valeurs reprises du header avant les défauts
du formulaire ; après sauvegarde, elles évoluent indépendamment. Les quatre
variables sont aussi disponibles dans les palettes de l'éditeur.

`styles/main-template.scss` applique les variables aux `.nav-link` directement
sous les `.nav-item` de la `.navbar-nav` principale dans le header. Le survol
et `:focus-visible` partagent les mêmes couleurs ; `.active` reste prioritaire
même au survol ou au focus. Les entrées désactivées sont exclues. Les titres de
sous-menu sans URL, rendus en `span.nav-link`, suivent les mêmes règles.
Les éléments des listes déroulantes gardent leurs couleurs Bootstrap : les
sélecteurs ne ciblent ni `.dropdown-item`, ni les menus d'autres composants.
Le fond blanc de survol autrefois fixé dans le SCSS est remplacé par la variable.

### Hauteur du header de la template Main

Dans « Thème : composants », `theme_header_height` (« Hauteur du header »)
accepte une valeur de 40 à 200 pixels, avec 80 par défaut. Le formulaire valide
ces bornes côté serveur ; le rendu borne également les valeurs numériques déjà
stockées et utilise le défaut pour une valeur absente ou non numérique.
Le CSS généré définit uniquement `.main-template-header { --header-height: 80px; }`
(avec la valeur choisie). La feuille `styles/main-template.scss` consomme
`var(--header-height)` pour la hauteur du header et de sa navbar.

### Hauteur du logo de la template Main

Dans « Général », juste après le choix du logo, `theme_logo_height` (« Hauteur du logo ») accepte
une valeur de 20 à 200 pixels, avec 40 par défaut. Le formulaire valide ces bornes
côté serveur et le rendu borne aussi les valeurs numériques déjà stockées.
Le CSS généré applique directement `height: 40px` (avec la valeur choisie) et
`width: auto` à `.main-template-header .navbar-brand > img` pour conserver les
proportions de l'image. La hauteur du logo est indépendante de celle du header.

### Thème de l'administration

L'administration a un thème unique, inspiré du panneau latéral et du bandeau de
titre de l'écran LMS, lui-même inspiré de Joomla. Il n'existe plus de variante
`classic`/`modern` ni de réglage `theme_admin_ui` dans la template Main. Les
tableaux, cartes et formulaires ne sont pas restructurés : ils gardent les
classes et le thème Bootstrap de la template. Seule la couleur des bordures
est rehaussée dans l'administration pour les détacher du fond clair. Les
onglets portent leur propre style dans le composant commun.

Les styles sont dans `src/ria/src/scss/themes/admin/` :

| Fichier | Rôle |
| --- | --- |
| `_variables.scss` | Valeurs par défaut réglables du panneau latéral, du bandeau et du contenu. |
| `_tokens.scss` | Conversion des variables SCSS en tokens `--admin-*` sur `.administrator-page`. |
| `_base.scss` | Structure : racine, bandeau, contenu, panneau latéral, sections repliables, bordures rehaussées, bordure haute des en-têtes de tableau et responsive. |
| `_index.scss` | Importé par `scss/main.scss`. |

Sous 768 px de large, le panneau latéral se replie par défaut sur une seule
ligne « Menu administration ». Le bouton l'ouvre sur une hauteur d'écran et la
navigation défile à l'intérieur ; le choix d'une page le replie, y compris
lorsqu'un changement de route vient d'ailleurs. Au-delà de cette largeur, le
bouton reste masqué et le panneau est toujours déplié.

Les groupes du panneau sont à plat, sans carte, fond alterné ni filet de
séparation. Les titres et les entrées occupent toute la largeur et les entrées
se suivent sans espace ni coin arrondi : le contenu d'un groupe ouvert forme un
seul bloc continu, comme dans Joomla. Le fond du panneau est réglé par
`--admin-sidebar-bg` (bleu foncé).

Sur grand écran, le bouton de l'en-tête réduit le panneau en une colonne
d'icônes de `--admin-sidebar-rail-width` (72 px). Les libellés restent dans le
document pour les lecteurs d'écran et s'affichent en infobulle, les titres de
groupe passent en très petit texte tronqué, et toutes les entrées restent
déployées. Le choix est mémorisé ; le rail ne s'applique pas sous 768 px.

La barre de défilement du panneau et de son contenu mobile reprend les couleurs
sombres du thème (`--admin-sidebar-scrollbar-thumb`,
`--admin-sidebar-scrollbar-thumb-hover`, `--admin-sidebar-scrollbar-track`) avec
`scrollbar-color`/`scrollbar-width` et le repli `::-webkit-scrollbar` ; un
navigateur sans personnalisation garde sa barre habituelle.

Les composants consomment uniquement les tokens `--admin-*`. Pour préparer un
réglage par template, surcharger ces tokens sur `.administrator-page` ; ne pas
les redéfinir sur `:root`, car le CSS généré par la template est chargé après
le bundle en production. Une déclaration portée par la racine admin gagne par
héritage, quel que soit l'ordre des feuilles. Les valeurs SCSS restent la
source des défauts.

Le token `--admin-border-color` remplace localement `--bs-border-color` et
`--bs-border-color-translucent` sur `.administrator-page`. Bootstrap garde ses
cartes, ses champs et ses tableaux, mais leurs bordures ne se fondent plus
dans le fond clair. La bordure du bandeau de titre utilise la même valeur.

### Onglets

`components/common/Tabs.vue` porte le style par défaut des onglets : un trait
de 2 px sous l'onglet actif, sans fond ni cadre. Il s'applique à tous les
usages du composant, y compris le panneau étroit de l'éditeur de pages. Les
tokens `--tylms-tabs-*` sont définis sur `.tylms-tabs` et peuvent être
surchargés par la template : `--tylms-tabs-gap`, `--tylms-tabs-border-color`,
`--tylms-tabs-border-width`, `--tylms-tabs-color`,
`--tylms-tabs-hover-color`, `--tylms-tabs-active-color` et
`--tylms-tabs-content-padding-top`. Les valeurs par défaut suivent les
variables Bootstrap `--bs-border-color`, `--bs-secondary-color`,
`--bs-emphasis-color` et `--bs-primary`. Le composant accepte aussi `v-model`
(index actif) pour un écran qui pilote l'onglet depuis son store, comme le
Journal. Aucune prop de variante n'est ajoutée tant qu'un écran n'a pas besoin
d'un autre rendu.

L'administration ajoute seulement une bordure haute aux en-têtes de tableau,
de la même couleur que leur bordure basse, pour les détacher du fond clair.
Les autres styles de tableaux, cartes et formulaires restent ceux de la
template.

### Sections de la barre latérale

Le shell `pages/administrator/index.vue` rend les sections du Core et celles
déclarées par les extensions avec le même balisage : un bouton de section
(`aria-expanded`, `aria-controls`), un chevron et une liste de liens. Chaque
section peut être repliée, mais un seul groupe peut être ouvert à la fois :
ouvrir un groupe referme le précédent, et le refermer ne laisse aucun groupe
ouvert. L'état est conservé dans `localStorage` sous
`tycms.admin.sidebar.sections.v1` ; un ancien état comportant plusieurs
groupes ouverts est ramené au premier. Lors d'une navigation, le groupe
contenant la rubrique active est le seul ouvert. Sans préférence enregistrée,
le tableau de bord ouvre le premier groupe marqué ouvert par défaut.

Les extensions déclarent leurs pages avec `registerAdminPage()` et, pour une
extension sans composant monté, une section de liens avec
`registerAdminSidebarSection()`, depuis leur `registerFrontend()` et avant le
montage de la racine Vue. Les pages fournissent une route, un composant, des
props facultatives et une section ; le shell ajoute les routes, monte le
composant dans `administrator-content` et regroupe les entrées. Une page
`hidden: true` conserve sa route sans entrée de menu, par exemple un éditeur.
Le contrat complet, la validation, les routes et les filtres
`permission`/`extension` sont décrits dans
[Extensions](EXTENSIONS.md#page-dadministration-dextension).
L'affichage n'est jamais une autorisation : le contrôleur ou le WF de la page
refait son contrôle serveur.

Les pages d'extension sont remontées à chaque changement de route : deux
routes peuvent réutiliser le même composant avec des props ou un paramètre
différents sans conserver l'état de la précédente.

## HTML serveur et sécurité

Un composant global n'est utilisable comme composant Vue que dans un template
Vue compilé. Le HTML PHP conservé dans le slot initial et le HTML de `v-html`
ne compilent ni directives, ni expressions Vue. Le bootstrap possède un montage
spécifique pour `sec_video` avec ses seules props littérales : [contrat](MEDIAS.md#balise-sec_video-dans-le-html-php).

Échapper les textes et attributs ; purifier le HTML éditorial selon son contrat
PHP. DOMPurify dans un aperçu Vue ne remplace pas le contrôle serveur. Les
registres Vue, chemins de composants et imports dynamiques restent des listes
de confiance définies par le code. La CSP et l'isolation des aperçus sont
décrites dans [Architecture](ARCHITECTURE.md#politique-de-sécurité-http).

## Navigation dans l’administration

La racine Vue `administrator/index` installe un routeur Vue Router à fragment.
Les pages Core suivent leur groupe (`#/system/information`, `#/system/updates`,
`#/administration/spaces`, `#/content/pages`, `#/users/roles`, etc.) ;
`#/dashboard` est l'entrée autonome. La table `adminPagePaths.js` porte ce
mapping. Le bandeau affiche le `label` de la page courante et le libellé de sa
section en sous-titre ; les pages ne répètent plus ce titre dans leur contenu. Les anciennes URL à un seul segment (`#/info_system`, `#/extensions`,
`#/ty_catalog`, etc.) sont redirigées vers la nouvelle page. Le routeur porte
les rubriques du menu et les pages d'extension ; leurs routes sont ajoutées à
partir du registre `adminPageRegistry.js`. Les éditeurs et modales internes
des pages Core ne créent pas de routes, sauf l'atelier de pages qui expose sa
propre URL `#/content/pages/{id}/edit` ; la création se fait par un formulaire
Nom/Space/Type qui ouvre ensuite cette URL. Le routeur ne rend aucun composant :
`App` choisit l’écran à partir de `$route`, et les routes déclarent un composant
vide pour satisfaire Vue Router. Une route de page d'extension porte
`meta.adminPageId` ; le shell y monte le composant déclaré. Une adresse
inconnue, une rubrique indisponible ou une adresse sans rubrique affiche le
tableau de bord, première rubrique accessible. Le shell présente des
raccourcis vers les autres rubriques accessibles et, pour ROOT, l’état des
mises à jour décrit dans [le guide des mises à jour](SYSTEM_UPDATES.md).

Le menu et l’historique passent par les confirmations de sortie des écrans IA,
modèles d’e-mails et atelier de pages. L’atelier ferme son document uniquement
après une navigation acceptée. Les permissions du menu limitent l’interface ;
les workflows PHP restent responsables de l’autorisation des opérations.
La rubrique `logs`, [Journaux](LOGGING.md), est réservée à ROOT sur le Space 1 ;
son store ne conserve qu’une page en mémoire et est vidé à la sortie.
