# Développer une extension

Les extensions installées sont partagées entre les releases du CMS. Leurs
classes PHP restent sous `src/extensions/plugins/<Nom>`, `modules/<Nom>` ou
`templates/<Nom>`, avec les namespaces et points d’entrée décrits dans
[l’architecture](ARCHITECTURE.md#extensions-système-et-extensions-installées).
Le nom technique du dossier est en PascalCase (`Lms`, identifiant `plg_lms`).

## Dépôt et organisation

Chaque développeur peut créer son propre dépôt à partir du dépôt TyCMS, avec
un historique commun. `origin` désigne son dépôt et `upstream` le dépôt
officiel. Il fusionne un tag publié ou la branche de production depuis
`upstream` pour actualiser le CMS. Garder les changements métier dans les
extensions réduit les conflits. Aucun accès d’écriture au dépôt officiel
n’est nécessaire.

```text
src/extensions/plugins/Lms/
  Plugin.php
  Permissions.php
  Migration/
  Models/
  Controllers/
  version.json
  version.md
  frontend/
    package.json
    package-lock.json
    vite.config.mjs
    src/main.js
    src/LmsCatalogue.vue
    src/LmsLessonsPage.vue
    src/LmsLessonEditorPage.vue

src/public/assets/plg_lms/        # médias statiques de l’extension
  .vite/manifest.json
  build/                        # bundles générés, hors Git
    index.js
    main-<hash>.css
```

Une extension PHP seule conserve `getFrontendEntry(): null`. Une extension
Vue redéfinit cette méthode avec la clé de son entrée dans le manifeste Vite,
actuellement `src/main.js`. Cette entrée doit exporter
`registerFrontend(api)`, appelée et attendue par le Core avant tout montage.
L’extension LMS fournit « Liste des cours » dans la catégorie LMS de
l’éditeur : un canevas Vue vide avec un repère visuel, sans paramètres ni
rendu public. Elle fournit aussi des pages intégrées au shell
`/administrator`, une section **LMS** dans sa barre latérale, les permissions
métier et un catalogue administrable (catégories, cours, publications, topics
et leçons), avec une route par écran. Le catalogue public n’est pas encore
exposé.

## Socle Core TyCatalog

Le serveur de catalogue d’extensions repose sur TyCMS avec le plug-in système
`src/releases/vdev/core_extensions/TyCatalog/Plugin.php`, sous le namespace
`YTassy\Tycms\CoreExts\TyCatalog` et l’identifiant `plg_ty_catalog`.
Sa version suit `APP_VERSION`, comme les autres extensions Core.

Sans surcharge, il est chargé en DEV et désactivé en production. La clé
`Configuration.core_extensions_enabled['plg_ty_catalog']` accepte un booléen
explicite pour remplacer ce défaut dans les deux environnements.
Le socle déclare ses métadonnées, le schéma serveur (quatre tables), les
modèles et les permissions de catalogue. L’administration fournit la rubrique
**Catalogues TyCMS** lorsque l’extension est active : création et modification
des catalogues, références amies et clés de confiance ROOT. ROOT voit les
catalogues de tous les Spaces, peut éditer n’importe lequel et changer son Space
propriétaire depuis le formulaire, avec confirmation et journal. Les autres
comptes restent limités au Space courant. Les permissions sont globales au Space
propriétaire, sans délégation par catalogue. Les routes publiques, la publication
des versions signées et la distribution des archives sont fournies ; voir les
sections suivantes. La racine privée `ty_catalog_storage_root` est héritée de
`ConfigurationBase`, hors racine HTTP. Les décisions figées, le protocole et
les lots à réaliser figurent dans le [chantier TyCatalog](IA/CurrentWorks/TYCATALOG.md).
La licence optionnelle sera transmise par Core aux serveurs tiers ; sa gestion
côté TyCatalog est hors du périmètre initial.

## Publication dans TyCatalog

L’onglet Versions d’un catalogue accepte un dépôt local (ZIP, notes et
enveloppe de signature) ou une référence externe (URL du ZIP, URL des notes et
enveloppe). Le serveur vérifie l’enveloppe avec la clé publique du catalogue,
puis l’identité, la version, les notes et le ZIP par `ExtensionPackage`, placé
dans `framework/Extensions` et partagé avec le build. Aucun PHP déposé n’est
exécuté ; l’inspection du ZIP refuse liens, fichiers spéciaux, chemins
sortants, doublons et exécutables dans les assets.

Un dépôt crée ou corrige un brouillon. `EDIT` est nécessaire pour déposer et
`PUBLISH` pour publier, retirer ou réactiver. Une version publiée est immuable :
un nouveau contenu exige une nouvelle version. Le retrait ne libère pas le
numéro ; la réactivation re-vérifie les octets et la signature. Les paquets
locaux sont écrits sous `ty_catalog_storage_root` dans un dossier dérivé
`catalogs/<catalogue>/<extension>/<version>/<jeton>` ; une référence externe
conserve ses URL et ses empreintes signées, et ses octets sont contrôlés à la
réactivation. Les URL externes passent par un téléchargement HTTPS borné, sans
redirection et sans adresse interne.

Le dépôt et les transitions sont journalisés dans le canal `extensions` avec
les codes `TY_CATALOG_VERSION_DEPOSITED`, `TY_CATALOG_VERSION_PUBLISHED`,
`TY_CATALOG_VERSION_WITHDRAWN`, `TY_CATALOG_VERSION_REACTIVATED`, ainsi que
`TY_CATALOG_SIGNATURE_INVALID`, `TY_CATALOG_ARCHIVE_INVALID` et
`TY_CATALOG_REACTIVATION_REFUSED`.

### Rétention des versions et des ZIP

Chaque catalogue règle `keep_versions` et `keep_archives` (défaut 4, de 1 à
100). Après chaque publication et réactivation, et via **Nettoyer maintenant**,
chaque extension garde ses X versions les plus récentes, brouillons compris.
Au-delà, la ligne et ses fichiers locaux sont supprimés ; le numéro de version
est libéré. Parmi les versions conservées, les Y ZIP locaux les plus récents
sont gardés. Les autres archives locales sont supprimées et
`archive_removed_at` est renseigné ; métadonnées, notes et enveloppe restent en
base. Les références externes ne sont pas touchées. La dernière version publiée
et son ZIP local sont toujours conservés, même si un brouillon plus récent
occupe la fenêtre. Un échec de nettoyage est journalisé sans annuler la
publication.

### Publication distante par jeton

La publication peut aussi passer par un jeton Bearer, sans session
administrateur ni CSRF. ROOT crée et révoque le jeton depuis l’écran
**Catalogues TyCMS → Jetons** ; le secret est affiché une seule fois et stocké
sous forme de SHA-256. Il est limité à un catalogue, porte les droits `deposit`
et/ou `publish`, peut expirer et se révoque. Aucun accès CLI au serveur n’est
nécessaire, ce qui convient à un hébergement mutualisé.

Les routes `POST /tycms-catalog-api/v1/deposit`, `/reference`, `/publish`,
`/withdraw` et `/reactivate` appliquent les mêmes contrôles que
l’administration. En production, HTTPS est requis et le jeton n’est jamais
journalisé. Le client distant :

```bash
php build_extensions/tycatalog-publish.php
```

Copier `build_extensions/tycatalog-publish.sample.php` vers
`build_extensions/tycatalog-publish.local.php` (ignoré par Git) pour fixer
l’URL, le catalogue, le dossier `dist/` et le jeton. Appliquer `chmod 600` à ce
fichier. Sans argument, le client propose les actions et la liste des paquets.
Les options directes restent disponibles pour les scripts. Le jeton se lit dans
`TYCMS_TYCATALOG_TOKEN`, la clé `token` de la configuration locale ou l’option
`--token`. Le client refuse une URL non HTTPS hors localhost et ne suit pas les
redirections.

## Bibliothèque ESM et Import Map

Le build de chaque extension utilise Vite en mode bibliothèque ESM, avec son
propre lockfile. Réutiliser `src/tools/extension-vite.mjs` comme le fait LMS :
ce contrat externalise `vue`, `pinia`, `vue-i18n`, `vue-router` et
`@tycms/api/v1`. Toutes les extensions importent directement cette entrée
versionnée ; l’ancien alias `@tycms/api` n’est plus servi. Les bibliothèques
privées de l’extension restent dans son build.
Un test Node contrôle que les frontends installés n’importent que cette entrée
publique, ne sortent pas de leur dossier et n’accèdent pas aux propriétés
implicites du mixin Core.
Les versions du compilateur Vue et de Vite sont verrouillées dans son projet ;
elles doivent rester compatibles avec le runtime fourni par le CMS.

MainTemplate demande les balises à `$this->coreServices->frontend()->renderTags()`.
Le helper construit une seule Import Map avant les modules : les runtimes
partagés proviennent des assets locaux du Core, `@tycms/api/v1` de son entrée versionnée
publique et `@extensions/<identifiant>` de chaque extension déclarée.
L’installation d’une extension compilée ne nécessite aucun build du Core.
Le build conserve les médias statiques du dossier public et écrit uniquement
ses bundles dans `build/`, avec son manifeste sous `.vite/`. Les manifestes
sont obligatoires pour les frontends compilés ; leur absence
est signalée comme une erreur de déploiement, sans suppression silencieuse de
l’interface. Les CSS des dépendances statiques sont chargés avant ceux de
l’entrée. Les CSS des composants différés d’une bibliothèque sont aussi chargés au
rendu initial : le mode bibliothèque ne fournit pas le préchargement CSS
d’une application Vite. Leurs chunks JavaScript restent différés.

En DEV, Vite 8 transforme normalement les imports nus. Le plugin commun
`shared-esm.mjs` les résout donc vers des identifiants URL réservés
`https://esm.tycms.invalid/<module>`, que la même Import Map remappe vers les
fichiers locaux. Aucun appel réseau à ce domaine n’est prévu. L’optimiseur
des dépendances utilise le même contrat pour éviter d’embarquer une seconde
copie de Vue. En production, les bundles conservent les imports nus.
Les runtimes sont compilés en variantes `runtime/dev` et `runtime/prod` ;
ils sont indépendants des serveurs Vite et identiques pour tous les bundles
d’une page. Ne pas importer directement les paquets internes `@vue/*` ni les
fichiers source privés du Core depuis une extension.

Les extensions ne fournissent pas de fragments d’Import Map libres : le Core
conserve les noms réservés. Les chemins des manifestes, les fichiers absents
et les liens sortants sont contrôlés. La map est encodée en JSON protégé et
autorisée par un nonce CSP propre à la réponse, sans `unsafe-inline` pour les
scripts. Une template personnalisée doit rendre ce même contrat ; une réponse
qui définit sa propre CSP doit aussi y autoriser ce nonce.

## API d’extension versionnée (V1)

Chaque extension possède son API publique. Pour Core, le paquet
`src/releases/vdev/core_extensions/Core/ExtensionApi/V1`, sous le namespace
`YTassy\Tycms\CoreExts\Core\ExtensionApi\V1`, porte la surface versionnée. Les
contrats ne doivent dépendre ni des helpers, ni des modèles ORM, ni d’une
classe d’implémentation de Core ; un test d’architecture du dépôt contrôle
cette règle. Security et Form suivent le même principe : l’attribut WAF et les
contrats de questions vivent dans leur `ExtensionApi/V1` respectif. Le runtime
Form y est également passé, avec sa façade `FormServices`. Automation expose
aussi son API V1 et son langage de scénarios versionné ; sa façade
`AutomationServices` fournit les déclencheurs et le tampon d’événements aux
extensions hôtes, ainsi que les notifications d’automatisation. Les handlers
d’action V1 disposent de `BaseAutomationAction`, `ActionArguments` et
`AutomationActionException` sans importer l’implémentation interne. La façade
expose aussi la lecture des scénarios et l’exécution transitoire.

Le lot pilote expose les helpers et workflows par `BaseHelper` et `BaseWF`
versionnés. Une classe qui étend `BaseApplicationItem` peut aussi composer
`TraitCoreServices`. La façade est portée par
`$this->coreServices` :

```php
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\BaseHelper;

class MonHelper extends BaseHelper
{
    public function monSpace(): int
    {
        return $this->coreServices->spaces()->getCurrentSpace()->id;
    }
}
```

Les domaines disponibles dans ce lot sont `acl()`, `spaces()`, `languages()`,
`menus()`, `users()`, `shortcodes()`, `extensionConfig()`, `pages()`,
`templates()`, `crypt()`, `events()`, `fonts()`, `frontend()` et `sso()`. Ils renvoient des
interfaces `V1` et des DTO (`Space`, `Role`, `SpaceLanguage`, `Menu`,
`MenuItem`, `User`). Par exemple :

```php
$params = $this->coreServices
    ->extensionConfig()
    ->getParams('plg_exemple', $spaceId);
```

Les services ne renvoient que des DTO immuables, jamais des modèles ORM. Chez
le producteur, le passage modèle → DTO est centralisé dans un mapper interne
versionné ; côté consommateur, seuls les contrats de la génération sont visibles.

Les helpers concrets (`AclHelper`, `SpaceHelper`, etc.) restent internes. Ne
pas les obtenir par `getSharedExtensionsClass()` : ce localisateur générique
reste destiné aux services propres à une extension et à l’infrastructure
interne. Tous les contrats historiques de `Core/ExtensionApi` sont passés en V1 ;
les helpers Core encore nécessaires au code interne vivent dans `Core/Helper`.
L’inventaire et le bilan de la migration sont conservés dans
[l’archive du chantier API d’extension](IA/ArchivedWorks/EXTENSION_API.md).

Un adapter ou un namespace interne d’une autre extension ne s’importe pas :
passer par son API publique ou sa façade. Les tests d’architecture refusent ces
imports.

### Fournir des actions et des déclencheurs Automation

Automation sépare ses hooks selon deux axes. Une extension déclare ses
déclencheurs par `Automation\ExtensionApi\V1\IAutomationProvider` et ses actions
par `Automation\Language\Action\IAutomationLanguageProvider`. Une même classe de
plugin peut porter les deux interfaces, mais les registres restent distincts.
Les définitions d’actions (`AutomationActionDefinition`,
`AutomationParameterDefinition`) vivent dans `Automation\Language\Action`.

```php
final class MonPlugin extends BasePlugin implements IAutomationProvider, IAutomationLanguageProvider
{
    public function coreOnRegisterAutomationTriggers(AutomationTriggers $triggers): void
    {
        $triggers->register(/* ... */);
    }

    public function coreOnRegisterLanguageActions(int $languageVersion, AutomationLanguageActions $actions): void
    {
        if ($languageVersion !== LanguageVersion::V2) {
            return;
        }

        foreach (mesDefinitions() as $definition) {
            $actions->register($definition);
        }
    }
}
```

Le hook d’actions est appelé pour chaque version supportée du langage. Une
extension n’y enregistre que les définitions qu’elle sert pour cette version ;
V2 est la version courante et V1 la version dépréciée. Le catalogue courant est
décrit dans le [chantier Automatisation](IA/CurrentWorks/AUTOMATION.md). Les
signatures d’action appartiennent à la version du langage ; le handler est
mutualisé et implémente `Automation\ExtensionApi\V1\IAutomationAction`.

Un handler peut étendre `BaseAutomationAction`, valider ses arguments avec
`ActionArguments` et signaler un refus avec `AutomationActionException`. Il
n’importe jamais `ExtensionApiAdapter`, un type de `Runtime` ou un trait interne
Automation.

Les services hôtes sont accessibles par
`$this->getExtensionService(AutomationServices::class)` : déclencheurs,
événements, notifications, lecture des scénarios et exécution transitoire. Si
l’automatisation est facultative, vérifier la présence de `plg_automation`
avant de résoudre la façade.

### Fournir de la documentation MCP

Une extension peut ajouter ses propres règles à la référence MCP en
implémentant `IAutomationMcpDocumentationProvider` sur la classe de son plugin :

```php
final class MonPlugin extends BasePlugin implements IAutomationMcpDocumentationProvider
{
    public function coreOnMcpReference(): array
    {
        return [
            'cours' => [
                'title' => 'Cours et catégories',
                'markdown' => "## Cours\n\nLes cours sont regroupés par catégorie.",
            ],
        ];
    }
}
```

Les sections sont exposées uniquement par `tycms.reference`, sous la section
`extensions` et dans le rendu Markdown de la référence. Elles ne sont jamais
ajoutées aux consignes d’initialisation. Le contenu doit être statique et ne
pas contenir de données utilisateur. Ne recopiez pas les actions : leurs
descriptions, paramètres et schémas sont déjà publiés par le catalogue.

Les clés locales suivent `[a-z][a-z0-9_-]{0,63}`. Le titre est limité à
200 octets, une section à 16 Kio, une extension à 32 Kio et l’ensemble des
extensions à 64 Kio ; un dépassement refuse l’enregistrement.

## Conventions d’import et de déclaration

### PHP

- une extension importe les contrats publics d’une autre famille uniquement sous
  `YTassy\Tycms\CoreExts\<Famille>\ExtensionApi\V1\...` ;
- elle garde ses classes dans son propre namespace et peut utiliser le noyau
  framework (`YTassy\Tycms\...` hors `CoreExts`) ;
- elle n’importe jamais `ExtensionApiAdapter`, `Core\Helper`, `Models`, `WF`,
  `Controllers`, `Notification\Transport` ou autre implémentation interne d’une
  autre extension ;
- aucun adaptateur d’extension n’est importé par une autre extension.

`InstalledExtensionApiBoundaryTest` interdit ces imports pour les extensions
installées ; `AdapterBoundaryTest` vérifie les adaptateurs entre familles. Les
familles Core livrées avec le CMS conservent une dette d’imports internes
recensée dans les travaux restants : aucun nouvel import interne ne doit être
introduit.

### Frontend

- l’unique import d’API Core est `@tycms/api/v1` ; l’ancien alias `@tycms/api`
  n’est plus servi ;
- les imports relatifs restent dans le dossier `frontend` de l’extension ;
- les composants et aides s’importent explicitement ; ne pas utiliser les
  propriétés du mixin global (`this.api`, `this.stores`, etc.) ni les noms de
  composants globaux sans les enregistrer localement ;
- `extensionApiV1.test.js` contrôle la surface exportée et
  `extensionFrontendBoundary.test.js` contrôle imports et globals.

### Métadonnées et disponibilité

- `version.json` reste en `schema_version: 1` et déclare `api_version`
  obligatoire ;
- une extension installée ne déclare pas ses dépendances dans `version.json` :
  elle implémente `getUnavailabilityReason(ExtensionRuntimeContext)` et renvoie
  `null` ou un motif ;
- une extension refusée n’entre pas dans `Application::$extensions` ; elle reste
  visible dans l’administration et peut être remplacée par une mise à jour.

## Accès aux services frontend du Core

`@tycms/api/v1` expose :

- `registerRiaPage('demo/page', composant)` : page utilisable par `RiaView` ;
- `registerAdminPage(page)` : page de composant montée dans le shell
  d’administration, décrite ci-dessous ;
- `registerAdminSidebarSection(section)` : section de liens de la barre
  latérale du shell d’administration, pour une extension sans page montée ;
- `registerPageForm`, `registerPageCanvas`, `registerFormFieldComponent` et
  `registerPublicPageComponent` : registres décrits dans
  [Composants de page](PAGE_COMPONENTS.md#registres-vue-et-compilation) ;
- `registerExtensionConfigView('lms/config', composant)` : vue de
  configuration propre à l’extension, décrite ci-dessous ;
- `registerExtensionStore('useLmsStore', factory)` : factory suivant le contrat
  `get(vueApp, application)` des stores Core, sans remplacement d’un nom Core ;
- `useApplication()` : contexte de la page, notamment API et CSRF,
  configuration, ACL, bus, Pinia et factories de stores ; ses stores sont
  partagés par toutes les racines de la page ;
- `useUi()` : aides d’interface explicites à utiliser dans `setup()` :
  contexte, modales, `askYesNoAsync`, `formatDate`, `utcToLocal`, etc. ;
- des exports nommés de composants publics : `Modal`, `DataTable`,
  `FormRenderer`, `RichTextEditor`, `Spinner`, `DropdownList`, etc.

Les composants et aides d’interface d’une extension V1 s’importent explicitement
depuis `@tycms/api/v1`. Le mixin global, les directives et les composants
globaux restent le mécanisme interne des écrans Core ; une extension ne doit pas
s’y fier. Un composant Options API peut exposer `useUi()` par `setup()` :

```js
import { DataTable, useUi } from '@tycms/api/v1'

export default {
    components: { 'data-table': DataTable },
    setup() {
        return { ui: useUi() }
    },
}
```

Les valeurs du contexte et des aides sont alors accessibles par `this.ui`
(`this.ui.stores`, `this.ui.api`, `this.ui.askYesNoAsync`, etc.).

Le Core monte ces pages et composants avec ses mixins, directives, composants
globaux et factories de stores. En Composition API, utiliser `useApplication()`
et `useUi()`. Voir [Frontend](FRONTEND.md). Toutes les racines
d'une page partagent le contexte et la Pinia : les stores sont communs à la page
et ne doivent pas supposer une isolation par racine. Un composant de page ne
monte pas `common_app` : la page possède un seul hôte de dialogues. Hors
composant, résoudre un store par `useApplication().bindStore(factory)`, jamais
par la Pinia « active ». Une extension qui monte encore `common_app` reste
inoffensive — un seul hôte de dialogues est actif — mais doit être mise à jour.
Les pages Core existantes restent prioritaires.
Une extension qui crée elle-même une application avec `createApp()` ne reçoit
pas automatiquement ces installations : privilégier les montages du Core.

```js
import { registerAdminPage } from '@tycms/api/v1'
import LmsCatalogue from './LmsCatalogue.vue'

const LMS_SECTION = {
    id: 'lms',
    label: 'LMS',
    order: 50,
    defaultOpen: true,
    extension: 'plg_lms',
    permission: 'plg_lms__VIEW',
}

export function registerFrontend() {
    registerAdminPage({
        id: 'lms.categories',
        label: 'Catégories',
        icon: 'fa-solid fa-folder-tree',
        route: '/lms/categories',
        component: LmsCatalogue,
        props: { section: 'categories' },
        section: LMS_SECTION,
        permission: 'plg_lms__VIEW',
        extension: 'plg_lms',
    })
}
```

L’ancien `assets/page-components.js` découvert par `import.meta.glob` n’est
plus incorporé au build Core : déplacer le frontend dans son projet, déclarer
`getFrontendEntry()` et exporter `registerFrontend`.

### Page d’administration d’extension

Une extension peut déclarer un composant monté dans la zone de contenu du
shell `/administrator`. Le shell ajoute la route au routeur, regroupe la page
dans une section repliable de sa barre latérale et monte le composant. Il ne
recharge pas une page autonome et ne passe pas par un `iframe`.

```js
import { registerAdminPage } from '@tycms/api/v1'
import LmsCatalogue from './LmsCatalogue.vue'

const LMS_SECTION = {
    id: 'lms',
    label: 'LMS',
    order: 50,
    defaultOpen: true,
    extension: 'plg_lms',
    permission: 'plg_lms__VIEW',
}

export function registerFrontend() {
    registerAdminPage({
        id: 'lms.categories',
        label: 'Catégories',
        icon: 'fa-solid fa-folder-tree',
        order: 10,
        route: '/lms/categories',
        component: LmsCatalogue,
        props: { section: 'categories' },
        section: LMS_SECTION,
        permission: 'plg_lms__VIEW',
        extension: 'plg_lms',
    })
}
```

Contrat :

- `id` de page : minuscules, chiffres, points, tirets et soulignés, 60
  caractères au maximum. Il doit être unique et sert à construire le nom de
  route interne.
- `route` : chemin de fragment du shell, commençant par `/`, sans `#`, sans
  `//`, sans `..` ni espace. Les paramètres Vue Router sont acceptés, par
  exemple `/lms/lessons/:lessonId(\d+)`. Deux pages ne peuvent pas déclarer la
  même route.
- `component` : composant Vue importé par le bundle de l’extension, ou
  fonction de rendu. Il est monté dans le contexte du shell (mixin, stores,
  API, ACL et CSRF du Core).
- `props` : objet facultatif transmis au composant. Pour deux routes qui
  réutilisent le même composant avec des accessibilités différentes, le shell
  remonte le composant à chaque changement de route.
- `section` : identifiant, libellé, ordre, ouverture par défaut, permission et
  extension. Toutes les pages d’une même section doivent déclarer les mêmes
  valeurs. Une section de pages remplace une section de liens de même
  identifiant.
- `hidden: true` déclare une route interne, par exemple un éditeur, sans
  entrée dans la barre latérale. La route reste protégée par la permission.
- `permission` et `extension` sont facultatifs mais recommandés. Le shell masque
  la section ou la page si la permission globale manque ou si l’extension
  n’est pas chargée.
- Les identifiants `site` et `users` sont réservés au Core.
- Le contrat ne remplace jamais l’ACL serveur. Le contrôleur/WF de la page
  refait son contrôle ; ne pas placer de secret ni de donnée utilisateur dans
  la déclaration.
- Les erreurs de forme sont levées au chargement du bundle : corriger la
  déclaration plutôt que laisser une page silencieusement absente.

### Section de liens d’administration

Une extension sans composant monté peut seulement ajouter une section de liens,
par exemple vers une route historique. L’appel se fait dans
`registerFrontend()`, avant le montage de la racine Vue :

```js
import { registerAdminSidebarSection } from '@tycms/api/v1'

registerAdminSidebarSection({
    id: 'demo_liens',
    label: 'Démo',
    order: 30,
    defaultOpen: true,
    extension: 'plg_demo',
    items: [{
        id: 'documentation',
        label: 'Documentation',
        icon: 'fa-solid fa-book',
        href: '/administrator',
        permission: 'DEMO_VIEW',
    }],
})
```

Contrat :

- `id` de section et `id` d’entrée : minuscules, chiffres, tirets et soulignés,
  40 caractères au maximum. Les identifiants `site` et `users` sont réservés au
  Core ; un doublon lève une erreur au chargement.
- `label` : 1 à 80 caractères. Il sert d’entrée de barre latérale et de titre
  de page dans le bandeau du shell ; `section.label` devient le sous-titre.
  `order` : nombre, défaut 100 ; les sections sont triées par ordre puis par
  identifiant.
- `defaultOpen` : `true` par défaut. Un seul groupe de la barre latérale peut
  être ouvert à la fois ; `defaultOpen` ne choisit donc que le groupe ouvert
  au tableau de bord lorsqu’aucune préférence n’est enregistrée. L’état
  replié/déplié est mémorisé dans le navigateur
  (`tycms.admin.sidebar.sections.v1`) ; une section contenant la rubrique
  active est la seule rouverte lors d’une navigation.
- `items` : 1 à 30 entrées. Chaque entrée a un `href` obligatoire qui commence
  par `/administrator`, sans schéma, sans `//`, sans `\` ni `..`. La query et le
  fragment internes sont acceptés.
- `icon` : classes Font Awesome (`fa-solid fa-book`).
- `permission` et `extension` facultatifs. Le shell masque l’élément si la
  permission globale manque ou si l’extension n’est pas chargée.
- Une section de liens ne monte aucun composant. Pour brancher un écran,
  utiliser `registerAdminPage()`.
- Le contrat ne remplace jamais l’ACL serveur.

## Page publique d'une extension

Un contrôleur d'extension peut servir une page publique complète : corps,
titre et fil d'Ariane. La template du Space décide du rendu du sous-header ;
Core ne transporte que les données.

```php
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\Breadcrumb;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Template\BreadcrumbItem;

$breadcrumb = new Breadcrumb([
    new BreadcrumbItem('Revenir au programme', '/fr/programme'), // URL interne
    new BreadcrumbItem('Nourrir la vie'),                         // élément courant
]);

return $this->getViewResponse($view, true, 'Nourrir la vie', $breadcrumb);
```

- La route publique porte `{locale}` en premier segment et compare cette valeur
  à `corePublicLocaleHelper->locale()` dans le WF ; voir
  [Contrôleurs](CONTROLLERS.md#route-publique-dextension-avec-la-langue).
- `BreadcrumbItem` refuse un libellé vide et une URL qui n'est pas interne.
  Le dernier élément est la page courante et n'a pas d'URL.
- Le titre du contenu prime sur celui de l'entrée de menu ; sans titre ni fil,
  la template garde le comportement habituel.
- Une extension ne déduit jamais son fil d'Ariane des menus pour une autre
  page : elle le construit à partir de sa propre configuration et ne transmet
  rien quand cette configuration manque.

## Scripts globaux de page

Une extension peut fournir des balises de script globales à la template
principale sans que celle-ci connaisse l’extension. Implémenter
`V1\Page\IPageScriptProvider` de `YTassy\Tycms\CoreExts\Core\ExtensionApi` :

```php
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Page\IPageScriptProvider;

final class Plugin extends BasePlugin implements IPageScriptProvider
{
    public function corePageScriptTags(): string
    {
        return $this->tagForCurrentPage();
    }
}
```

- **Découverte** : la template principale parcourt les extensions chargées et
  concatène les retours dans leur ordre de chargement, juste avant `</body>`
  des réponses HTML qu’elle rend. Aucun enregistrement, service ou réglage Core
  n’est nécessaire ; une extension désactivée n’est pas chargée et son tag est
  absent.
- **Périmètre** : retourner une chaîne vide quand la page courante ne doit pas
  recevoir le tag. Le fournisseur décide à partir de son contexte de requête,
  jamais d’un paramètre fourni par le navigateur.
- **Confiance et échappement** : le retour est du HTML de confiance. Échapper
  toute valeur dynamique avec `HtmlTools::escape()`, ne jamais y placer un
  contenu utilisateur brut, une URL non validée ni un secret. La CSP et les
  en-têtes de la template continuent de s’appliquer. Un script inline exige le
  nonce de `FrontendAssets` ; ce contrat ne le fournit pas et privilégie un
  fichier externe same-origin.
- **Coût** : la méthode est appelée une fois par page HTML. Éviter les requêtes
  SQL ou les calculs lourds ici : préparer le contexte pendant le traitement de
  la requête, par exemple dans `onAfterResolveRoute`, puis le sérialiser.
- **Ordre et doublons** : ne pas dépendre d’un autre fournisseur ni d’un ordre
  précis. Si plusieurs balises sont nécessaires, les concaténer dans un seul
  retour.
- **Template personnalisée** : `MainTemplate::pageScriptTags()` est
  l’implémentation de référence. Une template qui ne l’appelle pas ne reçoit
  aucun script global ; elle doit parcourir les mêmes fournisseurs si elle veut
  ce comportement.

Exemple livré : `plg_tracking` retourne le tag de
`ASSETS_CORE_PATH . '/plg_tracking/client.js'` uniquement après une page
publique réellement suivie, avec la clé de session et l’identifiant de page en
attributs `data-*`.

## Vue de configuration d’une extension

L’écran **Extensions → Paramètres** est un shell générique : il choisit le
Space, charge les valeurs et laisse à l’extension le rendu de son formulaire.
Deux déclarations sont possibles.

### Formulaire déclaratif

`coreRegisterConfigForm()` retourne un `Form` PHP. Le Core affiche alors son
interface générique et valide la soumission contre cette même définition
serveur. C’est le mode par défaut, suffisant pour des champs courants.

### Vue propre à l’extension

L’extension peut déclarer un identifiant logique :

```php
public function getConfigViewComponentName(): ?string
{
    return 'lms/config';
}
```

Le Core transmet uniquement cet identifiant dans le champ `config_view` de
l’API. Il ne transmet jamais de chemin d’import, de classe, de template ni de
HTML. Le bundle Vue de l’extension enregistre le composant correspondant :

```js
import { registerExtensionConfigView } from '@tycms/api/v1'
import LmsConfig from './LmsConfig.vue'

export function registerFrontend() {
    registerExtensionConfigView('lms/config', LmsConfig)
}
```

Le registre refuse un identifiant invalide, le préfixe `core/` et les
doublons. Une extension installée n’a besoin d’aucun rebuild du Core : son
propre manifeste Vite et l’Import Map fournissent le composant.

La vue reçoit les props suivantes :

| Prop | Contrat |
| --- | --- |
| `extension` | Métadonnées et configurations des Spaces autorisés pour cette extension. |
| `space` | Space sélectionné, avec son `template`, son `mail_from` et ses `params`. |
| `spaces` | Spaces que le compte peut configurer pour cette extension. |
| `definition` | Formulaire de confiance préparé pour Vue, sections masquées retirées, ou `null` si aucun formulaire n’est déclaré. |
| `params` | Brouillon courant, en `v-model:params` ; la vue émet `update:params`. |
| `errors`, `saving` | Erreurs de champs et état d’enregistrement. |
| `save(values?)` | Enregistre la configuration dans la table `config` via le WF commun, en ne retenant que les champs déclarés dans `definition`. |

Une vue qui intègre le formulaire générique utilise le composant global
`form_renderer`, y compris ses slots `section-header` et `section-footer`. Elle
porte elle-même son bouton d’enregistrement et lui donne la classe `ctrl-s`
pour conserver le raccourci commun. Si `definition` vaut `null`, `save()`
n’écrit rien : une vue sans formulaire reste responsable de ses propres
endpoints.

```vue
<template>
    <form @submit.prevent="submit">
        <form_renderer v-if="definition" v-model="draft" :definition="definition" />
        <button type="submit" class="btn btn-primary ctrl-s" :disabled="saving">Enregistrer</button>
    </form>
</template>
<script>
export default {
    props: ['extension', 'spaces', 'space', 'definition', 'params', 'errors', 'saving', 'save'],
    computed: {
        draft: {
            get() { return this.params },
            set(value) { this.$emit('update:params', value) },
        },
    },
    methods: {
        async submit() { await this.save(this.draft) },
    },
}
</script>
```

La vue peut appeler ses propres API avec `this.api` en Vue Options API ou
`useApplication().api` en Composition API. `save()` ne couvre que la table
`config` : aucun mécanisme ne rend atomiques la configuration et un stockage
externe. Ordonner les appels, traiter un échec partiel et rendre les endpoints
propres à l’extension idempotents restent de sa responsabilité. Ses routes
conservent leurs ACL, leur CSRF et leurs validations.

Si `config_view` est déclaré mais que le bundle chargé ne l’enregistre pas,
l’écran affiche un avertissement et revient au formulaire déclaratif lorsqu’il
existe. Une extension dont le frontend est incomplet ne bloque donc pas sa
propre administration.

Le contrat reste lié au Space sélectionné, comme le formulaire générique. Un
réglage réellement global demanderait un mode séparé. Les extensions Core
Sécurité et Template principale utilisent ce même registre pour leurs vues
propres ; elles sont enregistrées par le bundle Core, puisque seules les
extensions installées fournissent un frontend compilé.

## Une extension en développement, les autres compilées

Dans `docker/dev/.env` :

```dotenv
APP_DEV=true
DEV_CORE_VITE=true
DEV_EXTENSION=plugins/Lms
DEV_EXTENSION_VITE_PORT=3001
```

`./docker/dev/start.sh` lance le Core sur 3000 et l’extension sélectionnée sur
3001. Ouvrir le site PHP, pas le serveur Vite. Le port d’extension publié peut
être changé ; le port interne reste 3001. Les origines locales et WebSockets
autorisés par la CSP correspondent aux seuls serveurs déclarés.

Les autres extensions chargées utilisent leurs manifestes compilés. Pour
construire l’une d’elles sans changer la sélection du `.env` :

```bash
./docker/dev/extension-npm.sh plugins/AutreExtension ci
./docker/dev/extension-npm.sh plugins/AutreExtension run build
```

Pour LMS, remplacer l’argument par `plugins/Lms`. Le script réutilise son
conteneur Vite si c’est l’extension active ; il refuse d’y réinstaller les
dépendances pendant son fonctionnement. Chaque extension possède son propre
dossier `node_modules` persistant dans `containers_datas/extensions/`.

`DEV_EXTENSION=` désactive le Vite d’extension et charge tous les builds.
`DEV_CORE_VITE=false` conserve PHP en DEV mais utilise le Core compilé ; le
démarrage le compile et prépare aussi le runtime de développement.
`APP_DEV=false` ignore toutes les sélections Vite côté PHP et démarre le site
avec les assets compilés. Les extensions doivent avoir été construites
séparément ; le build système ne les embarque pas.

Les changements internes d’un composant Vue passent par le HMR de son serveur.
Un changement d’entrée, de registres, d’API commune, de sélection ou de
dépendances peut demander un rechargement complet ou un redémarrage.

## ZIP de production et signature du Store

`./build_extensions/build.sh` liste les extensions installées dotées d’un
`version.json` valide, puis compile et signe la sélection. Un chemin explicite
comme `plugins/Lms` évite le menu. Le build utilise l’image Docker de TyCMS,
avec une copie isolée des sources courantes et sans toucher aux Vite locaux.
Le ZIP ne contient pas les sources frontend, tests, dépendances npm ou fichiers
locaux. Les anciennes sorties générées ne sont pas reprises.

Chaque extension porte `version.json` et `version.md` à côté de son point
d’entrée. `ExtensionMetadata` valide le schéma, le type, le dossier,
l’identifiant, `api_version`, les versions sources et les bornes CMS/PHP. Par défaut,
`BaseExtension::getVersion()` lit ce fichier ; les extensions système gardent
leur surcharge utilisant `APP_VERSION`. `api_version` est la génération d’API
ciblée par l’extension ; cette release sert la génération `1`. Le schéma reste
`schema_version: 1` et le champ est obligatoire : aucun `version.json` sans
`api_version` n’est accepté.
Pour `source_versions`, la première installation reste toujours permise ; le
champ ne restreint que les mises à jour. `"*"` est la valeur recommandée par
défaut : elle couvre la première installation et toute mise à jour depuis une
version antérieure, les migrations suivant naturellement le versionnement. `[]`
réserve l’extension à une première installation uniquement ; une liste explicite
autorise la première installation et les versions listées. Une incompatibilité
réelle se règle par une nouvelle extension, pas par une matrice de versions
sources.

### Disponibilité d’une extension installée

Avant d’instancier une extension installée, le chargeur lit les `version.json`
de tout le dossier `extensions/` et construit une carte des métadonnées. Il
refuse d’abord une extension dont `api_version` n’est pas servie par le Core,
ou dont les bornes CMS/PHP ne couvrent pas la version courante. En release
`dev`, les bornes CMS/PHP ne sont pas évaluées, mais la génération d’API reste
contrôlée.

Chaque extension implémente ensuite :

```php
abstract public function getUnavailabilityReason(
    ExtensionRuntimeContext $context,
): ?string;
```

`null` autorise le chargement ; une chaîne explique refus. Le contexte est
construit par le Core et contient la version exacte de TyCMS, la version et
l’identifiant de version de PHP, l’indicateur de release `dev`, les générations
d’API servies, les métadonnées de l’extension elle-même, les métadonnées des
autres extensions encore candidates et les identifiants des extensions Core
actives. Cette méthode doit être déterministe et sans effet de bord : le
chargeur la rappelle après l’exclusion d’une dépendance.

Une extension dont le motif n’est pas `null` n’est pas ajoutée à
`Application::$extensions` : ni migration, ni événement, ni route. Elle reste
disponible dans `Application::getUnavailableExtensions()` avec ses métadonnées
et son motif, journalisée sous `EXTENSION_UNAVAILABLE`, et affichée dans
l’onglet **Gestion**. Si A dépend de B et que B est exclue, A est réévaluée et
exclue à son tour. Une extension exclue reste visible dans **Mises à jour** afin
de pouvoir être remplacée par une version compatible ; sa désinstallation par
le hook n’est pas proposée tant que son code n’est pas chargé.

Les dépendances entre extensions ne sont pas déclarées dans `version.json` :
elles sont exprimées par cette méthode. Le chargeur ne résout pas
l’installation d’une dépendance manquante ; il constate simplement que
l’extension ne peut pas s’exécuter.

La compilation ne reçoit aucune clé privée. La signature Ed25519 se fait sur
l’hôte après l’arrêt du conteneur et vérifie le plan figé avant npm. Une paire
de clés `extensions-…` sert à toutes les extensions d’un Store, indépendamment
de la clé de mise à jour TyCMS. Le format de signature et son domaine
cryptographique sont propres aux paquets d’extension. La clé de confiance
reste extérieure au paquet ; les notes et le ZIP sont liés au manifeste signé.

Le [README de build](../build_extensions/README.md) décrit la génération des
clés hors du dépôt, la configuration ignorée `signing.local.php`, les commandes
et les quatre artefacts livrés sous `build_extensions/dist/` : ZIP, notes,
`.extension-build.json` et `.extension-signature.json`.

## Migrations depuis l’administration

L’onglet **Gestion** de l’écran Extensions est réservé à ROOT. Il liste les
extensions chargées avec leur version, leur origine Core ou installée et
l’état de leurs migrations. Les extensions installées qui n’ont pas pu être
chargées y figurent aussi avec le motif du refus ; elles ne participent ni aux
migrations ni aux routes. Une version est en attente lorsqu’elle est déclarée
par `getMigrations()` mais absente de la table `migrations` pour cette
extension. La comparaison ignore la casse et conserve l’ordre déclaré.

Le bouton **Lancer les migrations** n’apparaît que pour une extension Core
active ayant des versions en attente. Une extension installée bloquée n’est
pas chargée et ne propose donc pas ce bouton ; elle peut être mise à jour par
**Mises à jour**. Une extension désactivée
n’est pas chargée : ni ses migrations ni ses routes n’existent dans la requête ;
il faut l’activer avant de pouvoir les exécuter.

Le POST passe par le CSRF commun des API et par l’annotation `ROOT`. Le WF
relit l’identifiant dans les extensions chargées et refuse toute autre valeur :
le navigateur ne fournit ni classe, ni chemin, ni liste de versions. Le moteur
`Migration` reprend `CriticalSection('migration_running')` et revérifie chaque
version avant exécution. Les migrations ne sont pas transactionnelles avec le
DDL et aucun retour arrière automatique n’est promis. Les échecs sont journalisés
dans le canal `extensions` avec le code `EXTENSION_MIGRATION_FAILED` ; une
exécution complète porte `EXTENSION_MIGRATIONS_RUN` et une version restante
`EXTENSION_MIGRATIONS_INCOMPLETE`.

## Distribution publique

Quand TyCatalog est actif, l’API publique est servie sous
`/tycms-catalog/<slug>` et ne dépend ni de la session, ni du Space courant, ni
de la langue. Elle n’expose que les catalogues activés et les versions
**publiées** dont l’archive existe encore.

| Route | Contenu |
| --- | --- |
| `GET /` | Descripteur : `schema_version`, `name`, `description`. |
| `GET /catalogs` | Amis déclarés : `name`, `url`, `description`, paginés. |
| `GET /extensions` | Fiches ayant au moins une version distribuable. |
| `GET /extensions/<id>` | Fiche d’une extension distribuable. |
| `GET /extensions/<id>/versions` | Versions publiées, ordre numérique décroissant. |
| `GET /extensions/<id>/versions/<version>` | Enveloppe signée et transport du ZIP et des notes. |
| `GET .../download` | Archive locale ou redirection contrôlée vers l’URL externe. |
| `GET .../notes` | Notes Markdown servies depuis la base. |

Les listes portent `schema_version`, `items`, `page`, `limit` et `total`.
`limit` est plafonné à 100 ; une pagination invalide produit un 400 au format
`schema_version`/`error.code`/`error.message`. Les brouillons, versions
retirées et versions sans archive sont omis. Les chemins privés ne sont jamais
exposés. Aucun PHP déposé n’est exécuté.

Le nom affiché et la description d’une extension proviennent de sa fiche de
catalogue, modifiable depuis **Versions → Fiche**. La description est du
**Markdown basique** (gras, italique, listes, liens) ; le client la rend après
purification, sans HTML brut ni images Markdown. L’image de présentation est un
champ `image_url` séparé, URL absolue HTTPS. Ces métadonnées de présentation ne
sont pas signées ; l’identité technique et les compatibilités restent celles du
manifeste signé.

## Client Core des catalogues

L’onglet **Installation** de la page Extensions est réservé à ROOT. Il enregistre
les sources externes dans `extension_catalog_sources` (migration Core `1.1.4`) :
nom, URL de base, `key_id`, clé publique Ed25519, licence optionnelle chiffrée
et activation. La clé publique est adoptée manuellement ; elle n’est jamais
déduite du catalogue. Une modification d’URL ou de clé est un changement de
confiance explicite.

La migration Core `1.1.5` insère d’office la source officielle
(`Catalogue officiel`, `https://www.tycms.fr/tycms-catalog/official`,
`extensions-store-official` et sa clé publique). Elle ne réécrit jamais une
source déjà présente : une licence, une désactivation ou une autre clé adoptée
par ROOT restent intactes.

L’URL doit être joignable **depuis le serveur PHP**, pas seulement depuis le
navigateur. En Docker DEV, utiliser l’URL interne du site
(`http://localhost/tycms-catalog/<slug>`) plutôt que le port publié du
navigateur. En production, HTTPS est requis.

La consultation récupère le descripteur, les amis déclarés, les extensions et
les versions publiées. Pour chaque extension, le client télécharge la dernière
version, vérifie son enveloppe avec la clé de la source, compare la version
locale et contrôle la génération d’API ainsi que les bornes CMS/PHP du
manifeste signé. `source_versions` détermine si une mise à jour est autorisée
(`"*"`, liste explicite ou vide). En release `dev`, les bornes CMS/PHP ne sont
pas évaluées, mais `api_version` reste contrôlée ; l’incertitude CMS/PHP est
affichée comme telle.

La licence est chiffrée par `CryptHelper` et n’est jamais renvoyée à
l’interface. Elle est envoyée uniquement aux endpoints de base du catalogue
configuré, jamais à un CDN ou une redirection.

Le catalogue officiel proposé est
`https://www.tycms.fr/tycms-catalog/official` ; le bouton **Utiliser le
catalogue officiel** préremplit son URL, son `key_id` et sa clé publique. ROOT
valide explicitement l’enregistrement de cette racine de confiance.

## Installation neuve depuis un catalogue

L’installation d’une extension absente est réservée à ROOT. Les mises à jour
d’une extension déjà installée sont traitées dans la section suivante.

La provenance est conservée dans `extension_installations` (migration Core
`1.1.5`) : identifiant unique, type et dossier, source d’origine avec nom et URL
instantanés, version, `key_id`, SHA-256 de l’archive, statut
`installing`/`installed`/`failed`, auteur et dates. Une ligne est réservée avant
le téléchargement ; un échec la laisse en `failed` et autorise une nouvelle
tentative. Un identifiant déjà `installed` ou une extension déjà chargée est
refusé.

Le client vérifie d’abord que la version demandée est bien la dernière publiée,
puis récupère son détail signé. L’URL d’archive du transport est utilisée
directement, sans suivre de redirection. La licence n’est jointe au
téléchargement que si l’URL d’archive a la même origine que la source ; un CDN
externe ne la reçoit jamais.

Le ZIP est téléchargé dans `var/extensions` (privé), contrôlé en taille et
SHA-256, puis revérifié par `ExtensionPackage` avec la clé de la source. Il est
extrait dans ce dossier privé avant toute pose. Les cibles sont déduites des
métadonnées signées, jamais du navigateur :

- `extensions/plugins|modules|templates/<Folder>` pour le code ;
- `public/assets/<extension_id>` pour le frontend compilé.

Un dossier cible existant, un lien symbolique ou une extension déjà connue
bloquent l’installation. Les fichiers sont ensuite déplacés par `rename`, puis
une nouvelle instance `Application` exécute les migrations en attente. Le site
n’est pas mis en mode maintenance : une requête concurrente peut charger
l’extension pendant cette courte fenêtre. Un verrou global empêche deux
installations simultanées.

En cas d’échec après la pose, les dossiers créés par cette tentative sont
supprimés et le statut passe à `failed`. Les migrations SQL déjà exécutées ne
sont pas annulées. En release `dev`, la compatibilité CMS/PHP n’est pas évaluée :
l’installation reste possible avec un avertissement explicite dans l’interface.

## Mise à jour d’une extension installée

La mise à jour est réservée à ROOT et ne concerne qu’une extension suivie dans
`extension_installations` avec le statut `installed`, dont la version locale
correspond à la provenance enregistrée. Seule la **dernière version publiée** et
**strictement supérieure** peut être installée : aucun retour arrière de version
n’est proposé par ce chemin.

Le client vérifie la signature de la version cible, son identité (même
identifiant, même type et même dossier que l’extension installée) et sa
compatibilité API, CMS et PHP. Le champ `source_versions` de la **version cible**
détermine si la mise à jour est autorisée depuis la version locale : `"*"`
autorise toute version antérieure, une liste explicite n’autorise que les
versions listées, et `[]` bloque la mise à jour. En release `dev`, la
compatibilité CMS/PHP n’est pas évaluée et l’interface affiche un avertissement ;
`api_version` reste contrôlée.

L’interface dédiée est l’onglet **Mises à jour**. Il interroge les catalogues
à son ouverture et via le bouton **Vérifier les mises à jour**, puis après
chaque mise à jour, reprise ou restauration. L’onglet **Gestion** reste consacré
aux migrations et à la future désinstallation : il ne consulte pas les
catalogues et ne dépend donc pas de la disponibilité de leurs URLs. Ses
extensions peuvent être filtrées par provenance (Core, catalogue ou hors
catalogue) à partir des seules données locales. Le tableau de bord ROOT
présente une synthèse des extensions à mettre à jour ; une source indisponible
y est signalée sans bloquer les autres vérifications. Il mentionne aussi les
extensions installées qui n’ont pas été chargées et renvoie vers Gestion pour
leur motif. Lors d’une vérification de mise à jour du Core, le préflight
signale les extensions installées dont la génération d’API ou les bornes
CMS/PHP ne conviennent pas à la version cible, sans bloquer la mise à jour.
Le manifeste système déclare les générations d’API servies par la cible ; les
anciens manifestes sans ce champ restent contrôlés sur les seules bornes
CMS/PHP.

La mise à jour se déroule en deux requêtes, pour que la nouvelle classe PHP soit
chargée dans un processus neuf :

1. **Préparation** : la version locale est lue dans `version.json`, ce qui
   permet aussi de remplacer une extension que le Core ne charge pas ;
   téléchargement, vérification SHA-256/signature/structure,
   contrôle de syntaxe des fichiers PHP, extraction privée, sauvegarde de
   l’ancienne extension et de ses assets dans `var/extensions/.update-<op>`,
   puis pose des nouveaux fichiers. Un état `var/extensions/update-<id>.json`
   est écrit et la provenance passe en `updating`.
2. **Finalisation** : nouvelle requête, chargement de la nouvelle version,
   contrôle de `version.json`, exécution des migrations de l’extension avec
   `Migration`, puis passage de la provenance en `installed` et suppression de
   la sauvegarde.

L’interface enchaine automatiquement les deux requêtes. Si la finalisation
échoue, les anciens fichiers sont restaurés et les migrations SQL déjà exécutées
ne sont pas annulées ; si la restauration elle-même échoue ou si la requête est
interrompue, l’état reste visible dans la consultation avec les actions
**Reprendre** et **Restaurer l’ancienne version**. Le site n’est pas mis en mode
maintenance : une courte fenêtre subsiste entre les deux requêtes. Un cache
OPcache qui ne revalide pas les fichiers peut empêcher le chargement de la
nouvelle version ; dans ce cas, redémarrer PHP-FPM ou vider OPcache.

## Désinstallation d’une extension installée

La désinstallation est réservée à ROOT et aux extensions non-Core suivies par
un catalogue (`extension_installations` en `installed`, version locale
identique). Une extension installée manuellement (« hors catalogue ») n’est pas
désinstallable depuis l’interface.

Avant de retirer le code, le Core appelle `BaseExtension::uninstallExtension()`.
Cette méthode est vide par défaut et doit être surchargée par l’extension pour
supprimer ses tables, données, configuration et ACL. Elle s’exécute avant la
suppression des fichiers, car elle peut utiliser les classes et helpers de
l’extension ; elle doit rester idempotente pour permettre une nouvelle tentative
après échec.

Le Core déplace ensuite le code et les assets dans
`var/extensions/.uninstall-<op>`, supprime les versions de `migrations` de
l’extension et sa ligne `extension_installations`, puis efface la sauvegarde.
La suppression de l’historique de migration permet une réinstallation propre
qui rejoue les migrations : `uninstallExtension()` doit donc réellement
supprimer les objets de l’extension.

En cas d’échec avant la suppression de la provenance, les fichiers sont
restaurés. Les changements SQL déjà exécutés par le hook ne sont pas annulés.
La confirmation de l’interface rappelle que tables, données, configuration et
ACL peuvent être supprimés définitivement.

## Formulaires utilisateurs (`plg_form`)

`plg_form` est une extension Core distincte du moteur de formulaires techniques
`Lib\Forms\Form`. Son dossier est `src/releases/vdev/core_extensions/Form`, son
namespace `YTassy\Tycms\CoreExts\Form` et sa version suit `APP_VERSION`.

Elle est active par défaut. Une valeur explicite
`core_extensions_enabled['plg_form'] = false` la retire du chargement : elle ne
déclare alors ni route, ni migration, ni registre, comme les autres extensions
Core facultatives. Une extension tierce qui dépend réellement d'elle vérifie sa
présence avant de charger ses propres intégrations.

La migration `1.0.0` crée `form_definitions`, `form_versions`, `form_responses`
et `form_response_bindings`, puis accorde au rôle ROOT les six permissions
`plg_form__*`. La migration `1.0.1` ajoute `form_rate_limits`. La migration
`1.0.2` ajoute `form_consumed_tokens` et l'index de liste
`form_responses(form_id, submitted_at, id)`. Le captcha de preuve de travail
utilise `core_pow_captcha_challenges`, créée par la migration Core `1.1.20`.

`form_consumed_tokens` conserve uniquement l'empreinte SHA-256 du jeton public,
le Space et les IDs de définition/version. Elle survit à la suppression d'une
réponse : un jeton encore valide ne peut donc pas recréer une réponse effacée.
Aucune réponse, adresse ou valeur utilisateur n'y figure.

Le contenu d'une version est validé avant enregistrement : enveloppe stricte,
bornes de taille et de nombre, UUID, propriétés inconnues, textes localisés
déclarés, invariant du bouton de soumission et dépendances interdites entre
règles. Un brouillon incomplet reste acceptable ; la publication exige les
libellés indispensables. La projection localisée ne transporte que les données de
présentation, jamais une définition de confiance.

Une extension déclare ses types de question en implémentant
`Form\ExtensionApi\V1\Question\IFormQuestionTypeProvider`. `plg_form` appelle ce
fournisseur pendant `onAfterLoadExtensions`, avant les routes, et associe chaque
type à l'identifiant réel de l'extension. Le fournisseur reçoit l’interface de
registre `Form\ExtensionApi\V1\Question\FormQuestionTypes`. Le type décrit un
identifiant qualifié, son kind, son handler et ses capacités ; le handler
implémente `Form\ExtensionApi\V1\Question\IFormQuestionType` et ne lit ni la
requête HTTP ni une ACL. Une extension qui peut fonctionner sans `plg_form`
vérifie sa présence avant de charger la classe du fournisseur.

Le moteur Automation fournit aussi `AutomationRunner` via
`AutomationServices::runner()`, une exécution sans run/outbox réservée aux
actions pures ou de lecture. `plg_form` l'utilise pour préparer l'affichage ; la
logique de patchs reste dans `plg_form`.

L'API d'administration est livrée sous `/administrator/api/forms` : lecture,
création, brouillon, brouillon depuis la version publiée, preflight, publication
`migrate` depuis l’éditeur (`keep` reste une voie technique d’API) et archivage. Le WF contrôle le Space réel, verrouille la
définition et refuse une publication identique par `FORM_VERSION_UNCHANGED`.

Le preflight renvoie le hash du brouillon et un rapport de migration : volume
par statut, pertes de questions à confirmer, questions masquées dont les valeurs
seront effacées, erreurs de compatibilité et raisons de refus. La publication
`migrate` est tout-ou-rien : elle est refusée avant toute écriture au-delà de
500 réponses (`FORM_MIGRATION_VOLUME_LIMIT`), avec un champ caché `context` ou
des options `automation` dans la version cible
(`FORM_MIGRATION_CONTEXT_UNSUPPORTED`), ou si une réponse est incompatible.
L’éditeur force `migrate` ; `keep` reste une voie technique d’API. Les identifiants des pertes doivent être confirmés dans la requête. Les réponses
migrées changent de `version_id`, sont recalculées par les règles et ne modifient
jamais `submitted_at`. Le recalcul d'une évaluation et la migration d'une version
évaluée appartiennent au lot Évaluation ; d'ici là, `migrate` est refusé pour une
version cible qui en contient une.

Le composant de page `form.user-form` insère un formulaire publié du même Space
sur une page publique. Il ne copie jamais les questions : la page référence un
`form_id`, le rendu relit la version publiée actuelle et émet un jeton signé
expirant à deux heures. La soumission passe par `POST /form/api/submissions`,
avec CSRF, validation serveur et limitation de débit. Le bouton de soumission de
la version est facultatif : sans lui, le composant public n'affiche aucun
déclencheur et une autre extension peut appeler l'API avec le sien. Le composant
est en création seule ; la modification d'une réponse appartient au contrat de
l'hôte.
L'éditeur d'administration organise la structure et les paramètres dans un
panneau à onglets, avec un aperçu temps réel rendu par le même renderer en mode
`preview`, sans jeton ni soumission. L'aperçu ignore les conditions pour laisser
voir toute la structure. L'onglet Conditions est livré ; l'onglet Évaluation est retiré et le lot
correspondant est en standby. L'écran **Réponses** (routes `/forms/{id}/edit` et
`/forms/{id}/responses`) liste, filtre, détaille, modifie et supprime les
réponses selon `RESPONSE_READ`, `RESPONSE_EDIT` et `RESPONSE_DELETE`. Les
actions significatives émettent aussi des événements métier : cycle de vie du
formulaire vers les comptes `VIEW`, réponses vers les comptes `RESPONSE_READ`.
La charge utile ne contient que des IDs et le titre d'administration pour un
formulaire qui enregistre les réponses. Un formulaire peut désactiver
`store_responses` : aucune ligne de réponse n'est créée, les valeurs sont
transmises au scénario unique `submission_scenario` et peuvent être conservées
dans l'historique Automation. Le scénario est exécuté de façon synchrone ; les valeurs sont toujours dans
`$input->answers`, indexées par nom technique, que la réponse soit enregistrée ou
non. Une chaîne de retour complète la confirmation, une map
`res::info`/`warning`/`danger` est affichée avec son niveau, et une erreur est
affichée sans annuler la réponse.

Un second scénario `display_scenario`, déclenché par `form.display.prepare`, est
exécuté à chaque affichage public, sans run ni outbox. Il retourne des patches
limités aux options, textes, libellés, aides et placeholders ; le serveur les
applique à une copie et refuse toute cible ou propriété inconnue. Il s’exécute
avec une session Auteur isolée et uniquement des actions pures ou de lecture ;
un scénario de lecture peut exposer des données du Space dans le formulaire
public, donc cette sélection doit rester réservée aux administrateurs de
confiance.

### Document hôte de démonstration

La démonstration minimale est une page publique qui insère `form.user-form` et
référence un formulaire publié du même Space. À la soumission, la réponse porte
la liaison `owner_extension = plg_form`, `owner_type = page-component` et
`owner_id = page:{id};node:{uuid}`. La page hôte reste propriétaire de son
document et de ses ACL ; elle ne reçoit aucun endpoint public générique.

Un hôte qui préfère son propre WF résout la façade
`Form\ExtensionApi\V1\Services\FormServices` après le chargement de `plg_form`.
Il vérifie lui-même ses droits, puis charge la version publiée :

```php
use YTassy\Tycms\CoreExts\Form\ExtensionApi\V1\Services\FormServices;

$forms = $this->getExtensionService(FormServices::class);
$version = $forms->versions()->publishedVersion($formId);

if ($version === null
    || $version->space_id !== $spaceId
    || $version->definition_status !== 'active'
    || $version->version_status !== 'published') {
    // refus de l’hôte
}

$prepared = $forms->publicRuntime()->prepare(
    $version->content,
    $locale,
    $version->space_id,
    $existingAnswers,
);
```

`FormVersionView` porte le contenu, les identifiants de définition et de
version, le Space et les statuts. Le service de lecture ne vérifie aucune ACL.
Après le POST,
l’hôte vérifie ses droits, normalise avec
`$forms->runtimeEngine()->normalize(...)`, puis crée la réponse par
`$forms->responses()->createSubmitted($version->form_id, $version->version_id, $answers, ...)`
dans sa propre transaction. `FormResponseService` reçoit des identifiants, charge
la définition et la version, et ne vérifie toujours ni ACL ni transaction. Pour
relire, l’hôte utilise `findById($responseId)` (qui renvoie un
`FormResponseView`), puis `readAnswers($responseId)` ; `updateAnswers($responseId, ...)`
remplace les valeurs. Pour une modification, il charge la version exacte de la
réponse avec `versions()->version($response->form_id, $response->version_id)`
et non la dernière version publiée. Il ne laisse jamais le navigateur choisir le
Space, le propriétaire ou la permission. La démonstration ne doit pas être
transformée en route générique `/form/responses/{id}`.

Le type `form.static.html` rend un HTML éditorial purifié par le sanitizer

Core à l'enregistrement du brouillon et à nouveau avant projection ; le
renderer ne reçoit jamais de HTML brut. Les paramètres généraux couvrent la
largeur maximale, la couleur de fond avec texte clair ou foncé choisi, et le
comportement après soumission (message riche, champs vidés ou redirection vers
un chemin interne). Chaque question porte un
`technical_name` stable, obligatoire à la publication
et unique dans la version : il servira aux automatisations, tandis que les
réponses restent indexées par UUID. Les options de présentation sont déclarées
par type (`ui_keys`, `localized_ui_paths`) : largeur de colonne, taille
Bootstrap, texte d’invite localisé, lignes, disposition des choix et classe CSS
unique.

Le lot 2 complète le catalogue natif : éléments `form.static.video` et
`form.static.spacer`, questions téléphone, URL, champ caché, date/heure,
consentement légal, texte riche, notation, curseur, couleur, pays, et élément
technique `form.technical.captcha`. Le champ caché `context` est reconstruit
côté serveur à partir du contexte autorisé de l'hôte ; la valeur du navigateur
est toujours ignorée. Les textes obligatoires du consentement légal sont
contrôlés à la publication.

Le captcha est un contrat Core réutilisable. `POST /core/api/captcha/pow/challenge`
crée un challenge pour un `purpose` et un contexte technique plat et borné ;
`POST /form/api/submissions` reçoit `captcha_challenge_id` et `captcha_nonce`,
vérifie la preuve et consomme le challenge par une mise à jour atomique
immédiatement avant l'insertion de la réponse. Le contexte est calculé depuis
le jeton de soumission, jamais depuis le corps de la requête. Le Worker du
navigateur ne dépend d'aucune bibliothèque et ne reçoit que le challenge et la
difficulté. Les erreurs de validation ordinaires ne consomment pas la preuve.
La difficulté est réglable dans la configuration du plugin Core, section
**Captcha de preuve de travail**, réservée au Space racine : 18 bits par défaut,
bornée entre 12 et 24. Chaque bit supplémentaire double le travail moyen.

Les conditions sont livrées : un arbre JSON borné `all` / `any` / `not`, les
opérateurs typés et les actions `show`, `hide`, `set_value` et `copy_value` sont
exécutés par le même contrat PHP et Vue, avec des fixtures partagées. La
visibilité effective tient compte des pages et sections ancêtres, les valeurs
contrôlées sont recalculées côté serveur et les questions ordinaires masquées
sont persistées à `null`. Une condition ne peut lire qu'une question toujours
visible et non calculée ; les champs cachés et les cibles contrôlées sont
refusés. L'écran **Conditions** de l'éditeur permet d'écrire les règles
SI / ALORS et affiche les erreurs du validateur de publication.

Les extensions déclarent leurs types de question via
`Form\ExtensionApi\V1\Question\IFormQuestionTypeProvider` et leurs composants Vue
via `registerUserFormQuestionComponents`, `resolveUserFormQuestionComponent` et
`registerUserFormRuntimeComponent` de `@tycms/api/v1`. Ces registres sont distincts
de `registerFormFieldComponent`. Les conditions et les options dynamiques ne
sont pas encore livrées : une version qui en dépend est déclarée indisponible
plutôt que rendue dans un état faux.

## Suivi d’audience (`plg_tracking`)

`plg_tracking` est une extension Core distincte du journal d’événements et de
la file de jobs. Elle collecte les pages vues publiques, les sessions, les
sources et les robots, calcule un score de pertinence paramétrable et purge ses
données par CRON. Elle est chargée par défaut, mais sa collecte est désactivée
dans la configuration de chaque Space.

Le stockage utilise `tracking_sessions`, `tracking_pageviews` et
`tracking_events`, avec `space_id` et des clés étrangères en cascade, sans
partition. La configuration est un formulaire déclaratif par Space ; la vue
`tracking/config` ajoute uniquement le statut et le bouton de mise à jour du
fichier GeoLite2. Le compte et la clé MaxMind sont réservés à ROOT sur le Space
racine, la clé étant chiffrée.

La géolocalisation lit le fichier local avec `geoip2/geoip2` et remplit le pays,
puis la région, la ville et les coordonnées selon `geo_detail`. L’IP client peut
venir de `REMOTE_ADDR`, de `CF-Connecting-IP` ou de `X-Forwarded-For` avec une
liste de proxys de confiance ; seul le mode direct est sûr par défaut. Sans
fichier ou sans IP exploitable, la session est conservée sans pays.

Le composant de page `tracking.optout` (« Bouton de non-suivi ») pose le cookie
`ty_tracking_optout` par la route technique `/tracking/optout` et le retire par
un `POST /tracking/optin` protégé par le CSRF de session.

Le tag de mesure est fourni via `IPageScriptProvider` ; le script client
externe `ASSETS_CORE_PATH . '/plg_tracking/client.js'` envoie le temps, le
scroll, les clics, les téléchargements et les vidéos Bunny à
`/tracking/api/event`. DNT et Global Privacy Control sont respectés par défaut,
mais restent configurables par Space ; le cookie d’opt-out reste prioritaire. La clé de session
et la page sont vérifiées, l’origine contrôlée et les événements limités.

Aucun écran de visualisation n’est fourni par `plg_tracking` : ses datasets
`pageviews`, `sessions` et `events` sont exposés à l’extension Dataviz.

Le contrat d’usage est dans le [guide Suivi d’audience](TRACKING.md) ; la
conception, les décisions et les lots restants sont dans le
[chantier Suivi d’audience](IA/ArchivedWorks/TRACKING.md).

## Dataviz (`plg_dataviz`)

`plg_dataviz` est une extension Core distincte, chargée par défaut. Son socle
serveur fournit trois tables, les permissions `VIEW`, `EDIT` et `SQL`, un
registre de datasets alimenté par les extensions, un moteur de requête en
lecture seule et un moteur de variables SQL. Les datasets `plg_tracking` sont
les premiers exposés ; ils peuvent déclarer des paramètres et des blocs
optionnels. L’écran **Dataviz** liste les datasets du Space courant, permet
à un compte autorisé de créer, tester et modifier un dataset SQL avec le jeton
de sécurité `dataviz_sql_token`, et fournit un éditeur de graphiques avec
ECharts en import dynamique.

Une extension fournit ses datasets en implémentant
`DataViz\Dataset\IDatasetProvider` ; le registre qualifie chaque
identifiant avec son propriétaire réel. Le SQL libre est une capacité séparée :
la permission `plg_dataviz__SQL` n’est accordable que par ROOT et est
protégée par le jeton de sécurité de `configuration.php`. Les tableaux de bord
ne sont pas encore livrés.

Le contrat d’usage est dans le [guide Dataviz](DATAVIZ.md) ; la conception et
les lots sont dans le [chantier Dataviz](IA/ArchivedWorks/DATAVIZ.md).

## Périmètre restant

TyCatalog fournit le catalogue fonctionnel : administration, publication,
rétention, jetons, API publique et client Core pour les sources, la confiance,
la licence, la consultation, l’installation neuve et la mise à jour. Restent la
résolution automatique des dépendances entre extensions — le chargeur constate
un refus mais n’installe ni ne met à jour une dépendance — et la rotation des
clés. Les
compatibilités sont déclarées dans les métadonnées et contrôlées à
l’installation comme à la mise à jour. Installer du PHP revient à lui donner les
droits de l’application ; l’installateur contrôle donc signature, structure,
syntaxe et chemins avant la découverte du paquet par le chargeur. Le socle LMS
(catalogue, pages admin, topics et leçons) est livré ; restent le rendu public,
la progression et l’acceptation, les commandes et l’import.
