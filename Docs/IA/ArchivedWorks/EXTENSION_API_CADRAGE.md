# API d’extension — cadre et contraintes

> **Document archivé.** Le chantier public V1 est clos. Les conventions
> actives sont dans [Extensions](../../EXTENSIONS.md) et
> [Frontend](../../FRONTEND.md) ; les limites résiduelles sont dans
> [Travaux restants](../TRAVAUX_RESTANTS.md).

Ce document est la référence de cadrage de l’API d’extension : propriété des
contrats, versionnement, résolution, coexistence, build et frontend. Il ne
remplace pas les guides de développement ; l’inventaire chiffré et l’état du lot
pilote sont dans [le chantier API](EXTENSION_API.md).

## Décisions actées

- Chaque extension possède ses contrats publics ; Core V1 est dans
  `core_extensions/Core/ExtensionApi/V1`.
- Le framework ne porte que le noyau et le résolveur générique des services.
- Chaque extension expose sa propre façade `<Propriétaire>Services` ; la base
  Core expose `$coreServices` via `TraitCoreServices`.
- Les quatre familles livrées avec le CMS (Core, Form, Automation, Security)
  partagent une génération de plateforme (`V1`, puis `V2` ensemble).
- Les API des extensions installées gardent leur propre numéro de génération.
- Les services retournent des DTO immuables ; le passage ORM → DTO est assuré
  par des mappers internes versionnés, jamais par les contrats publics.
- Les adaptateurs internes qui implémentent une génération sont rangés dans
  `<Extension>/ExtensionApiAdapter/V1` ; la logique interne partagée reste hors
  version.
- Pour Automation, la version du langage de scénarios et la génération
  d’`ExtensionApi` sont deux axes distincts. Les signatures d’actions
  appartiennent au langage ; les handlers utilisent la génération d’API qu’ils
  veulent, sans lien de version stocké.
- Le hook d’actions Automation est porté par le langage
  (`IAutomationLanguageProvider`) ; l’API V1 Automation ne porte que les
  déclencheurs (`IAutomationProvider`). Une extension peut implémenter les deux.
- L’API Automation V1 expose le SDK public d’action (`BaseAutomationAction`,
  `ActionArguments`, `AutomationActionException`). Les handlers Core/Form
  n’importent ni l’adapter ni le runtime Automation ; leur mapping des messages
  métier reste dans une base locale à leur extension.
- Les services hôtes Automation (déclencheurs, événements, notifications,
  lecture des scénarios, exécution transitoire) passent par la façade
  `AutomationServices`. Les consommateurs n’importent ni adapter, ni runtime, ni
  trait interne Automation.

## 1. Acteurs et couches

| Élément | Rôle | Désactivable |
| --- | --- | --- |
| Framework | `Application`, routage, DB/ORM, session, journaux, noyau et résolveur générique des services | non applicable |
| Core | extension obligatoire : administration, ACL, Spaces, langues, pages, services communs | non |
| Extensions Core optionnelles | Form, Automation, Tracking, DataViz, Tools, Matrix, TyCatalog | oui |
| Security | extension Core obligatoire | non |
| Extensions installées | plugins, modules et templates sous `src/extensions` | oui (désinstallation) |

Une **génération** est un ensemble versionné de contrats publics (`V1`, puis
`V2`). Une génération ne contient que des contrats, jamais une implémentation.

## 2. Propriété et emplacement des contrats

### Règle retenue

Chaque extension possède ses contrats publics et son éventuelle API vers les
autres extensions. Le framework ne porte que l’infrastructure générique et le
noyau.

| API | Propriétaire | Emplacement |
| --- | --- | --- |
| API du Core | extension Core | `core_extensions/Core/ExtensionApi/V1` |
| API Form | extension Form | `core_extensions/Form/ExtensionApi/V1` |
| API Automation | extension Automation | `core_extensions/Automation/ExtensionApi/V1` |
| API Security | extension Security | `core_extensions/Security/ExtensionApi/V1` |
| API d’une extension installée | cette extension | `extensions/<type>/<Nom>/ExtensionApi/V1` |

Les racines PSR-4 existantes couvrent déjà ces emplacements
(`YTassy\Tycms\CoreExts\` vers `core_extensions/`, les plugins vers
`extensions/plugins/`). Aucun préfixe Composer supplémentaire n’est nécessaire.
Pour une extension installée, `<type>` vaut `plugins`, `modules` ou `templates`.
Le framework garde le mécanisme générique (`bindExtensionService`,
`getExtensionService`) et les classes du noyau (`WF\BaseHelper`,
`DB\ORM\BaseOrmObject`, etc.), pas les contrats métier de Core.

Les contrats publics et leurs adaptateurs internes restent dans deux dossiers
distincts : `<Extension>/ExtensionApi/V1` pour les contrats, et
`<Extension>/ExtensionApiAdapter/V1` pour les implémentations qui matérialisent
cette génération (façade et services d’adaptation). Les adapter ne sont pas
placés sous `ExtensionApi/V1` afin que ce dossier reste exclusivement
contractuel. Les mappers suivent la même règle dans `<Extension>/Mapper/V1`.
Cette organisation interne évite de renommer les adaptateurs le jour où V2
apparaît ; elle ne transforme pas les adaptateurs en contrats versionnés.

### État actuel

Core, Form, Automation et Security ont leur `ExtensionApi/V1`. Core conserve
encore les contrats historiques qui n’ont pas été migrés. Le framework ne
contient plus que l’infrastructure générique et le noyau.

### Arguments et coût

- Paquet central sous `framework/ExtensionApi/V1` : namespace public court,
  un seul emplacement, test de frontière unique ; en revanche le framework
  paraît propriétaire d’API métier et les extensions tierces n’ont pas le même
  modèle.
- API par extension : propriété lisible, symétrie avec les extensions
  installées, API livrée avec l’extension propriétaire ; en revanche les noms
  complets sont plus longs, les tests de frontière doivent couvrir plusieurs
  dossiers et le voisinage immédiat de l’implémentation augmente le risque de
  fuite. Ce risque doit rester couvert par un test d’imports.

Décision retenue : **API par extension**. L’alternative du paquet central sous
le framework a été écartée : elle donne un namespace public plus court mais
fait porter au framework des contrats qui appartiennent aux extensions.

Le déplacement a changé les noms complets, mais pas la génération `V1` ni le
mécanisme de résolution. Les deux emplacements étaient déjà couverts par les
racines Composer existantes : ce n’était pas une contrainte PSR-4.

## 3. Ce qui est versionné

Sont des contrats publics : interfaces, DTO, énumérations, attributs,
exceptions, classes de base destinées à être étendues et traits publics.
Les helpers, registres concrets, adaptateurs, modèles ORM, classes de plugin
interne et services de résolution restent hors génération au sens des contrats
publics. Les adaptateurs qui implémentent une génération sont seulement rangés
dans un dossier par génération (`ExtensionApiAdapter/V1`, `Mapper/V1`).

Le numéro de génération est porté par le paquet de contrats, pas par une
interface isolée. Une interface V1 ne peut pas renvoyer un DTO V2 ni hériter
d’un type d’une autre génération. V2 doit être indépendant de V1.

### Mapping ORM → DTO

Les DTO sont des vues publiques immuables. Aucun DTO n’importe un modèle ORM,
et aucun modèle ORM ne porte de méthode de sérialisation d’API. Le passage est
unidirectionnel : le mapper interne connaît le modèle et le DTO, le DTO ne
connaît que ses champs publics.

Convention retenue :

- le DTO vit dans `<Extension>/ExtensionApi/V1/...`, en `final readonly`,
  avec un constructeur explicite ;
- le mapper vit dans `<Extension>/Mapper/V1/...`, hors de l’API publique ; il
  peut être une classe statique pure ;
- le service charge les modèles, appelle le mapper et retourne le DTO ;
- le mapper sélectionne explicitement les champs exposés. Une nouvelle colonne
  ORM n’est pas publiée automatiquement ;
- une vue peut composer plusieurs modèles, par exemple `FormVersionView` à
  partir de `FormDefinition` et `FormVersion` ;
- les champs sensibles (`answers`, jetons, évaluation) restent hors DTO et
  passent par des méthodes de service dédiées, après autorisation de l’hôte ;
- V2 a ses propres DTO et mappers ; un mapper V1 ne produit pas un DTO V2 ;
- les mappers se testent sans base ; le chargement, la transaction et l’ACL
  restent au service ou au WF appelant.

On ne construit pas pour l’instant de moteur de mapping générique à base de
réflexion ou d’attributs : le volume actuel ne le justifie pas, et le mapping
explicite rend l’exposition des champs et les changements de schéma prévisibles.
Les adaptateurs Core actuels font encore ce mapping en ligne ; leur extraction
vers `Core\Mapper\V1` suivra la même convention.

## 4. Portée du numéro de version

Propriété et version sont deux décisions distinctes.

- **Une génération par plateforme** pour Core, Form, Automation et Security :
  les quatre familles restent en V1 puis passent ensemble en V2. Compatibilité
  plus simple, car elles sont livrées et testées ensemble et leurs contrats se
  référencent parfois les uns les autres.
- **Une version par famille** : chaque extension peut évoluer seule, mais il
  faut déclarer les dépendances entre générations (Form V1 dépend de Core V1,
  par exemple) et gérer une matrice de compatibilités.

Décision retenue : une génération de plateforme commune pour les quatre
familles livrées ensemble (Core, Form, Automation, Security). Les API fournies
par des extensions installées gardent leur propre numéro, indépendant de celui
du CMS. Des versions par famille Core sont possibles plus tard, mais elles
exigeraient une matrice de dépendances déclarée.

## 5. Résolution et composition

- `Application::bindExtensionService(contrat, implémentation)` associe un
  contrat à une implémentation, une seule fois, avec vérification du contrat et
  de l’interface.
- `Application::getExtensionService(contrat)` résout l’instance partagée pour
  la requête. L’extension ne connaît que le contrat.
- Chaque extension productrice enregistre ses propres liaisons au chargement.
  Le plugin Core enregistre la façade Core.
- V1 et V2 peuvent être liés dans la même Application. Il n’existe pas de
  variable globale « version active ».
- Un contrat n’a qu’une implémentation. Pour plusieurs fournisseurs d’un même
  service (canaux, actions, composants…), utiliser les hooks et registres.
- Une classe d’extension ne peut pas hériter en même temps de `V1\BaseHelper` et
  de `V2\BaseHelper` : la propriété `$coreServices` a deux types
  incompatibles. Une classe cible une génération ; une passerelle entre
  générations doit être un adaptateur explicite.

### Manques actuels

- pas de contrôle de disponibilité (`hasExtensionService`) pour les dépendances
  optionnelles ;
- pas de garantie d’ordre entre le producteur et le consommateur pendant le
  chargement des plugins ; résoudre après `onAfterLoadExtensions` ou plus tard ;
- pas de déclaration de dépendance entre extensions ;
- pas de règle de remplacement d’une liaison par une extension tierce (et il ne
  faut pas en ajouter sans décision explicite).

## 6. API fournie par une extension non-Core

C’est possible techniquement : l’extension définit un contrat dans son propre
namespace, l’implémente, puis `Application::bindExtensionService()` le lie dans
son plugin. Un consommateur le résout par `getExtensionService()`.

Contraintes :

- le contrat ne peut pas résider dans le paquet Core ;
- le producteur doit être installé et chargé ;
- l’absence du producteur se manifeste par une liaison absente ;
- les dépendances, versions d’API et ordre de chargement ne sont pas encore
  déclarés dans les métadonnées ;
- le mécanisme de résolution n’est pas une frontière de sécurité : les
  extensions installées sont du code de confiance.

## 7. Hooks, fournisseurs et attributs

Les services se résolvent par interface ; c’est simple. Les hooks sont
découverts par Core, qui doit donc connaître les générations supportées.

Points actuels à prévoir pour V2 :

- `Form\Plugin` vérifie `instanceof IFormQuestionTypeProvider` ;
- le registre Form vérifie `implementsInterface(IFormQuestionType::class)` ;
- `Automation\Plugin` vérifie `instanceof IAutomationProvider` et
  `instanceof IAutomationLanguageProvider` ;
- le registre d’actions vérifie que le handler implémente `IAutomationAction` ;
- le WAF lit `getAttributes(SecurityDoNotCheckPatterns::class)`.

Chacun devra accepter V1 et V2, ou passer par une passerelle interne, sans quoi
les anciennes extensions perdront silencieusement leurs hooks ou attributs.
Les attributs qui modifient une règle de sécurité, comme l’exemption WAF, sont
particulièrement sensibles à ce point.

## 8. Extensions optionnelles et extensions installées

Core et Security sont toujours chargés ; Form, Automation et les autres
extensions Core optionnelles peuvent être désactivées. Une API dont
l’implémentation dépend d’une extension désactivée peut rester autoloadable
mais ne doit présenter aucun service disponible. Il faut le signaler clairement
au consommateur.

Les extensions installées voyagent avec leur code : installer, mettre à jour ou
désinstaller l’extension emporte son API. Une extension consommatrice doit
déclarer la dépendance ou gérer son absence ; le catalogue ne le fait pas
encore.

## 9. Métadonnées et compatibilité

Les `version.json` d’extension déclarent `api_version`, `cms_min` /
`cms_max_exclusive`, `php_min` / `php_max_exclusive` et `source_versions`.
`api_version: 1` identifie la génération d’API ciblée ; le schéma reste 1.
Le chargeur refuse une génération non servie par le Core avant toute
instanciation.

Les dépendances entre extensions ne sont pas déclarées dans `version.json`.
Chaque extension implémente `getUnavailabilityReason(
ExtensionRuntimeContext) : ?string` et reçoit, avec les métadonnées de toutes
les extensions candidates, les versions exactes de TyCMS et de PHP. Un motif
retiré de l’exécution est affiché dans l’administration. La résolution
automatique d’une dépendance manquante n’est pas assurée.

## 10. Cohabitation V1/V2

- Les deux générations sont des dossiers et namespaces frères.
- Les deux façades peuvent être liées dans la même Application.
- V1 est gelée puis marquée dépréciée dans les docs ; elle reste fonctionnelle
  pendant sa fenêtre de support. Pas d’avertissement d’exécution à chaque appel.
- Le noyau framework est partagé par les deux générations : il doit rester
  compatible avec V1 tant que V1 est supportée. Une rupture du noyau n’est pas
  une simple affaire de namespace.
- Les hooks et attributs doivent être découverts dans les deux générations.
- Le jour où V1 est retirée, une extension V1 non déclarée doit être refusée par
  les métadonnées, pas échouer sur une classe introuvable.

## 11. Frontend

`@tycms/api/v1` est résolu par Import Map. Le côté frontend a les mêmes contraintes
de version, avec une difficulté supplémentaire : le runtime Vue/Pinia/Vue Router
est partagé et externalisé par les bundles d’extension. Une entrée
`@tycms/api/v1` puis `@tycms/api/v2` peut coexister, mais uniquement si le
runtime partagé reste compatible avec les deux. Un changement de Vue majeur est
une rupture de génération (ou impose deux runtimes).

Les mixins, composants globaux et conventions de montage sont aussi une surface
implicite. Le versionnement utile est celui d’une entrée publique explicite, pas
seulement d’un chemin de module. La génération frontend n’est pas encore
en place.

## 12. Build et déploiement

- Les racines PSR-4 existantes couvrent `framework/`, `core_extensions/` et
  `extensions/` ; une API placée chez son propriétaire ne demande pas de mapping
  Composer supplémentaire.
- Le build de release sélectionne `framework/`, `core_extensions/` et les
  extensions installées. Une API dans l’un de ces arbres est incluse ; un dossier
  top-level séparé exigerait une règle de sélection supplémentaire.
- Les extensions installées sont des ZIP signés : leur API suit leur cycle de
  vie et leur installation. Un consommateur ne peut pas supposer la présence
  d’une API tierce.
- Ajouter un champ de métadonnées ou un nouveau type de contrat doit être
  répercuté dans les constructeurs de paquets et les tests de distribution.

## 13. Sécurité et confiance

- Les extensions installées par ROOT sont du code de confiance : le résolveur
  n’est pas un bac à sable et ne porte pas d’ACL.
- Exposer un service ne doit pas exposer une écriture qui contourne les
  workflows et leurs contrôles d’autorisation. Les méthodes publiques doivent
  rester des lectures ou des opérations déjà autorisées par le WF appelant.
- Les attributs qui modifient une règle de sécurité (exemption WAF, par exemple)
  doivent être découverts exactement, avec la même attention en V1 et V2.
- Les secrets, jetons et données personnelles ne doivent pas entrer dans les
  DTO publics sans besoin explicite.

## 14. Tests et gouvernance

Pour chaque génération :

- un test de frontière refuse les imports d’implémentation et les noms internes
  du type `CoreExts\Core\Helper` ou `getSharedExtensionsClass` ;
- un test de signature détecte une rupture dans les contrats une fois V1 gelée ;
- des tests vérifient les liaisons, l’isolation des instances et les DTO ;
- les tests de découverte des hooks doivent couvrir les générations supportées ;
- un test de build vérifie l’inclusion des contrats dans la release ou le ZIP.

Dans le dépôt, `ExtensionApiBoundaryTest` contrôle les contrats et
`AdapterBoundaryTest` contrôle les imports d’adapters et d’internes entre
extensions. Le lot pilote actuel a les tests de frontière et de migration, mais
pas encore le snapshot de signatures, la déclaration d’API des extensions, les
dépendances inter-extensions ni le test multi-générations.

## 15. Points ouverts

1. Métadonnées d’API : nom du champ, génération ou plage, dépendances entre
   extensions.
2. Disponibilité optionnelle : `hasExtensionService()` et ordre de chargement.
3. Découverte multi-générations des hooks et attributs.
4. Fenêtre de support et marquage de dépréciation de V1.
5. Entrée frontend V1/V2 et politique de runtime partagé.
6. Publication et consommation d’API par des extensions tierces.

## 16. Checklist de migration d’une API vers V1

- [ ] les contrats sont dans le dossier de leur propriétaire, sous `V1` ;
- [ ] aucune implémentation, aucun modèle ORM, aucun helper concret dans les
  signatures publiques ;
- [ ] les hooks reçoivent des interfaces de registre, pas des classes concrètes ;
- [ ] les services sont des interfaces, avec une façade et une liaison si
  nécessaire ;
- [ ] les implémentations restent internes et les adaptateurs produisent les
  DTO de la génération ;
- [ ] les tests de frontière et de signature couvrent le nouveau paquet ;
- [ ] la documentation, les métadonnées et les contrôles de compatibilité sont
  à jour ;
- [ ] la découverte des hooks et attributs supporte les générations annoncées.
