# API d’extension : inventaire et architecture cible

> **Document archivé.** Le chantier public V1 est clos. Les conventions
> actives sont dans [Extensions](../../EXTENSIONS.md) et
> [Frontend](../../FRONTEND.md) ; les limites résiduelles sont dans
> [Travaux restants](../TRAVAUX_RESTANTS.md).

État au 31 décembre 2026. Document de travail : il décrit la surface exposée
aujourd’hui, puis une architecture cible pour l’API d’extension. La liste des
interfaces et le découpage restent à valider.

## Objet

La direction retenue est une API d’extension explicite, composée d’interfaces
pour les services, de contrats d’extension et de types de données, rangée sous
une génération versionnée. Le point de départ est l’actuel dossier
`ExtensionApi` de chaque extension Core. Le cadrage complet des contraintes est
dans [Cadre et contraintes](EXTENSION_API_CADRAGE.md).

Deux constats motivent l’inventaire :

- les contrats étendent ou reçoivent des classes concrètes internes ;
- les services sont résolus par `Application::$sharedExtensionsClasses`, un
  localisateur dont la clé est le nom de la classe concrète.

## Méthode

- Lecture initiale des quatre namespaces `*/ExtensionApi` de
  `src/releases/vdev/core_extensions` : 96 types.
- Recherche des importations et des références de chaque type dans
  `src/extensions` et `src/releases/vdev/core_extensions`.
- Analyse des signatures publiques et protégées avec PHP-Parser, pour trouver
  les types extérieurs aux namespaces `ExtensionApi`.
- Comptage des accès aux services du trait `TraitCoreSharedHelpers` par nom de
  propriété.

Les chiffres d’usage sont un indice, pas une règle de définition de l’API. Un
type peut être utile aux extensions sans être encore consommé : `IJobHandler`
est le contrat des gestionnaires de jobs alors qu’aucun code du dépôt ne
l’importe directement, et plusieurs services de formulaires sont utilisés dans
leur propre namespace sans importation.

## Chiffres clés

L’inventaire des sections suivantes décrit l’état initial, avant les migrations
vers `V1` ; l’état courant du lot est résumé au §5.1.

- **96 types** dans les quatre `ExtensionApi` : 62 Core, 17 Form, 16 Automation,
  1 Security. On compte 18 interfaces, 68 classes (dont 21 classes
  `readonly`), 7 énumérations et 3 traits.
- **501 fichiers** hors `ExtensionApi` importent au moins un de ces types dans
  `src/extensions` et `src/releases/vdev/core_extensions`, dont 266 fichiers de
  Core.
- **156 classes** étendent `BaseHelper` et **69** étendent `BaseController`.
- **45 services** accessibles par `TraitCoreSharedHelpers`, totalisant 280
  méthodes publiques. S’y ajoutent 3 services via
  `TraitFrameworkSharedExtensions`, 3 dans `BaseOrmObject` et les services
  concrets de `BaseApplicationItem` (`db`, `session`, `router`, `request`,
  `logger`, `objectValidator`, file de messages).
- **70 types TyCMS** extérieurs aux `ExtensionApi` figurent dans une signature
  publique ou protégée des contrats, dont les 45 services du trait.
- **22 types TyCMS** figurent aussi dans les signatures publiques des 45
  services ; 16 ne sont pas dans les contrats actuels. Ce sont pour l’essentiel
  des modèles ORM (`Space`, `Page`, `User`, `PageHistory`, etc.) et des types du
  noyau. Les deux ensembles réunis portent à **86 types TyCMS distincts**
  atteignables par une extension si les services sont exposés tels quels.
- L’extension installée LMS importe 21 types Core et 1 type Security, et
  utilise 7 des 45 services du trait.

## 1. Services concrets exposés

Le trait `TraitCoreSharedHelpers` expose 45 propriétés typées sur des classes
concrètes. C’est la principale raison pour laquelle l’API n’est pas
versionnable en l’état : la signature publique est la classe du helper, pas un
contrat.

Le tableau complet est en [annexe B](#annexe-b-services-de-traitcoresharedhelpers).
La consommation actuelle ne décrit pas la cible : LMS n’utilise que
`coreAclHelper`, `coreMenuHelper`, `corePublicLocaleHelper`,
`coreShortCodeHelper`, `coreSpaceHelper`, `coreSpaceLanguageHelper` et
`coreUserHelper`, alors que la documentation présente d’autres services comme
destinés aux extensions.

## 2. Types extérieurs dans les signatures

En dehors des 45 helpers, 25 types internes apparaissent dans des signatures
publiques ou protégées. Ils ne pourraient pas rester hors d’une génération
`V1` sans rendre le versionnement incomplet :

- **Noyau framework** : `BaseApplicationItem`, `DB\ORM\BaseOrmObject`,
  `DB\ORM\FieldDef`, `Extensions\BaseTemplate`, `Lib\Forms\Form`,
  `Response\HtmlResponse`, `Routing\Controller\BaseController`,
  `TraitFrameworkSharedExtensions`, `WF\BaseHelper`, `WF\BaseWF`.
- **Registres et services Core** : `Core\Event\EventListenerRegistry`,
  `Core\Models\Page`.
- **Types noyau autorisés par le test de frontière** : `BaseApplicationItem`,
  `DB\ORM\Annotation\Hidden`, `DB\ORM\BaseOrmObject`, `DB\ORM\FieldDef`,
  `Exceptions\TechException`, `Extensions\BaseTemplate`, `Lib\Forms\Form`,
  `Lib\Forms\FormJson`, `Response\ExceptionResponse`, `Response\HtmlResponse`,
  `Response\RedirectResponse`, `Tools\HtmlTools`, `Tools\StringTools`,
  `WF\BaseHelper`, `WF\BaseWF`, ainsi que `DateTimeImmutable`, `DateTimeInterface`, `DateTimeZone`, `InvalidArgumentException` et `ReflectionClass`.
- **Services et modèles Form** : `Form\Models\FormDefinition`,
  `Form\Models\FormResponse`, `Form\Models\FormVersion`, `Form\Plugin`,
  `Form\Question\FormQuestionTypeRegistry`, `Form\Traits\TraitFormHelpers`.
- **Services Automation** : `Automation\Language\SourceSpan`,
  `Automation\Runtime\ExecutionException`,
  `Automation\Traits\TraitAutomationHelpers`.

Ces types ont trois origines différentes : des services internes qui
deviendraient des interfaces `V1`, des modèles qui devraient être des DTO ou
des projections `V1`, et le noyau du framework, qu’il faut décider d’inclure
dans le contrat.

Les signatures des 45 services ajoutent 22 types TyCMS, dont 16 absents des
contrats actuels. Les modèles ORM en sont la partie structurante : `Space`,
`Page`, `PageHistory`, `User`, `Redirect`, `Config`, `AiProvider`,
`SsoProvider`, `SpaceLanguage`, ainsi que `NotificationChannelDefinition`.
S’y ajoutent `Application`, `Request`, `Response`, `FieldType`,
`EventActorType`, `EventAudience`, `EventDefinition` et `PageRenderResult`.
Une interface de service qui garde ces retours expose donc ces classes
internes. Il faut choisir entre les déclarer contrats `V1` ou les remplacer
par des DTO `V1`.

## 3. Le localisateur de services

`Application::$sharedExtensionsClasses` est un tableau privé indexé par nom de
classe. `Application::getOrAddSharedExtensionsClass(string $classeName)` crée
l’objet par `new $classeName($this)` au premier accès, puis le partage pour la
requête. `BaseApplicationItem::getSharedExtensionsClass()` est public et
transmet la demande.

Problèmes pour l’objectif d’interface :

- la clé est une classe concrète : on ne peut pas demander une interface ;
- il n’existe pas de table `interface → implémentation` ;
- la méthode générique est publique et accepte n’importe quelle classe qui
  hérite de `BaseApplicationItem`, y compris une classe interne ;
- la classe concrète devient donc de fait le contrat, et le champ
  `sharedExtensionsClasses` ne peut pas distinguer une surface publique d’un
  service interne ;
- les extensions utilisent aussi ce localisateur pour leurs propres helpers
  (`TraitLmsHelpers`, `TraitLmsWF`), donc son remplacement doit couvrir ce cas.

Ce n’est pas un problème de sécurité : une extension installée est du code de
confiance. C’est un problème de lisibilité et de stabilité : la seule façon
d’obtenir une interface stable est d’introduire une résolution explicite
`interface → implémentation` et de séparer les services publics du noyau.

## 4. Architecture cible

La cible sépare trois choses que le code actuel mélange : le noyau du
framework, le paquet de contrats publics et les implémentations internes. Une
extension installée ne dépendrait que du paquet de contrats et du noyau. Le
code interne de Core garderait ses helpers et ses services.

### 4.1 Un paquet de contrats par extension

Décision retenue : chaque extension possède ses contrats publics. Le lot
pilote Core se trouve dans `core_extensions/Core/ExtensionApi/V1` :

```text
src/releases/vdev/core_extensions/Core/ExtensionApi/V1/
  BaseHelper.php
  BaseController.php
  Acl/
  Page/
  Services/
    CoreServices.php
    Acl.php
    Spaces.php
```

Le namespace est `YTassy\Tycms\CoreExts\Core\ExtensionApi\V1`. Les API Form,
Automation et Security vivent dans leur propre `<extension>/ExtensionApi/V1` ;
les contrats historiques restants sont ceux de Core. Le framework ne garde que
le mécanisme générique de résolution et le noyau ; il ne porte pas les contrats
métier de Core.

Une génération contient tout ce qui est public : interfaces de hooks et de
services, DTO, énumérations, attributs, exceptions, classes de base et traits
publics. Elle ne contient ni helper, ni registre concret, ni accès à la base ou
au routeur.

Un test d’architecture refuse qu’un type `V1` importe une implémentation de
`CoreExts\Core\Helper` ou d’une autre extension. Le paquet ne peut dépendre que
de PHP, des contrats V1 autorisés et d’un noyau déclaré. Le déplacement des 96
contrats actuels est mécanique ; les classes concrètes qui sont aujourd’hui
dans `ExtensionApi` n’y vont pas, elles deviennent des interfaces ou restent des
implémentations internes.

### 4.2 Un noyau stable, pas un noyau d’interfaces

Les extensions héritent de vraies classes (`WF\BaseHelper`,
`Routing\Controller\BaseController`, `DB\ORM\BaseOrmObject`,
`Extensions\BaseTemplate`) et utilisent la base de données, la session ou la
requête. LMS utilise `$this->db` 91 fois, `$this->session` 16 fois et
`$this->request` 2 fois. Ces types font partie du contrat, même s’ils ne
portent pas `V1`.

Je propose de les déclarer **noyau stable de la génération** : ils restent des
classes, et leur surface publique et protégée est gelée pour `V1`, couverte
par le test de signature. Convertir `Database`, `Session`, `Request` ou l’ORM
en interfaces serait un chantier beaucoup plus large sans régler le vrai
problème, qui est l’exposition des helpers et des modèles. Ils peuvent être
abstraits plus tard si un besoin concret le justifie.

### 4.3 Une façade de services

Le trait `TraitCoreSharedHelpers` ne reste pas dans l’API publique. Je propose
de le remplacer par un seul contrat `CoreServices` :

```php
interface CoreServices
{
    public function acl(): Acl;
    public function spaces(): Spaces;
    public function languages(): Languages;
    public function pages(): Pages;
    public function mail(): Mail;
    public function notifications(): Notifications;
    // ...
}
```

Les domaines regroupent les helpers ; ils ne copient pas un helper par
propriété. Par exemple :

| Contrat | Helpers internes actuels |
| --- | --- |
| `Acl` | `AclHelper`, `AclUserResolver` |
| `Spaces` | `SpaceHelper`, `SpaceLanguageHelper` |
| `Languages` | `LanguageCatalogRegistry`, `LanguageTranslator`, `LanguageProjectionHelper`, `PublicLocaleHelper` |
| `Pages` | `PageHelper`, `PageFileList`, `PageHistoryHelper` |
| `Mail` | `MailHelper`, `EmailTemplateHelper`, `EmailTemplateRegistry` |
| `Notifications` | les helpers de notification et `NotificationChannelRegistry` |
| `Jobs` | `JobQueue`, `JobTrafficTrigger` |
| `Events` | `EventEmitter`, `EventLogHelper`, `EventDefinitionRegistry` |
| `Users` | `UserHelper`, `UserRegistrationHelper` |
| `Frontend` | `FrontendAssets`, `CustomScriptsHelper` |

Les registres passés à une méthode de hook deviennent eux aussi des interfaces :
`IEventProvider` reçoit un `EventTypes`, un fournisseur de composants de page
reçoit `PageComponents`, etc. Un registre n’est pas un service à aller chercher
globalement ; c’est l’objet que le hook reçoit pour s’enregistrer.

Un contrat de service ne renvoie pas un modèle ORM. Les signatures actuelles
exposent par exemple `Core\Models\Space`, `Page`, `User`, `PageHistory` ou
`Config`. Je recommande des DTO `V1` en sortie, ou des identifiants et des
valeurs simples, et de garder les modèles ORM dans les implémentations. Sans
cette séparation, un changement de table ou de relation dans Core devient une
rupture de l’API d’extension.

La façade concrète `CoreExtensionServices` est interne. Elle compose les helpers
et n’est jamais publiée. Un adaptateur n’est nécessaire que lorsqu’un helper
renvoie un type interne ou une forme qui ne convient pas au contrat.

Le lot pilote a aussi découvert un besoin hors des six domaines initiaux : la
lecture de la configuration d’une extension par `ExtensionsHelper` dans LMS.
Il est exposé par `extensionConfig()->getParams($extension, $spaceId)` plutôt que
par un accès direct au helper.

### 4.4 Résolution des services

On garde le cache d’instances par requête, mais la résolution publique doit
être explicite. Le framework ne doit pas importer le type `V1` : il expose une
méthode générique et Core enregistre le couple contrat → implémentation.

```php
// À l’amorçage de Core, racine de composition
$app->bindExtensionService(CoreServices::class, CoreExtensionServices::class);

// Dans une base publique V1
trait TraitCoreServices
{
    protected CoreServices $coreServices {
        get => $this->getExtensionService(CoreServices::class);
    }
}
```

`Application` ne fait que vérifier la liaison, vérifier l’`instanceof` et
réutiliser l’instance créée pour la requête. `getSharedExtensionsClass()`
reste un accès interne pour les helpers concrets et pour les services propres à
une extension ; il n’est plus la façon documentée d’obtenir un service Core. Il
n’y a pas de conteneur d’injection ni de résolution par constructeur : le coût
et la complexité seraient disproportionnés pour ce code et cet hébergement.

### 4.5 Deux familles de classes de base

Une base publique `V1` expose `$coreServices` et ne référence que des types `V1`
et le noyau. Une base interne Core étend la base publique ou le noyau et
ajoute les helpers concrets. Les classes internes qui ont besoin de ces helpers
passent sur la base interne ; les extensions restent sur la base publique.

C’est le gros du travail : 156 classes étendent `BaseHelper` et 69
`BaseController`. Le modèle existe déjà avec `CorePageComponent`, qui étend la
base publique `PageComponent`. Le découpage se fait par lot, avec le test
d’architecture comme garde-fou. Sans cette séparation, l’héritage ramène les
helpers concrets dans les classes d’extension et la façade est contournée.

### 4.6 Versionnement

Le numéro est porté par la génération complète, pas par une interface isolée.
Une interface `V1` ne peut pas renvoyer un DTO `V2` ni hériter d’un type d’une
autre génération. `V1` est créé maintenant ; `V2` serait un dossier frère, avec
ses propres classes de base et ses propres interfaces.

Le code de Core peut supporter `V1` et `V2` en même temps en conservant les
deux bases et en enregistrant deux façades ; c’est ce qui permettrait à une
ancienne extension de continuer après une rupture. Avec une seule production,
le remplacement de `V1` par `V2` dans une même release est aussi défendable.
Il faut le décider au moment de `V2`. Les `version.json` installés déclarent
désormais `api_version: 1` dans le schéma 1 ; le chargeur refuse une génération
non servie par le Core et les bornes CMS/PHP hors plage. Il appelle ensuite
`getUnavailabilityReason(ExtensionRuntimeContext)` pour les dépendances et
conditions propres à l’extension. Une extension refusée n’entre pas dans
`Application::$extensions` et reste visible avec son motif.

### 4.7 Vérification

Les contrôles deviennent des tests du dépôt :

- un type du paquet `V1` ne dépend que de `V1`, de PHP et du noyau autorisé ;
- une base publique n’expose aucun helper concret ;
- les extensions installées n’importent que `V1` et leurs propres namespaces ;
  `InstalledExtensionApiBoundaryTest` le vérifie ; aucun adaptateur d’une
  autre famille n’est importé par les extensions ;
- une signature publique ou protégée de `V1` ou du noyau ne change pas sans
  mise à jour de la signature de référence ;
- le chargeur retire toute extension installée dont la génération d’API, les
  bornes ou `getUnavailabilityReason()` l’excluent, et propage ce retrait à ses
  dépendantes ;
- le contrôle d’une mise à jour du Core signale les extensions installées qui
  ne conviennent pas à la génération d’API de la cible ou à ses bornes CMS/PHP,
  sans bloquer la mise à jour.

La référence des signatures est
`src/tests/Fixtures/ExtensionApi/signatures-v1.json` ; elle couvre les types
`ExtensionApi/V1`, les types du noyau déclarés dans le test de frontière et les
services d’infrastructure exposés par `BaseApplicationItem` et les traits
framework, ainsi que les classes de base et le contexte du cycle de vie des
extensions.
`ExtensionApiSignatureTest` échoue sur tout ajout, retrait ou changement de
signature publique ou protégée. Après une évolution volontaire du contrat, la
régénérer avec `./docker/dev/php.sh tools/extension_api_signatures.php` et
relire le diff.

L’audit des imports PHP des familles Core livrées avec le CMS conserve une dette
hors `ExtensionApi\V1` : 16 imports internes entre familles (notifications et
compte de service Automation, configuration Google, vérification captcha Form,
accès administrateur de Security, test d’e-mail de MainTemplate, datasets
DataViz utilisés par Tracking) et 26 imports vers les types de langage
Automation déjà admis par `AdapterBoundaryTest`. Les extensions installées et
les adaptateurs ne sont pas concernés par cette dette ; elle est recensée dans
les travaux restants et nécessiterait des contrats V1 dédiés.

### 4.8 Frontend Vue

Le même raisonnement s’applique au frontend, avec un mécanisme différent. Une entrée `@tycms/api/v1` dans l’Import Map exporte explicitement les
fonctions d’enregistrement, `useApplication()`, les aides d’interface et les
composants que les extensions peuvent utiliser. Les extensions importent ce
qu’elles utilisent ; les noms globaux et le mixin restent le mécanisme interne
de Core. Un contrat de composant est un export explicite, pas un nom global
implicite. L’entrée `@tycms/api/v1` est en place et expose la surface actuelle ;
l’ancien alias `@tycms/api` n’est plus servi.

Le runtime partagé fait partie de la génération : un changement majeur de Vue,
de Pinia ou de Vue Router est une rupture de génération, car un composant
compilé pour Vue 3 ne s’exécute pas sur Vue 4. La promesse lie donc la version
de l’entrée, le runtime fourni et les composants exportés. Les extensions
importent directement `@tycms/api/v1` ; l’alias de transition `@tycms/api` a
été retiré.
Les tests Node de frontière vérifient que les frontends installés importent
uniquement `@tycms/api/v1`, restent dans leur dossier et n’utilisent pas les
propriétés implicites du mixin Core.

### 4.9 Ordre de migration proposé

1. Créer `core_extensions/Core/ExtensionApi/V1`, le contrat `CoreServices` et le test
   d’architecture ; déplacer les contrats existants.
2. Prendre un lot pilote correspondant à ce que LMS consomme : ACL, espaces,
   menu, langues, utilisateur, shortcodes. Écrire les interfaces, les
   adaptateurs et la résolution ; migrer LMS et valider le modèle.
3. Séparer les bases publiques et internes et basculer les classes internes
   par lot. Étendre la façade aux autres domaines.
4. Extraire les modèles ORM des signatures vers les DTO `V1`, famille par
   famille.
5. Ajouter l’entrée frontend `V1`, puis convertir les extensions.
6. Tests de dépendance et de signature : les tests de frontière et la référence
   de signatures sont en place avant la première release publiée avec `V1`.

## 5. Décisions retenues

1. **Paquet** : chaque extension possède son API. Les quatre familles Core,
   Form, Automation et Security ont leur `core_extensions/<Famille>/ExtensionApi/V1` ;
   les contrats historiques restants sont dans Core.
2. **Versionnement** : une génération de plateforme commune pour les quatre
   familles livrées avec le CMS (Core, Form, Automation, Security). Les API des
   extensions installées ont leur propre numéro.
3. **Accès aux services** : une façade par extension (`CoreServices`,
   `FormServices`, etc.), avec des contrats par domaine. La base Core expose
   `$coreServices` via `TraitCoreServices` ; le nom `services` est écarté car il
   entre en collision avec des propriétés existantes des extensions et des
   tests.
4. **Données** : DTO `V1` immuables en sortie des services ; le passage ORM →
   DTO est fait par un mapper interne versionné. Les modèles ORM restent
   internes.
5. **Noyau** : noyau framework gelé par génération, pas converti en interfaces.
6. **Frontend** : entrée `@tycms/api/v1`, exports UI et conversion LMS livrés ; l’alias `@tycms/api` est retiré.
7. **Premier lot** : tranche verticale LMS, avec ACL, espaces, langues, menus,
   utilisateurs, shortcodes et configuration d’extension.

## 5.1 État du lot pilote

Sont en place : le paquet `core_extensions/Core/ExtensionApi/V1`, la liaison
`Application::bindExtensionService()`, la façade `CoreExtensionServices`, les
interfaces et DTO des quatorze domaines, `TraitCoreServices`, les bases
`BaseHelper`, `BaseWF`, `BaseOrmObject`, `BaseView`, `RiaView`,
`PageComponent`, `BaseController` et `BaseTemplate` (avec `AnnotationsOrm\Acl`
et l’ACL via `CoreServices`), les contexts `Page`, `PageRenderResult`, les DTO
`Template` V1 et les services `Pages`, `Templates`, `Languages`, `Crypt`,
`Events`, `Fonts`, `Frontend` et `Sso` nécessaires au rendu et aux services
d’extension, la
migration des helpers, workflows et composants de page LMS, l’attribut WAF dans
`Security/ExtensionApi/V1` et l’API Form V1 :
contrats de questions avec `FormQuestionTypes`, runtime avec les interfaces
`FormPublicRuntime`, `FormRuntimeEngine`, `FormResponseService` et
`FormVersions`, DTO `FormVersionView` et `FormResponseView`, façade
`FormServices`, adaptateurs V1 dans `Form/ExtensionApiAdapter/V1`, logique interne
dans `Form/Runtime` et mappers dans `Form/Mapper/V1`. Les adaptateurs Core V1
sont dans `Core/ExtensionApiAdapter/V1`. Les tests de résolution, de frontière et
d’absence d’accès concrets couvrent ces paquets.

L’API Automation V1 est en place : `language_version` unique sur
`automation_versions`, sélection du langage, signatures d’actions par version,
hooks `IAutomationProvider` (déclencheurs) et `IAutomationLanguageProvider`
(actions), contrats et DTO dans `Automation/ExtensionApi/V1`, adaptateurs dans
`Automation/ExtensionApiAdapter/V1`, façade `AutomationServices`, SDK public
d’action (`BaseAutomationAction`, `ActionArguments`, `AutomationActionException`)
et migration des providers, handlers et services publics consommés par Core/Form.
Aucun adapter, runtime ou trait interne Automation n’est importé par une autre
extension ; un test d’architecture le vérifie, et les handlers d’action Core/Form
n’importent que l’API publique.
Le langage courant est V2 ; V1 reste supportée et dépréciée, avec seulement
`core::getUser`, `core::sendMail` et `core::listMedia`. La migration `1.0.3`
place les scénarios existants en V2.

L’inventaire initial comptait 96 contrats ; aucun contrat historique ne reste
dans les namespaces non versionnés de Core. Les helpers concrets utilisés par le
code Core sont désormais internes dans `Core/Helper` (`BaseHelper`,
`TraitCoreSharedHelpers`, `TraitCoreLang`). Les modèles Core, Form, TyCatalog et
LMS utilisent la base publique `BaseOrmObject` ; leur ACL passe par
`CoreServices::acl()`. Les vues Core internes passent par
`Core\Views\BaseView` et `Core\Views\RiaView`, qui étendent les bases
publiques ; LMS et Test utilisent directement `V1`. Les composants de page Core
passent par `CorePageComponent`, qui étend la base publique et ajoute les
helpers internes ; les composants Form/DataViz/Tracking/LMS utilisent la base V1
et les services publics. Les contrôleurs Core passent par
`Core\Controllers\CoreController` ; les contrôleurs des autres extensions
utilisent `BaseController` V1. `MainTemplate` et les autres templates utilisent
`BaseTemplate` V1 et les services publics, y compris pour la configuration RIA.
Les contrats
`Captcha`, `Mail`, `IPageScriptProvider`, l’annotation `AnnotationsController\Acl`,
les contrats `Menu`, `Notification`, `Security`, `IExtensionEvents`, `Cron`
(`ICronProvider`, `CronTick`, `TraitCronProvider`), `Job` (`BaseJobHandler`,
`JobType`, `IJobProvider`, `JobRegistry`) et `Event` (`Event`, `EventDefinition`,
`IEventProvider`, `IEventListener`, `EventRegistry`, `EventListenerCatalog`),
les fournisseurs `INotificationChannelProvider` et `IPageComponentProvider`, le
DTO `NotificationChannelDefinition`, ou encore ceux de l’ACL (`Permissions`,
attributs de catalogue, rôles et groupes) sont également en V1. Les classes et
workflows des extensions hors Core consomment la façade et les bases V1 ; les
classes internes Core utilisent `Core/Helper/BaseHelper` et ses traits. Côté
frontend, `@tycms/api/v1` expose les registres, `useApplication()`, `useUi()` et
les composants publics ; LMS l’utilise intégralement, sans mixin ni composant
global implicite. Les signatures publiques et protégées des 143 types V1 et des
27 types du noyau (17 importés par V1 et 10 services d’infrastructure), ainsi
que les 4 classes du cycle de vie des extensions, sont figées par la référence
de signatures.

## Annexe A : contrats déclarés

Chaque ligne compte les fichiers qui importent le type ou le citent dans son
propre namespace. La colonne « Même extension » comprend les fichiers internes
de l’extension propriétaire ; « Autres Core » comprend les autres extensions
livrées avec le CMS. Un usage indirect par héritage n’est pas compté.

### Core

| Type | Forme | LMS | Même extension | Autres Core | Doc |
| --- | --- | ---: | ---: | ---: | :---: |
| `BasePermissions` (Acl/BasePermissions) | class | 2 | 3 | 14 | oui |
| `PermDef` (Acl/PermDef) | class | 1 | 6 | 5 | oui |
| `PermissionRequirements` (Acl/PermissionRequirements) | class | 0 | 2 | 0 | oui |
| `Permissions` (Acl/Permissions) | class | 6 | 54 | 12 | oui |
| `RequiresPermissions` (Acl/RequiresPermissions) | class | 1 | 2 | 4 | oui |
| `RoleCrudManageable` (Acl/RoleCrudManageable) | class | 1 | 2 | 5 | oui |
| `Roles` (Acl/Roles) | class | 3 | 14 | 1 | oui |
| `RootPermissionPolicy` (Acl/RootPermissionPolicy) | class | 0 | 1 | 0 |  |
| `UiGroup` (Acl/UiGroup) | class | 1 | 3 | 5 | oui |
| `UserGroups` (Acl/UserGroups) | class | 0 | 9 | 0 | oui |
| `Acl` (AnnotationsController/Acl) | class | 2 | 8 | 1 | oui |
| `Acl` (AnnotationsOrm/Acl) | class | 0 | 2 | 0 | oui |
| `BaseController` (BaseController) | class | 4 | 47 | 18 | oui |
| `BaseHelper` (BaseHelper) | class | 5 | 117 | 48 | oui |
| `BaseOrmObject` (BaseOrmObject) | class | 8 | 21 | 9 | oui |
| `BaseTemplate` (BaseTemplate) | class | 0 | 0 | 1 | oui |
| `BaseView` (BaseView) | class | 2 | 10 | 0 | oui |
| `BaseWF` (BaseWF) | class | 4 | 36 | 11 |  |
| `CaptchaChallenge` (Captcha/CaptchaChallenge) | class | 0 | 2 | 0 |  |
| `CaptchaException` (Captcha/CaptchaException) | class | 0 | 3 | 1 |  |
| `CaptchaVerificationResult` (Captcha/CaptchaVerificationResult) | class | 0 | 2 | 0 |  |
| `ICaptchaProvider` (Captcha/ICaptchaProvider) | interface | 0 | 2 | 1 |  |
| `IEventListener` (Event/IEventListener) | interface | 0 | 4 | 0 | oui |
| `IEventListenerProvider` (Event/IEventListenerProvider) | interface | 0 | 1 | 0 | oui |
| `IEventProvider` (Event/IEventProvider) | interface | 0 | 1 | 1 | oui |
| `ICronProvider` (ICronProvider) | interface | 0 | 2 | 2 | oui |
| `IExtensionEvents` (IExtensionEvents) | interface | 1 | 1 | 5 | oui |
| `BaseJobHandler` (Job/BaseJobHandler) | class | 0 | 6 | 0 | oui |
| `IJobHandler` (Job/IJobHandler) | interface | 0 | 2 | 0 | oui |
| `IJobProvider` (Job/IJobProvider) | interface | 0 | 1 | 0 | oui |
| `JobContext` (Job/JobContext) | class | 0 | 7 | 0 | oui |
| `JobRequest` (Job/JobRequest) | class | 0 | 6 | 0 | oui |
| `JobResult` (Job/JobResult) | class | 0 | 7 | 0 | oui |
| `JobType` (Job/JobType) | class | 0 | 10 | 0 | oui |
| `EmailTemplateDefinition` (Mail/EmailTemplateDefinition) | class | 0 | 6 | 0 | oui |
| `EmailTemplateVariable` (Mail/EmailTemplateVariable) | class | 0 | 5 | 0 | oui |
| `IEmailTemplateProvider` (Mail/IEmailTemplateProvider) | interface | 0 | 1 | 0 | oui |
| `MenuItemDef` (Menu/MenuItemDef) | class | 0 | 4 | 5 | oui |
| `INotificationChannelProvider` (Notification/INotificationChannelProvider) | interface | 0 | 1 | 0 | oui |
| `INotificationSender` (Notification/INotificationSender) | interface | 0 | 1 | 0 | oui |
| `NotificationChannelField` (Notification/NotificationChannelField) | class | 0 | 2 | 0 | oui |
| `IPageComponentProvider` (Page/IPageComponentProvider) | interface | 1 | 1 | 3 | oui |
| `IPageScriptProvider` (Page/IPageScriptProvider) | interface | 0 | 1 | 2 | oui |
| `PageCanvasMode` (Page/PageCanvasMode) | enum | 0 | 2 | 0 |  |
| `PageComponent` (Page/PageComponent) | class | 2 | 2 | 3 | oui |
| `PageDataMode` (Page/PageDataMode) | enum | 0 | 4 | 0 |  |
| `PageEditContext` (Page/PageEditContext) | class | 2 | 11 | 3 | oui |
| `PageNormalizationContext` (Page/PageNormalizationContext) | class | 2 | 20 | 3 | oui |
| `PageRenderContext` (Page/PageRenderContext) | class | 2 | 27 | 3 | oui |
| `PageRenderMode` (Page/PageRenderMode) | enum | 0 | 9 | 3 |  |
| `RiaView` (RiaView) | class | 0 | 1 | 2 | oui |
| `ISecurityCheck` (Security/ISecurityCheck) | interface | 0 | 10 | 0 | oui |
| `SecurityCheckRegistry` (Security/SecurityCheckRegistry) | class | 0 | 2 | 0 | oui |
| `SecurityFinding` (Security/SecurityFinding) | class | 0 | 11 | 0 | oui |
| `Breadcrumb` (Template/Breadcrumb) | class | 1 | 3 | 1 | oui |
| `BreadcrumbItem` (Template/BreadcrumbItem) | class | 1 | 1 | 0 | oui |
| `ContentTemplate` (Template/ContentTemplate) | class | 0 | 3 | 2 | oui |
| `TemplateResponse` (Template/TemplateResponse) | class | 0 | 2 | 0 | oui |
| `VueMode` (Template/VueMode) | enum | 0 | 3 | 1 | oui |
| `TraitCoreLang` (Traits/TraitCoreLang) | trait | 0 | 1 | 0 | oui |
| `TraitCoreSharedHelpers` (Traits/TraitCoreSharedHelpers) | trait | 1 | 10 | 12 | oui |
| `TraitCronProvider` (Traits/TraitCronProvider) | trait | 0 | 1 | 2 | oui |

### Form

| Type | Forme | LMS | Même extension | Autres Core | Doc |
| --- | --- | ---: | ---: | ---: | :---: |
| `FormContentFormat` (Question/FormContentFormat) | enum | 0 | 5 | 0 |  |
| `FormNodeKind` (Question/FormNodeKind) | enum | 0 | 5 | 0 |  |
| `FormQuestionContext` (Question/FormQuestionContext) | class | 0 | 26 | 0 | oui |
| `FormQuestionTypeDefinition` (Question/FormQuestionTypeDefinition) | class | 0 | 3 | 0 | oui |
| `FormQuestionTypeException` (Question/FormQuestionTypeException) | class | 0 | 30 | 0 |  |
| `FormRendererMode` (Question/FormRendererMode) | enum | 0 | 9 | 0 |  |
| `IFormQuestionType` (Question/IFormQuestionType) | interface | 0 | 3 | 0 | oui |
| `IFormQuestionTypeProvider` (Question/IFormQuestionTypeProvider) | interface | 0 | 3 | 0 | oui |
| `FormCaptchaContext` (Runtime/FormCaptchaContext) | class | 0 | 2 | 0 |  |
| `FormPreparationService` (Runtime/FormPreparationService) | class | 0 | 1 | 0 |  |
| `FormPublicRuntime` (Runtime/FormPublicRuntime) | class | 0 | 1 | 0 | oui |
| `FormResponseService` (Runtime/FormResponseService) | class | 0 | 1 | 0 | oui |
| `FormRuntimeContext` (Runtime/FormRuntimeContext) | class | 0 | 4 | 0 | oui |
| `FormRuntimeEngine` (Runtime/FormRuntimeEngine) | class | 0 | 2 | 0 | oui |
| `FormRuntimeException` (Runtime/FormRuntimeException) | class | 0 | 10 | 0 |  |
| `FormRuntimeResult` (Runtime/FormRuntimeResult) | class | 0 | 1 | 0 |  |
| `FormSubmissionToken` (Runtime/FormSubmissionToken) | class | 0 | 2 | 0 |  |

### Automation

| Type | Forme | LMS | Même extension | Autres Core | Doc |
| --- | --- | ---: | ---: | ---: | :---: |
| `ActionContext` (ActionContext) | class | 0 | 3 | 71 | oui |
| `AutomationActionDefinition` (AutomationActionDefinition) | class | 0 | 2 | 5 |  |
| `AutomationActionRegistry` (AutomationActionRegistry) | class | 0 | 11 | 2 | oui |
| `AutomationEventBuffer` (AutomationEventBuffer) | class | 0 | 2 | 0 | oui |
| `AutomationParameterDefinition` (AutomationParameterDefinition) | class | 0 | 2 | 5 |  |
| `AutomationPayloadFieldDefinition` (AutomationPayloadFieldDefinition) | class | 0 | 3 | 2 |  |
| `AutomationPrincipalMode` (AutomationPrincipalMode) | class | 0 | 6 | 2 |  |
| `AutomationPrincipalType` (AutomationPrincipalType) | class | 0 | 8 | 3 | oui |
| `AutomationRunOutcome` (AutomationRunOutcome) | class | 0 | 2 | 0 |  |
| `AutomationTrigger` (AutomationTrigger) | class | 0 | 1 | 1 | oui |
| `AutomationTriggerDefinition` (AutomationTriggerDefinition) | class | 0 | 3 | 2 | oui |
| `AutomationTriggerRegistry` (AutomationTriggerRegistry) | class | 0 | 3 | 2 | oui |
| `AutomationTriggerResult` (AutomationTriggerResult) | class | 0 | 1 | 0 |  |
| `BaseAutomationAction` (BaseAutomationAction) | class | 0 | 1 | 50 |  |
| `IAutomationAction` (IAutomationAction) | interface | 0 | 1 | 0 | oui |
| `IAutomationProvider` (IAutomationProvider) | interface | 0 | 3 | 2 | oui |

### Security

| Type | Forme | LMS | Même extension | Autres Core | Doc |
| --- | --- | ---: | ---: | ---: | :---: |
| `SecurityDoNotCheckPatterns` (AnnotationsController/SecurityDoNotCheckPatterns) | class | 2 | 1 | 13 | oui |

## Annexe B : services de `TraitCoreSharedHelpers`

Chaque ligne compte les fichiers qui utilisent la propriété. Les services
`SessionManager`, `FormFactory` et `ObjectValidator` sont dans
`TraitFrameworkSharedExtensions` ; `SpaceHelper`, `AclHelper` et `UserHelper`
sont aussi répétés dans `BaseOrmObject`.

| Propriété | Contrat concret actuel | Méthodes publiques | Fichiers LMS | Fichiers Core | Doc |
| --- | --- | ---: | ---: | ---: | :---: |
| `coreFrontendAssets` | `FrontendAssets` | 4 | 0 | 3 | oui |
| `coreCustomScriptsHelper` | `CustomScriptsHelper` | 5 | 0 | 2 | oui |
| `coreJobTrafficTrigger` | `JobTrafficTrigger` | 2 | 0 | 1 |  |
| `coreJobQueue` | `JobQueue` | 4 | 0 | 4 | oui |
| `coreSecureVideoHelper` | `SecureVideoHelper` | 7 | 0 | 3 | oui |
| `coreShortCodeHelper` | `ShortCodeHelper` | 5 | 1 | 8 | oui |
| `coreFontHelper` | `FontHelper` | 11 | 0 | 5 | oui |
| `coreLanguageCatalogRegistry` | `LanguageCatalogRegistry` | 4 | 0 | 3 |  |
| `coreLanguageTranslator` | `LanguageTranslator` | 6 | 0 | 4 | oui |
| `coreLanguageProjectionHelper` | `LanguageProjectionHelper` | 3 | 0 | 6 | oui |
| `corePublicLocaleHelper` | `PublicLocaleHelper` | 5 | 3 | 15 | oui |
| `coreAiProviderHelper` | `AiProviderHelper` | 6 | 0 | 1 |  |
| `coreAiGatewayHelper` | `AiGatewayHelper` | 2 | 0 | 1 |  |
| `coreSpaceHelper` | `SpaceHelper` | 14 | 5 | 85 | oui |
| `coreSpaceLanguageHelper` | `SpaceLanguageHelper` | 6 | 1 | 26 | oui |
| `coreMailHelper` | `MailHelper` | 8 | 0 | 5 | oui |
| `coreEmailTemplateRegistry` | `EmailTemplateRegistry` | 3 | 0 | 3 |  |
| `coreEmailTemplateHelper` | `EmailTemplateHelper` | 10 | 0 | 4 | oui |
| `coreCryptHelper` | `CryptHelper` | 2 | 0 | 24 | oui |
| `coreAclHelper` | `AclHelper` | 21 | 6 | 69 | oui |
| `coreAclUserResolver` | `AclUserResolver` | 4 | 0 | 1 | oui |
| `coreEventLogHelper` | `EventLogHelper` | 5 | 0 | 5 | oui |
| `coreEventEmitter` | `EventEmitter` | 3 | 0 | 24 | oui |
| `coreNotificationHelper` | `NotificationHelper` | 8 | 0 | 3 | oui |
| `coreUserHelper` | `UserHelper` | 5 | 2 | 22 | oui |
| `coreNotificationChannelAccessHelper` | `NotificationChannelAccessHelper` | 2 | 0 | 2 | oui |
| `coreNotificationConnectionHelper` | `NotificationConnectionHelper` | 13 | 0 | 3 | oui |
| `coreNotificationDeliveryHelper` | `NotificationDeliveryHelper` | 3 | 0 | 2 | oui |
| `coreNotificationDeliverySender` | `NotificationDeliverySender` | 1 | 0 | 2 | oui |
| `coreNotificationPreferenceHelper` | `NotificationPreferenceHelper` | 7 | 0 | 3 | oui |
| `coreNotificationRateLimitHelper` | `NotificationRateLimitHelper` | 1 | 0 | 1 | oui |
| `coreNotificationSiteSettingsHelper` | `NotificationSiteSettingsHelper` | 3 | 0 | 3 | oui |
| `coreNotificationChannelRegistry` | `NotificationChannelRegistry` | 6 | 0 | 4 | oui |
| `coreEventDefinitionRegistry` | `EventDefinitionRegistry` | 6 | 0 | 1 | oui |
| `coreUserRegistrationHelper` | `UserRegistrationHelper` | 5 | 0 | 5 | oui |
| `coreMenuHelper` | `MenuHelper` | 8 | 3 | 8 | oui |
| `corePageFileList` | `PageFileList` | 8 | 0 | 2 | oui |
| `corePageHelper` | `PageHelper` | 10 | 0 | 11 | oui |
| `corePageHistoryHelper` | `PageHistoryHelper` | 4 | 0 | 1 |  |
| `corePageComponentRegistry` | `PageComponentRegistry` | 9 | 0 | 3 | oui |
| `coreTemplateHelper` | `TemplateHelper` | 4 | 0 | 4 | oui |
| `coreRedirectHelper` | `RedirectHelper` | 13 | 0 | 2 |  |
| `coreSsoProviderHelper` | `SsoProviderHelper` | 14 | 0 | 9 | oui |
| `coreOAuthGrantHelper` | `OAuthGrantHelper` | 5 | 0 | 1 |  |
| `coreBrowserSessionPropertyHelper` | `BrowserSessionPropertyHelper` | 5 | 0 | 3 | oui |

## Annexe C : types ajoutés par les signatures des services

Les 45 helpers exposés ajoutent 22 types TyCMS dans leurs méthodes publiques.
Seize ne figurent pas dans les contrats `ExtensionApi` actuels :

- modèles ORM : `Core\Models\AiProvider`, `Core\Models\Config`,
  `Core\Models\PageHistory`, `Core\Models\Redirect`, `Core\Models\Space`,
  `Core\Models\SpaceLanguage`, `Core\Models\SsoProvider`,
  `Core\Models\User` ;
- noyau ou utilitaires : `Application`, `Request`, `Response`,
  `DB\ORM\Annotation\FieldType`.

Quatre autres types (`BaseApplicationItem`, `Core\Models\Page`,
`DB\ORM\BaseOrmObject`, `Extensions\BaseTemplate`) sont déjà présents dans les
contrats `ExtensionApi` actuels.

Un contrat de service qui conserve ces retours expose ces classes internes.
Le choix du DTO `V1` ou de la classe déclarée contrat doit être fait avant
d’écrire les interfaces.
