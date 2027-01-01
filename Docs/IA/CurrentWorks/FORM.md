# Conception de `plg_form` — formulaires utilisateur

## Statut et mode d’emploi de ce document

Ce document fixe la conception de la nouvelle extension Core `plg_form`. Il est
rédigé comme un **contrat d’implémentation** pour les agents qui reprendront le
chantier. Le socle livré couvre l’extension, ses migrations, ses tables, ses
permissions, le catalogue natif du premier lot puis du lot 2, le validateur du contenu, les
valeurs initiales de réponse, la projection localisée, le cycle administratif
(helpers, WF, API `/administrator/api/forms`), le renderer public, le composant
de page `form.user-form` et la soumission `POST /form/api/submissions`. Les
options d’élément (`ui`), le nom technique obligatoire à la publication, le
bouton de soumission facultatif, le texte riche (`form.static.html`), les
options générales (largeur, fond, couleur du texte) et le comportement après
soumission (message, champs vidés, redirection interne) sont également livrés.
Le lot 2 apporte les éléments statiques vidéo et espaceur, les questions
téléphone, URL, champ caché, date/heure, consentement légal, texte riche,
notation, curseur, couleur et pays, ainsi que le captcha de preuve de travail
Core : table, route de challenge, Worker, vérification et consommation
atomique à la soumission. Le lot 3A livre les conditions exécutées : moteur
JSON borné PHP/Vue avec fixtures partagées, éditeur SI / ALORS, visibilité
effective des pages, sections et éléments, valeurs contrôlées et refus des
saisies falsifiées. Le lot 3B livre la publication `migrate` : rapport de
preflight, confirmations de pertes, migration par lots verrouillés et
tout-ou-rien, limite de 500 réponses, refus des contextes et options dynamiques.
Le lot Évaluation est en standby : son onglet est retiré de l’éditeur et la
migration refuse encore une version qui contient une évaluation. Le reste du
document décrit le comportement attendu de ce qui n’est pas encore construit,
notamment l’évaluation et les automatisations.

Les décisions marquées « retenu » ou « obligatoire » ne doivent pas être
remplacées par une interprétation locale. Une difficulté technique ne justifie
pas de changer silencieusement le modèle, une règle de sécurité ou un calcul.
Tout besoin nouveau ou toute impossibilité doit être signalé au mainteneur avant de
poursuivre la partie concernée.

À la livraison d’un lot :

- les contrats effectivement disponibles rejoignent un guide technique métier ;
- la ligne Formulaires de `Docs/IA/ETAT_DU_PROJET.md` distingue le système
  déclaratif technique existant du nouveau système utilisateur ;
- `version.md` ne contient que les nouveautés utiles aux utilisateurs ;
- le présent document est actualisé sans devenir un journal daté de livraisons.

Consignes de reprise : lire `AGENTS.md`, `Docs/ARCHITECTURE.md`,
`Docs/FRONTEND.md`, `Docs/PAGE_COMPONENTS.md`, `Docs/EXTENSIONS.md`, le présent
document, puis vérifier les méthodes réellement disponibles dans le code. Ne pas
supposer qu’un exemple de ce document existe déjà. Préserver la base de
production, y compris celle de `www.tycms.fr`. Proposer au mainteneur les essais
visuels simples plutôt que de construire un banc navigateur complexe.

---

## 1. Objectif et périmètre

### 1.1 Objectif

`plg_form` fournit des formulaires destinés aux visiteurs et aux utilisateurs du
CMS, par exemple :

- formulaire de contact ;
- inscription à un atelier ;
- questionnaire de satisfaction ;
- questionnaire d’évaluation à axes et scores ;
- formulaire intégré dans le document d’une autre extension.

L’extension couvre quatre domaines distincts :

1. la définition administrative d’un formulaire ;
2. ses versions brouillon et publiées ;
3. la saisie et la conservation d’une réponse ;
4. la soumission de cette réponse dans une interface publique ou fournie par une
   extension hôte.

Le futur système de groupes de travail est un cas d’usage direct : un document
doit pouvoir référencer un formulaire, permettre de saisir une réponse et afficher
les résultats d’évaluation sans recréer le moteur de formulaire.

### 1.2 Ce que `plg_form` ne remplace pas

TyCMS possède déjà `YTassy\Tycms\Lib\Forms\Form`, `FormRenderer.vue`,
`FormFactory` et `registerFormFieldComponent`. Ce système sert aux formulaires
techniques définis par du PHP de confiance : configuration d’extensions,
administration, propriétés de composants de page.

**Il n’est pas le moteur de `plg_form`.** En particulier :

- ne pas stocker une version de formulaire utilisateur comme un `Form` PHP ;
- ne pas assembler les pages utilisateur avec `FormRenderer.vue` ;
- ne pas utiliser `FormFactory` comme registre métier des questions ;
- ne pas faire dépendre la validation publique d’une définition technique
  reconstruite par un `FormsHelper` ;
- ne pas ajouter les types de questions utilisateur dans le registre des champs
  techniques pour simuler rapidement la fonctionnalité.

Les contrôles Vue bas niveau peuvent et doivent être réutilisés lorsque leur
contrat convient : `rich_text_editor`, `color_input`, `code_editor`,
`LocalizedTextField`, `data-table`, modales, raccourcis et client API. Cette
réutilisation ne transforme pas le renderer utilisateur en `FormRenderer`.

### 1.3 Fonctions retenues

- hiérarchie Page → Section → Élément ;
- éléments statiques, questions et éléments techniques ;
- navigation Suivant / Précédent ;
- brouillon unique et versions publiées immuables ;
- réponses rattachées à une version exacte ;
- conservation ou migration atomique des réponses à la publication ;
- règles conditionnelles JSON évaluées en Vue et en PHP ;
- axes d’évaluation, score, confiance et coefficients ;
- automatisations après soumission et préparation dynamique d’options ;
- captcha de preuve de travail sans fournisseur externe ;
- composant de page public en création seule ;
- renderer Vue réutilisable en création, modification, aperçu et lecture seule ;
- registre extensible de types de question PHP/Vue ;
- textes localisés et références `LG_` selon les contrats du CMS.

### 1.4 Fonctions explicitement reportées ou exclues

Ces éléments ne doivent pas être livrés sous prétexte qu’ils sont faciles à
ajouter :

- **le type question mot de passe est reporté** ; aucun mot de passe brut ou
  haché n’est accepté dans une réponse ;
- le radar graphique est une évolution ultérieure ; le résultat d’évaluation doit
  seulement lui préparer une donnée stable ;
- aucun fournisseur reCAPTCHA, Turnstile ou équivalent dans les premiers lots ;
- aucun mini-langage pour les conditions ;
- aucun historique des modifications successives d’une même réponse ;
- aucune table SQL par page, section, élément ou réponse à une question ;
- aucune modification publique d’une réponse par simple identifiant numérique ;
- aucune préparation dynamique relancée à chaque frappe ou changement de réponse ;
- aucune route publique autonome de formulaire imposée : le composant de page et
  les extensions hôtes fournissent les points d’entrée ;
- aucun upload de fichier, signature manuscrite ou paiement sans nouvelle
  conception ;
- aucune résolution générique de dépendances entre extensions ; elle appartient
  au chantier des extensions, pas à `plg_form`.

---

## 2. Terminologie normative

Les noms suivants ont été validés pour éviter la confusion entre donnée et
action.

| Terme métier | Nom technique | Définition |
| --- | --- | --- |
| Formulaire | `FormDefinition` | Identité administrative, Space, état et pointeurs de versions. |
| Version de formulaire | `FormVersion` | Contenu complet et versionné des pages, règles, évaluations et automatisations. |
| Contenu de version | `FormVersionContent` | Contenu JSON d’une version, validé avant enregistrement et projeté pour le rendu. |
| Réponse au formulaire | `FormResponse` | Ensemble des valeurs saisies par un utilisateur, brouillon ou soumises. |
| Réponse à une question | `FormAnswer` | Valeur individuelle associée à l’ID stable d’une question. |
| Soumission | action `submit` | Transition d’une `FormResponse` vers `submitted`, ou création directe d’une réponse soumise. |
| Élément | nœud `element` | Nœud statique, question ou technique placé dans une section. |
| Type de question | `FormQuestionType` | Contrat extensible de configuration, rendu, normalisation et validation. |
| Hôte | extension propriétaire du contexte | Extension qui affiche le renderer et autorise l’accès à la réponse. |
| Liaison de contexte | `FormResponseBinding` | Relation entre une réponse et le contexte de son hôte. |
| Score ajusté | `adjusted_score` | Score d’un axe multiplié par sa confiance. |

Dans l’interface française, employer « Réponses » pour la liste des
`FormResponse`. Ne pas afficher le terme « record ». Réserver « réponse à une
question » à une `FormAnswer` et « soumission » à l’action.

Le mot « document » seul est réservé à la ressource métier d’une extension
hôte, par exemple un document de groupe de travail. Le contenu d’une version de
formulaire est appelé **contenu de version** dans le code
(`FormVersionContent*`) ; la colonne `form_versions.content` stocke ce contenu
JSON.

---

## 3. Emplacement et organisation de l’extension

### 3.1 Extension Core

Identifiants retenus :

- identifiant : `plg_form` ;
- dossier : `src/releases/vdev/core_extensions/Form` ;
- namespace : `YTassy\Tycms\CoreExts\Form` ;
- version : `APP_VERSION`, comme les autres extensions Core ;
- activation : active par défaut, désactivation explicite possible par
  `core_extensions_enabled['plg_form'] = false`.

L’activation doit suivre le même chargement ordonné que `plg_automation`. Une
extension désactivée ne déclare ni routes, ni migrations, ni registres. Une
extension tierce qui dépend réellement de `plg_form` doit vérifier sa présence et
désactiver sa propre intégration si nécessaire ; elle ne doit pas provoquer une
erreur PHP en implémentant une interface absente.

### 3.2 Arborescence cible

Cette organisation indique les responsabilités ; elle n’autorise pas à créer tous
les fichiers dans le premier lot.

`Form/Migration/Mig_1_0_0.php` désigne explicitement une **nouvelle migration à
créer** pour le schéma initial de `plg_form`, enregistrée sous sa propre version
`1.0.0`. Il ne faut modifier aucune migration déjà livrée du Core ou d’une autre
extension. Toute évolution ultérieure du schéma de `plg_form` ajoutera une nouvelle
classe et un nouvel identifiant (`1.0.1`, etc.) sans réécrire la migration
précédente. La rédaction de ce document ne crée aucun fichier PHP.

```text
core_extensions/Form/
  Plugin.php
  Permissions.php
  Controller/
    FormAdminController.php
    FormSubmissionController.php
  WF/
    WFFormDefinition.php
    WFFormResponse.php
    WFFormSubmission.php
  Helper/
    FormDefinitionHelper.php
    FormVersionHelper.php
    FormResponseHelper.php
    FormResponseBindingHelper.php
    FormMigrationHelper.php
  Models/
    FormDefinition.php
    FormVersion.php
    FormResponse.php
    FormResponseBinding.php
  Migration/
    Mig_1_0_0.php
  Definition/
    FormVersionContentValidator.php
    FormVersionContentProjector.php
    FormVersionContentDefaults.php
  Question/
    FormQuestionTypeRegistry.php
    FormQuestionCatalog.php
    Native/
      TextQuestionType.php
      ...
  Runtime/
    FormValidationResult.php
    FormPreparationService.php
    FormSubmissionToken.php
  Mapper/
    V1/
      FormVersionMapper.php
      FormResponseMapper.php
  ExtensionApiAdapter/
    V1/
      FormExtensionServices.php
      FormPublicRuntime.php
      FormRuntimeEngine.php
      FormResponseService.php
      FormVersionReader.php
  Conditions/
    FormConditionEvaluator.php
    FormConditionValidator.php
    FormRuleActionExecutor.php
  Evaluation/
    EvaluationCalculator.php
    EvaluationResult.php
    EvaluationDefinitionValidator.php
  Automation/
    FormAutomationTriggerProvider.php
    FormOptionsPreparation.php
  PageComponents/
    UserForm.php
  ExtensionApi/
    V1/
      Question/
        IFormQuestionTypeProvider.php
        IFormQuestionType.php
        FormQuestionTypes.php
        FormQuestionTypeDefinition.php
        FormQuestionContext.php
      Runtime/
        FormPublicRuntime.php
        FormRuntimeEngine.php
        FormResponseService.php
        FormRuntimeContext.php
        FormRuntimeResult.php
        FormCaptchaContext.php
        FormRuntimeException.php
        FormVersions.php
        FormVersionView.php
        FormResponseView.php
      Services/
        FormServices.php
```

Les classes pures de conditions et d’évaluation ne doivent ni lire la base, ni
contrôler une ACL, ni recevoir un objet Request. Les helpers font les accès
SQL/ORM. Les WF autorisent chaque action. Les contrôleurs restent des adaptateurs
HTTP.

### 3.3 Frontend

Le frontend d’une extension Core utilise le build Core existant, sauf évolution
préalable du contrat de build :

```text
src/ria/src/components/administrator/forms/
src/ria/src/components/features/form/
src/ria/src/components/page/UserForm.vue
src/ria/src/stores/admin_forms.js
src/ria/src/stores/form_submission.js
src/ria/tests/formConditions.test.js
src/ria/tests/formEvaluation.test.js
```

Ne pas créer un second build Vite propre à `plg_form` sans modifier et documenter
le contrat des extensions Core. Les extensions installées communiquent avec les
registres publics via `@tycms/api/v1`, jamais en important un fichier source privé du
Core.

---

## 4. Modèle de persistance

### 4.1 Principes

- Le contenu structuré d’une version est un contenu JSON validé.
- Les réponses sont un objet JSON indexé par les IDs stables des questions.
- Les tables SQL portent les identités, états, relations, recherches et ACL.
- Les versions publiées utilisées par des réponses ne sont jamais supprimées.
- Les dates SQL sont en UTC selon `Docs/ARCHITECTURE.md`.
- Tous les textes JSON sont des chaînes UTF-8 valides, sérialisées sans objet PHP.
- Les tailles maximales sont contrôlées avant persistance, même si la colonne SQL
  est plus permissive.

### 4.2 Table `form_definitions`

Colonnes minimales :

| Colonne | Contrat |
| --- | --- |
| `id` | BIGINT auto-incrémenté. |
| `space_id` | Space propriétaire réel, obligatoire. |
| `admin_title` | Titre d’administration non localisé, 1 à 255 caractères. |
| `status` | `active` ou `archived`. |
| `published_version_id` | Version actuellement publique, nullable. |
| `draft_version_id` | Brouillon courant unique, nullable. |
| `created_by`, `updated_by` | Comptes acteurs, nullable après suppression du compte. |
| `created`, `updated`, `archived_at` | Dates UTC. |

Contraintes :

- index `(space_id, status)` ;
- les deux pointeurs de version sont uniques ;
- une version pointée doit appartenir à la même définition ; cette cohérence est
  revérifiée par le WF, les clés étrangères simples ne suffisant pas ;
- une définition archivée n’accepte plus de nouvelle soumission publique mais
  conserve ses versions et réponses ;
- suppression définitive refusée tant qu’une version ou une réponse existe dans
  les premiers lots.

### 4.3 Table `form_versions`

| Colonne | Contrat |
| --- | --- |
| `id` | BIGINT auto-incrémenté. |
| `form_id` | Définition propriétaire. |
| `version_number` | Entier positif strictement croissant par formulaire. |
| `status` | `draft`, `published` ou `archived`. |
| `content` | MEDIUMTEXT contenant le contenu JSON complet. |
| `content_hash` | SHA-256 du contenu canonique enregistré, pour détecter une modification immuable. |
| `schema_version` | Version du format JSON, initialement `1`. |
| `created_by`, `created`, `updated` | Suivi du brouillon. |
| `published_by`, `published_at` | Publication, null tant que jamais publiée. |

Contraintes :

- unique `(form_id, version_number)` ;
- index `(form_id, status)` ;
- FK `form_id` avec suppression restreinte ;
- un brouillon est modifiable ; une ligne `published` ou `archived` ne change
  jamais de `content`, `content_hash` ou `schema_version` ;
- une ancienne publiée devient `archived` uniquement par transition de statut ;
- le `version_number` n’est jamais réutilisé.

Le hash n’est pas une signature de sécurité. Il sert à vérifier l’immutabilité et
à comparer les contenus ; il ne remplace ni ACL ni validation.

Le contenu canonique est obtenu après normalisation complète : clés des objets
triées récursivement, ordre des listes conservé, aucun espace superflu et encodage
`JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`. Les nombres sont normalisés par
le validateur avant cette sérialisation. Le hash porte sur les octets UTF-8 de
cette chaîne canonique, pas sur une resérialisation arbitraire de l’ORM.

### 4.4 Table `form_responses`

| Colonne | Contrat |
| --- | --- |
| `id` | BIGINT auto-incrémenté, jamais utilisé comme capacité publique. |
| `space_id` | Copié depuis le formulaire pour les recherches et contrôles croisés. |
| `form_id` | Formulaire propriétaire. |
| `version_id` | Version exacte utilisée pour cette réponse. |
| `respondent_user_id` | Compte de session au moment de la création, nullable. |
| `status` | `draft` ou `submitted`. |
| `answers` | MEDIUMTEXT, objet JSON `{question_id: value}`. |
| `evaluation` | MEDIUMTEXT nullable, instantané du résultat. |
| `evaluation_algorithm_version` | Entier nullable, `1` pour le premier algorithme. |
| `submission_token_hash` | SHA-256 nullable du jeton public consommé, unique. |
| `submitted_at` | Première soumission réussie, immuable lors d’une modification ultérieure. |
| `created`, `updated` | Dates UTC. |
| `created_by`, `updated_by` | Acteurs techniques, nullable. |

Contraintes et invariants :

- index `(form_id, status, id)` et `(version_id, id)` ;
- index `(respondent_user_id, form_id)` sans unicité générale ;
- FK avec suppression restreinte pour formulaire et version ;
- le Space de la réponse doit toujours être celui du formulaire ;
- la version doit appartenir au formulaire ;
- `submitted_at` est non nul si et seulement si `status = submitted` ;
- sans question d’évaluation, `evaluation` et `evaluation_algorithm_version` sont
  nuls ; sinon ils sont renseignés et la version de la colonne est identique à
  `evaluation.algorithm_version` ;
- une modification ultérieure ne change ni `version_id`, sauf migration explicite,
  ni `submitted_at` ;
- une nouvelle soumission avec le même jeton public est refusée ou renvoie le même
  succès sans créer de doublon ; elle ne doit jamais insérer une seconde ligne ;
- les réponses anonymes ne possèdent aucun endpoint public de lecture ou
  modification.

Après normalisation, `answers` contient une clé pour chaque question de la version
et aucune autre clé. Une question facultative sans réponse vaut `null`, sauf une
multi-sélection qui vaut `[]`. Toute question masquée y vaut `null`, y compris une
question d’évaluation : son option effective fixe ou héritée appartient au calcul,
pas à la réponse brute enregistrée. Les éléments statiques et techniques sont
absents. Cette forme complète évite de confondre une clé oubliée par le client avec
une absence de réponse.

La règle « une réponse par compte et par formulaire », si activée dans une version,
est appliquée par le WF avec verrouillage de la ligne `form_definitions`, puis
relecture de l’existence avant insertion dans la même transaction. Elle exige
`require_authentication=true` et ne peut pas être activée pour un formulaire
anonyme. Elle ne doit pas devenir une contrainte globale empêchant plusieurs
formulaires ou contextes.

### 4.5 Table `form_response_bindings`

| Colonne | Contrat |
| --- | --- |
| `id` | BIGINT auto-incrémenté. |
| `response_id` | Réponse liée, unique : une réponse a au plus un hôte principal. |
| `owner_extension` | Identifiant technique de l’extension hôte, par exemple `plg_form` ou `plg_workgroup`. |
| `owner_type` | Type logique stable, par exemple `page-component` ou `document`. |
| `owner_id` | Identifiant opaque du contexte, 1 à 191 caractères. |
| `created` | Date UTC. |

Une même page ou un même document peut avoir plusieurs réponses : il n’y a donc
pas d’unicité globale sur `(owner_extension, owner_type, owner_id)`. L’hôte
applique ses propres règles de cardinalité dans son WF.

Cette table ne donne aucune autorisation à elle seule. Elle permet de retrouver le
contexte ; le WF de l’hôte reste responsable de l’accès.

### 4.6 Table du captcha PoW dans Core

Le fournisseur PoW possède sa table technique, proposée sous le nom
`core_pow_captcha_challenges` :

- identifiant aléatoire du challenge et hash unique ;
- contexte d’usage non sensible ;
- difficulté et expiration ;
- date de création et date de consommation nullable ;
- aucune adresse IP, aucun User-Agent et aucune réponse utilisateur en clair.

La consommation est atomique. La purge des challenges expirés est bornée et ne
doit pas transformer une visite ordinaire en traitement lourd.

### 4.7 Ce qui n’est pas stocké

- aucune classe PHP, closure, callback ou chemin d’import Vue dans un contenu ;
- aucune réponse secrète ou mot de passe ;
- aucun secret de scénario, compte Google ou captcha ;
- aucun libellé d’option comme identifiant de réponse ;
- aucune adresse IP brute dans les réponses ou les challenges ;
- aucune donnée utilisateur dans les journaux applicatifs.

---

## 5. Contenu JSON d’une version

### 5.1 Enveloppe

Le contenu stocké dans `form_versions.content` possède cette forme :

```json
{
  "schema_version": 1,
  "pages": [],
  "rules": [],
  "evaluation": null,
  "automations": {
    "submission_scenario": null
  },
  "settings": {
    "store_responses": true,
    "show_scenario_result": false,
    "require_authentication": false,
    "one_response_per_user": false,
    "success_message": "Merci, votre réponse a été enregistrée.",
    "previous_label": "Précédent",
    "next_label": "Suivant",
    "max_width": null,
    "background_color": null,
    "background_text": "dark",
    "after_submit": {
      "mode": "message",
      "redirect_path": ""
    }
  }
}
```

Les propriétés inconnues sont refusées à l’enregistrement. Une évolution du
format incrémente `schema_version` et fournit une migration explicite ; le moteur
ne conserve pas plusieurs variantes implicites « par compatibilité ».

`require_authentication=true` impose un compte de session non bloqué à la
soumission. `one_response_per_user=true` n’est valide que si
`require_authentication=true` et limite alors les réponses à une par compte et par
formulaire. Le message de succès et les libellés de navigation sont localisés.

`max_width` borne la largeur du formulaire entre 320 et 1600 px ; `null` vaut
pleine largeur. `background_color` est une couleur `#RRGGBB` ou `null`.
`background_text` vaut `dark` (texte foncé) ou `light` (texte clair) et reste un
choix explicite de l’auteur, sans calcul de luminance. `after_submit.mode` vaut
`message` (message puis formulaire masqué), `reset` (message puis champs vidés)
ou `redirect` (chemin interne commençant par `/`, sans schéma, hôte ni `//`).
Le message de succès est du texte riche purifié comme les paragraphes HTML.

### 5.2 Textes localisés

Tout texte éditorial suit le contrat existant :

```json
"Texte commun"
```

ou :

```json
{
  "fr": "Texte français",
  "en": "English text"
}
```

Une clé `LG_...` reste une chaîne brute jusqu’à la projection. Les champs
localisés sont déclarés explicitement par le validateur/projeteur ; il ne faut pas
traduire indistinctement toutes les chaînes du contenu. Les IDs, types, valeurs
d’options, clés de scénario, nombres et booléens restent bruts.

Une variante absente suit le comportement du CMS et produit une chaîne vide. À la
publication, les libellés accessibles indispensables — intitulé de question,
libellé du bouton de soumission — doivent être non vides dans la langue par défaut
du Space.

### 5.3 Identifiants

- pages, sections, éléments et règles : UUID générés côté éditeur ou serveur ;
- axes et options d’évaluation : slugs stables
  `[a-z][a-z0-9_-]{0,63}` ;
- types : identifiants qualifiés, par exemple `form.question.text` ou
  `workshop.question.event` ;
- scénarios : clés existantes de `plg_automation`, jamais arbitraires à
  l’exécution.

Dupliquer un élément produit un nouvel UUID. L’opération de duplication complète
remappe les références internes copiées lorsqu’elles ont un sens ; elle ne conserve
jamais accidentellement une condition pointant vers l’original. Supprimer une
question ne supprime pas silencieusement les règles ou évaluations associées :
l’éditeur signale les références à corriger.

### 5.4 Pages, sections et éléments

```json
{
  "id": "3d4ef3ac-1ab4-4ed7-a25e-e45585f2a987",
  "kind": "page",
  "title": "Coordonnées",
  "sections": [
    {
      "id": "f96fd75f-312f-49aa-a9cf-e141f388fbfa",
      "kind": "section",
      "title": "Vous",
      "show_title": true,
      "elements": [
        {
          "id": "cb2a6a6d-ff7a-4f10-b2ec-0f3d1ab3c35d",
          "kind": "question",
          "type": "form.question.email",
          "label": "Votre e-mail",
          "help": "",
          "required": true,
          "default": null,
          "validation": {},
          "config": {},
          "ui": {}
        }
      ]
    }
  ]
}
```

Règles structurelles :

- une page contient une liste ordonnée de sections ;
- une section contient une liste ordonnée d’éléments ;
- un élément ne contient ni page, ni section, ni autre élément ;
- le titre d’une section est facultatif ; `show_title=false` ou un titre projeté
  vide ne produit pas de titre HTML ;
- une section visible possède une délimitation visuelle même sans titre ;
- les pages et sections n’ont pas de valeur de réponse ;
- seuls les éléments `kind=question` alimentent `answers` ;
- `kind` appartient à `static`, `question`, `technical` ;
- le `type` détermine le contrat précis de `validation`, `config` et `ui` ;
- `ui` contient uniquement des préférences de présentation validées : largeur
  de colonne, taille Bootstrap, texte d’invite localisé, lignes, disposition des
  choix et une classe CSS unique du thème. Jamais de style inline ni de HTML.

Bornes initiales du contenu :

- 1 Mio de JSON sérialisé ;
- 50 pages ;
- 50 sections par page ;
- 100 éléments par section et 1 000 éléments au total ;
- 500 options statiques par question ;
- profondeur fixe Page → Section → Élément, sans autre imbrication.

Ces bornes sont des garde-fous, pas des objectifs de contenu. L’éditeur doit
rester utilisable bien en dessous.

---

## 6. Catalogue des éléments natifs

### 6.1 Propriétés communes aux questions

Toute question possède :

- `label` localisé ;
- `help` localisé facultatif ;
- `required` booléen, sauf règle spéciale de l’évaluation ;
- `default` compatible avec le type, ou `null` ;
- `technical_name` : identifiant stable pour l’automatisation, obligatoire à
  la publication, unique dans la version et au format `[a-z][a-z0-9_]{0,63}` ;
- `validation` limité aux clés déclarées par le type ;
- `config` limité au schéma du type ;
- `ui` limité aux options de présentation connues : `cols` (1 à 12), `size`
  (`sm`, `normal`, `lg`), `placeholder` localisé, `rows` (2 à 20), `layout`
  (`stacked`, `inline`, `columns_2`, `columns_3`) et `css_class` (une seule
  classe, sans point ni espace).

Les valeurs `default` sont appliquées côté serveur. Les valeurs reçues du
navigateur sont normalisées puis validées contre la version serveur, jamais contre
la définition JSON renvoyée par le client.

Pour `required=true`, la présence est vérifiée après normalisation : texte non
vide après trim, choix simple non nul, multi-sélection d’au moins un élément,
consentement légal égal à `true`, option d’évaluation non nulle. Les nombres `0`,
le booléen `false` d’une question non légale et la chaîne `'0'` sont des valeurs
présentes. Pour un texte riche, la présence est évaluée sur le contenu texte et les
médias autorisés après purification, pas sur la seule présence de balises vides.

### 6.2 Éléments statiques

| Type | Contenu et sécurité |
| --- | --- |
| `form.static.heading` | Texte localisé, niveau `h2`, `h3` ou `h4`. Pas de `h1` imposé dans la page hôte. |
| `form.static.text` | Texte localisé brut, rendu avec échappement et gestion des retours à la ligne. |
| `form.static.html` | HTML localisé purifié à chaque sauvegarde du brouillon et à nouveau avant projection, avec le profil éditorial retenu. |
| `form.static.video` | Média du Space ou flux pris en charge par le contrat vidéo existant. Aucun iframe ou code d’intégration libre dans les premiers lots. |
| `form.static.separator` | Séparateur horizontal avec marges bornées. |
| `form.static.spacer` | Espace vertical de 4 à 200 px, sans CSS libre. |

Un élément statique n’a ni `required`, ni `default`, ni `FormAnswer`.

### 6.3 Questions simples

| Type | Valeur persistée | Validation principale |
| --- | --- | --- |
| `form.question.text` | Chaîne | Trim des espaces périphériques, 255 caractères par défaut, borne configurable dans la limite du type. |
| `form.question.textarea` | Chaîne | 10 000 caractères par défaut, texte brut. |
| `form.question.number` | Entier ou flottant JSON | Nombre fini, min/max/step déclarés ; jamais `NaN` ou infini. |
| `form.question.email` | Chaîne | Trim, 254 caractères maximum, validation e-mail sans vérification DNS ; ne pas convertir aveuglément tout l’e-mail en minuscules. |
| `form.question.telephone` | Chaîne | 3 à 32 caractères, chiffres et séparateurs téléphoniques admis ; ne pas stocker comme nombre. |
| `form.question.url` | Chaîne | HTTP(S), 2 048 caractères maximum ; échapper au rendu et ne pas exécuter de protocole tiers. |
| `form.question.color` | Chaîne | `#RRGGBB` ou `#RRGGBBAA` selon `allowAlpha`, en cohérence avec `color_input`. |
| `form.question.country` | Chaîne de 2 lettres | Code ISO 3166-1 alpha-2 présent dans le catalogue serveur, stocké en majuscules. |

### 6.4 Questions à options

| Type | Valeur persistée |
| --- | --- |
| `form.question.select` | ID d’option sous forme de chaîne, ou `null`. |
| `form.question.radio` | ID d’option sous forme de chaîne, ou `null`. |
| `form.question.checkbox` | Liste d’IDs uniques, ordre de sélection conservé, ou liste vide. |

La source est déclarée dans `config.options_source`, avec exactement deux modes :

```json
{
  "mode": "static",
  "options": [
    {
      "value": "workshop_morning",
      "label": "Atelier du matin",
      "disabled": false
    }
  ]
}
```

ou :

```json
{
  "mode": "automation",
  "scenario_key": "workshop-available-events"
}
```

Le mode statique contient ses options dans la version. Le mode automatisation ne
contient aucune liste copiée : le scénario est résolu selon la section 17 au moment
de la préparation et de la soumission. Les deux propriétés `options` et
`scenario_key` ne peuvent pas être présentes ensemble. Seuls `select`, `radio` et
`checkbox` acceptent une source d’options.

Chaque option suit les règles suivantes :

- `value` est un identifiant stable non localisé de 1 à 255 caractères ;
- `label` est localisé ;
- les valeurs sont uniques dans la question ;
- une option `disabled` ne peut pas être nouvellement sélectionnée ;
- une ancienne réponse contenant une option devenue désactivée reste lisible ;
  elle peut être migrée sans changement si l’option existe toujours, mais une
  modification manuelle doit choisir une option active avant une nouvelle
  soumission ;
- la réponse doit appartenir aux options effectivement préparées côté serveur ;
- les libellés ne sont jamais rendus avec `v-html`.

### 6.5 Date et heure

Type unique `form.question.datetime`, avec `config.mode` :

| Mode | Valeur JSON | Interprétation |
| --- | --- | --- |
| `date` | `YYYY-MM-DD` | Jour calendaire, sans conversion de fuseau. |
| `time` | `HH:MM:SS` | Heure locale civile, sans date. |
| `datetime` | ISO 8601 UTC se terminant par `Z` | Instant converti depuis le fuseau explicite du contexte de saisie. |

Les bornes min/max utilisent le même mode. Un datetime ne doit pas être interprété
avec le fuseau implicite du serveur. Le contexte de saisie choisit le fuseau du
Space ou un fuseau explicitement transmis par l’hôte autorisé.

### 6.6 Questions spécialisées

| Type | Contrat |
| --- | --- |
| `form.question.rich_text` | Chaîne HTML purifiée à l’entrée, 100 000 octets maximum par défaut. Le rendu n’utilise que le HTML déjà purifié et ne reprend jamais la soumission brute. |
| `form.question.rating` | Entier de `1` à `max`, `max` entre 3 et 10 ; représentation étoiles sans impact sur la valeur. |
| `form.question.slider` | Nombre entre `min` et `max`, aligné sur `step` avec tolérance flottante définie par le type. |
| `form.question.legal` | Booléen ; la case doit valoir `true` lorsque le consentement est obligatoire. La preuve associe réponse, version immuable, ID de question et date de soumission. |
| `form.question.evaluation` | ID d’une option de l’échelle standard de la version ; contrat détaillé dans la section Évaluation. |

Le texte légal est dans la version, pas dans une table séparée. Une modification du
texte exige donc une nouvelle version publiée.

### 6.7 Champ caché

Type `form.question.hidden`, valeur chaîne de 2 048 caractères maximum.

Un champ caché n’est **pas** une valeur de confiance envoyée par le navigateur.
Trois sources sont autorisées :

1. `fixed` : valeur fixe définie dans la version ;
2. `context` : valeur initiale reconstruite côté serveur par l’hôte ;
3. `controlled` : valeur calculée par une règle `set_value` ou `copy_value`.

En mode `context`, le serveur ignore obligatoirement l’entrée cliente et réinjecte
directement la valeur attendue. Aucun mode ne permet au navigateur de choisir
librement la valeur.

### 6.8 Éléments techniques

| Type | Contrat |
| --- | --- |
| `form.technical.captcha` | `config.provider = pow`, aucune `FormAnswer`. La difficulté reste centralisée dans Core ; la preuve est vérifiée séparément et n’est pas stockée dans `answers`. |
| `form.technical.submit` | `config.label` localisé et variante visuelle limitée au catalogue du renderer, aucune `FormAnswer`. Ce libellé est l’unique source du texte du bouton. Le bouton est facultatif. |

Contraintes de navigation :

- zéro ou un bouton de soumission ;
- s’il est présent, il se trouve sur la dernière page structurelle, dans une
  section non conditionnelle ;
- s’il est présent, cette dernière page ne peut pas être masquée par une règle ;
- le bouton et le captcha requis ne peuvent pas être masqués, ni directement ni
  par une action visant leur section ou un autre ancêtre ;
- les autres pages, sections et éléments peuvent avoir des conditions ;
- le captcha est facultatif, avec zéro ou un élément par version ; lorsqu’il est
  présent, il est requis et placé avec le bouton ;
- sans bouton, la version reste publiable : l’hôte fournit sa propre soumission
  et appelle l’API de soumission avec son propre déclencheur.

Cet invariant garantit qu’une combinaison de conditions ne rende jamais un
formulaire avec bouton impossible à soumettre.

### 6.9 Mot de passe : exclusion ferme

Aucun type `form.question.password` n’est enregistré dans les premiers lots. Une
version importée ou un brouillon contenant ce type est refusé comme type inconnu.

Une future conception devra garantir une valeur transitoire, jamais persistée dans
`form_responses`, `automation_events`, `automation_runs`, les steps ou les logs.
Elle ne fera pas l’objet d’un ajout opportuniste dans le catalogue actuel.

---

## 7. Cycle de vie des versions et publication

### 7.1 Création et édition

- La création d’un formulaire crée la version `1` en `draft`.
- Enregistrer un brouillon ne modifie jamais la version publiée.
- Lorsqu’un formulaire publié n’a pas de brouillon, « Modifier » copie la version
  publiée vers `version_number + 1` en `draft`.
- Il existe au plus un brouillon courant pointé par `draft_version_id`.
- Après publication, aucun nouveau brouillon n’est créé tant que l’utilisateur ne
  demande pas une modification.
- La prévisualisation lit le brouillon sans appel de soumission réel et sans
  création de `FormResponse`.

### 7.2 Validation avant publication

La publication est refusée si au moins une condition n’est pas remplie :

- structure, bornes et schéma JSON valides ;
- IDs uniques et références internes résolues ;
- types de question disponibles et configurations valides ;
- s’il existe, un bouton de soumission valide sur la dernière page non
  conditionnelle ;
- règles valides, bornées et sans dépendance interdite ;
- axes, options et politiques d’évaluation valides ;
- scénario référencé existant, publié, du même Space et du bon trigger ;
- textes obligatoires présents dans la langue par défaut ;
- HTML statique purifié ;
- aucune référence orpheline à une question, un axe, une option ou un parent.

Un brouillon peut être sauvegardé avec des avertissements incomplets, mais pas
publié.

### 7.3 Transition de publication

Dans la transaction du WF, avec verrouillage de la définition :

1. relire le brouillon et la permission `plg_form__PUBLISH` sur son Space réel ;
2. revalider le contenu serveur ;
3. calculer son hash canonique ;
4. si le contenu est identique à la version déjà publiée, retourner le conflit
   `FORM_VERSION_UNCHANGED` sans changer les pointeurs, créer une version ou lancer
   une migration ;
5. transformer l’ancienne `published` en `archived` ;
6. transformer le brouillon en `published` et renseigner auteur/date ;
7. mettre à jour `published_version_id` et vider `draft_version_id` ;
8. appliquer la migration obligatoire de l’interface (ou la conservation technique
   via l’API) décrite ci-dessous ;
9. journaliser uniquement les métadonnées techniques après le résultat approprié,
   jamais le contenu du formulaire ou des réponses.

### 7.4 Conservation technique `keep`

L’interface de publication force désormais `migrate` : un auteur ne peut pas
conserver des réponses sur une ancienne version. La conservation reste une voie
technique d’API, pour les tests et les secours d’exploitation.

Les réponses conservées restent sur leur `version_id`. Leur affichage, leur
validation en modification et leur évaluation utilisent toujours cette version.
Leur instantané d’évaluation n’est pas recalculé.

### 7.5 Migration obligatoire `migrate` : tout ou rien

La migration est le comportement de la boîte de publication. Elle concerne les
réponses `draft` et `submitted` et elle est **atomique** :
si une réponse est incompatible, aucune réponse n’est migrée et la publication
avec migration est annulée. L’utilisateur peut ensuite corriger le brouillon ou
publier avec `keep`.

La migration ne change jamais seulement `version_id`. Pour chaque réponse :

1. appliquer les correspondances de questions autorisées ;
2. appliquer les nouvelles valeurs par défaut ;
3. recalculer les règles et les champs contrôlés ;
4. effacer les valeurs des questions ordinaires devenues masquées ;
5. valider les types et options dans la nouvelle version ;
6. pour une réponse soumise, valider les obligations de la nouvelle version ;
7. pour un brouillon, tolérer l’absence de réponses obligatoires mais pas un type
   invalide ;
8. recalculer l’évaluation et remplacer son instantané ;
9. mettre à jour `version_id`, `answers`, `evaluation` et `updated`.

### 7.6 Compatibilités de migration initiales

Les conversions suivantes sont autorisées :

- même type, configuration compatible ;
- `text` → `textarea` ;
- `textarea` → `text` si chaque valeur respecte la nouvelle limite ;
- `select` ↔ `radio` si la valeur existe dans les options cibles ;
- conservation d’une option existante mais `disabled` pour une ancienne réponse,
  sans autoriser cette option lors d’un nouveau choix manuel ;
- restrictions supplémentaires si chaque valeur existante les respecte ;
- nouvelle question facultative avec valeur par défaut ou `null` ;
- nouvelle question obligatoire uniquement si un défaut valide existe ;
- question supprimée uniquement après confirmation explicite de la perte des
  valeurs associées dans le rapport de prépublication.

Toute autre conversion est incompatible sans map de migration dédiée, qui ne fait
pas partie des premiers lots : texte → nombre, nombre → date, choix simple → choix
multiple, changement d’échelle sans conservation des IDs, etc.

Le rapport de précontrôle distingue :

- erreurs bloquantes ;
- questions supprimées et pertes confirmables ;
- questions masquées dont les valeurs seront effacées ;
- évaluations recalculées ;
- nombre de brouillons et de réponses soumises concernés.

Le preflight renvoie le `content_hash` contrôlé et les IDs des pertes confirmables.
La requête de publication renvoie ce hash et les confirmations. Après verrouillage,
le serveur compare le hash du brouillon courant et recalcule le rapport : un
brouillon modifié ou une confirmation manquante est refusé. Le rapport client ne
constitue jamais une preuve de compatibilité.

Le traitement initial est synchrone et transactionnel, avec lectures par lots et
verrouillage adapté. Il ne charge pas toutes les réponses en mémoire en une seule
fois. Un dépassement des limites d’hébergement provoque un rollback et un message
générique ; il ne produit jamais une migration partielle. Un traitement différé
pour très gros volumes demandera une conception ultérieure.

La migration synchrone est limitée à **500 réponses**, brouillons compris. Le
preflight compte les lignes et refuse `migrate` au-delà avec
`FORM_MIGRATION_VOLUME_LIMIT`, avant toute écriture. Cette borne évite un verrou
de plusieurs milliers de lignes pendant une durée incompatible avec un hébergement
mutualisé. Elle ne change pas le choix `keep`, qui reste disponible.

### 7.7 Verrouillage commun

L’ordre de verrouillage est identique pour publication, création, modification et
migration : **définition → captcha/compteurs éventuels → réponse → binding →
outbox**. Aucun chemin ne prend ces verrous dans l’ordre inverse.

- toute soumission verrouille la définition avant de relire la version publiée ;
- toute modification verrouille la définition puis la réponse avant de la relire ;
- toute migration verrouille la définition puis traite les réponses dans cet ordre ;
- l’hôte verrouille dans cet ordre et `FormResponseService` ne pose aucun verrou
  lui-même ; il recharge la définition avant la version ;
- `one_response_per_user` utilise ce même verrou de définition ;
- l’outbox n’est écrite qu’après réponse et binding.

Ainsi, une soumission ne peut pas insérer une réponse sur l’ancienne version après
le passage de la migration, et une modification concurrente ne peut pas écraser
une réponse fraîchement migrée.

### 7.8 Contextes et options dynamiques pendant une migration

Dans les premiers lots, `migrate` est refusé si la **version cible** contient :

- un champ caché `context`, qui exige une reconstruction propre à l’hôte ;
- une source d’options `automation`, qui exigerait un appel externe ou un contexte
  utilisateur par réponse.

Le preflight retourne `FORM_MIGRATION_CONTEXT_UNSUPPORTED` avant toute écriture.
Il ne relance jamais un scénario distant pour chaque réponse. Un futur contrat de
migration par hôte pourra lever cette restriction après conception de ses ACL, de
ses verrous et de ses budgets. La conservation `keep` reste toujours possible.

---

## 8. Moteur de conditions

### 8.1 Pourquoi du JSON

Les conditions utilisent un arbre JSON borné. Ce choix permet :

- un éditeur « SI / ALORS » sans parser ;
- une validation stricte des références et types ;
- une exécution identique en PHP et Vue ;
- des tests partagés entre les deux runtimes ;
- aucune injection de code et aucun `eval` ;
- une migration et un diagnostic compréhensibles.

Le langage de `plg_automation` ne doit pas être réutilisé pour la visibilité ou les
affectations interactives.

### 8.2 Forme générale

```json
{
  "id": "a8e93008-c699-4d27-8db0-149a2f1666f8",
  "enabled": true,
  "when": {
    "all": [
      {
        "question": "cb2a6a6d-ff7a-4f10-b2ec-0f3d1ab3c35d",
        "operator": "eq",
        "value": "yes"
      },
      {
        "any": [
          {
            "question": "0e7a9283-94f6-4b36-a579-fcf8b95e06ae",
            "operator": "is_not_empty"
          },
          {
            "not": {
              "question": "ce2f5140-69f2-4f1d-a172-c2b2ea2481a6",
              "operator": "is_empty"
            }
          }
        ]
      }
    ]
  },
  "then": [
    {
      "action": "show",
      "target": "d4a579ec-34fb-4c92-bf6f-e3f8d153b5aa"
    }
  ]
}
```

Groupes : `all`, `any`, `not`. Une feuille référence une `question` existante.
Les groupes vides sont refusés. Une règle désactivée est conservée dans le
brouillon mais ignorée à l’exécution. Ses références et ses actions restent
validées à la publication afin qu’une réactivation ne révèle pas une règle brisée.

Bornes initiales :

- 200 règles ;
- profondeur 5 de groupes ;
- 1 000 feuilles de condition au total ;
- 20 actions par règle ;
- une condition ne lit qu’une réponse, jamais un libellé ou une position.

### 8.3 Opérateurs

| Famille | Opérateurs | Types admis |
| --- | --- | --- |
| Égalité | `eq`, `neq` | Scalaires du même type ; nombres entiers/flottants comparables entre eux. |
| Présence | `is_empty`, `is_not_empty` | Tous types. |
| Comparaison | `lt`, `lte`, `gt`, `gte` | Nombres, dates, heures et datetimes de même mode. |
| Intervalle | `between` | Nombre ou date/heure/datetime, bornes incluses `min` et `max`. |
| Appartenance | `in`, `not_in` | Scalaire comparé à une liste de scalaires du même type. |
| Texte | `contains`, `not_contains`, `starts_with`, `not_starts_with`, `ends_with`, `not_ends_with` | Chaînes, sensibles à la casse. |
| Multi-sélection | `contains_any`, `contains_all`, `excludes` | Liste de réponse comparée à une liste d’IDs. |

Aucun opérateur regex n’est fourni : il compliquerait la parité PHP/JS et
introduirait un risque de complexité inutile.

### 8.4 Définition de vide et valeurs absentes

Sont vides :

- `null` ;
- la chaîne `''` ;
- la liste `[]`.

Ne sont pas vides :

- `0` et `0.0` ;
- `false` ;
- la chaîne `'0'`.

Une question absente du payload est normalisée à `null` avant évaluation. La table
suivante fixe les opérateurs sur `null` :

| Opérateur sur `null` | Résultat |
| --- | --- |
| `is_empty`, `eq null`, `not_in`, `not_contains`, `not_starts_with`, `not_ends_with`, `excludes` | `true` |
| `is_not_empty`, `neq null`, `lt`, `lte`, `gt`, `gte`, `between`, `in`, `contains`, `starts_with`, `ends_with`, `contains_any`, `contains_all` | `false` |

`excludes` signifie « aucune intersection entre la liste de réponse et la liste
littérale ». Les listes littérales de `contains_any`, `contains_all` et `excludes`
sont non vides et limitées à 100 valeurs. Une liste vide pour `in` retourne faux,
et pour `not_in` vrai. `between` exige `min <= max`. Les opérations de texte exigent
une chaîne recherchée non vide de 1 à 255 caractères.

Les datetimes sont comparés comme instants UTC, jamais comme chaînes. Les entrées
invalides ou de mauvais type sont rejetées pendant la normalisation ; le moteur ne
doit pas transformer silencieusement une erreur de type en condition fausse.

### 8.5 Actions

| Action | Cible | Effet |
| --- | --- | --- |
| `show` | Page, section ou élément | Demande de visibilité si aucune décision prioritaire n’existe. |
| `hide` | Page, section ou élément | Demande de masquage si aucune décision prioritaire n’existe. |
| `set_value` | Question | Affecte une valeur littérale typée. |
| `copy_value` | Question cible | Copie la valeur d’une question source déclarée dans `source`. |

Les règles sont évaluées dans leur ordre déclaré. Pour chaque cible :

- la première action `show` ou `hide` dont la règle est vraie décide de sa
  visibilité ; les actions de visibilité suivantes sur cette cible sont ignorées ;
- la première action `set_value` ou `copy_value` dont la règle est vraie décide de
  sa valeur ; les suivantes sur cette cible sont ignorées ;
- sans action applicable, la visibilité par défaut est visible et la valeur reste
  celle normalisée.

Un enfant dont l’ancêtre est masqué est masqué, même si une règle `show` le cible.
Une action `show` ne remonte jamais la visibilité d’un parent.

### 8.6 Sources fiables et absence de cascades

Dans la première version, une question ciblée par `set_value` ou `copy_value` est
dite **contrôlable**, y compris si la règle est actuellement désactivée. Une
question est dite **masquable** si elle est ciblée par `show`/`hide` ou si sa page
ou sa section est ciblée par une de ces actions, y compris dans une règle
désactivée.

Aucune condition ne peut lire une question contrôlable ou masquable. Toutes les
questions lues par des conditions sont donc toujours visibles et non calculées.
Cette interdiction empêche un client de soumettre une valeur dans une question
invisible afin d’influencer une autre règle avant que cette valeur soit effacée.

La source de `copy_value` doit elle aussi être non contrôlable et non masquable.
Elle copie donc une réponse initiale visible, jamais le résultat d’une autre action
ou la valeur falsifiée d’une question cachée.

Ces restrictions sont vérifiées à la publication. Elles évitent les dépendances
circulaires, les points fixes et les différences d’ordre d’exécution. Elles pourront
être levées uniquement par une conception de graphe topologique avec tests de
cycles et une sémantique des réponses effectives ; ne pas la remplacer par une
boucle « jusqu’à stabilisation ».

Toutes les conditions sont donc évaluées sur les réponses normalisées initiales de
questions toujours visibles. Les valeurs contrôlées et la visibilité sont ensuite
calculées en une passe déterministe.

### 8.7 Valeurs contrôlées

- Une question dont une règle de valeur est active devient contrôlée et non
  éditable dans l’interface ; le renderer affiche sa valeur calculée.
- Le serveur ignore toute valeur cliente concurrente et recalcule cette valeur.
- La valeur littérale ou copiée doit respecter le type, les options et les bornes
  de la cible ; sinon la soumission est refusée et le brouillon ne peut pas être
  publié si l’incompatibilité est statique.
- `copy_value` exige des types compatibles et une source non contrôlable/non
  masquable, vérifiés à la publication.
- Un champ caché de source `fixed` ou `context` ne peut être ciblé par aucune action
  de valeur. Seul un champ caché déclaré `controlled` accepte `set_value` ou
  `copy_value`.
- Une question contrôlée n’est pas nécessairement visible.
- Une question ordinaire finalement masquée a sa valeur persistée à `null`, même
  si une règle lui avait affecté une valeur.

### 8.8 Parité PHP / Vue

Les deux moteurs consomment les mêmes fixtures JSON contenant :

- version ou extrait de questions ;
- réponses initiales ;
- visibilité attendue ;
- valeurs contrôlées attendues ;
- valeurs finales attendues ;
- erreurs éventuelles.

Les tests couvrent notamment `0`, `false`, `'0'`, `null`, liste vide, accents,
casse, dates, nombres, ordre des règles, ancêtre masqué, cible supprimée et
tentative de falsification côté client.

---

## 9. Évaluation

### 9.1 Terminologie et principes

Le mot retenu est **confiance**, pas fiabilité. Une option « Ne sais pas » peut
avoir un score de `0` et une confiance de `0`, tandis que « Pas du tout » peut
avoir un score de `0` et une confiance de `1`.

Tous les calculs internes utilisent des nombres entre `0` et `1`. L’affichage sur
20, 100 ou toute autre échelle est une multiplication de présentation, jamais une
seconde formule.

Une version possède au plus une échelle standard d’évaluation. Les questions
`form.question.evaluation` partagent cette échelle ; les surcharges d’options par
question sont reportées. `evaluation=null` est interdit dès qu’une question de ce
type existe. Sinon, chaque `axis_id` doit référencer un axe déclaré et chaque
`option_id` une option déclarée.

### 9.2 Définition

```json
{
  "axes": [
    {
      "id": "autonomy",
      "label": "Autonomie",
      "coefficient": 2
    },
    {
      "id": "communication",
      "label": "Communication",
      "coefficient": 1
    }
  ],
  "options": [
    {
      "id": "unknown",
      "label": "Ne sais pas",
      "score": 0,
      "confidence": 0
    },
    {
      "id": "not_at_all",
      "label": "Pas du tout",
      "score": 0,
      "confidence": 1
    },
    {
      "id": "partly",
      "label": "Un peu",
      "score": 0.5,
      "confidence": 1
    },
    {
      "id": "fully",
      "label": "Tout à fait",
      "score": 1,
      "confidence": 1
    }
  ]
}
```

Pour chaque option, `score` et `confidence` sont des nombres finis compris entre
`0` et `1` inclus. Toute valeur hors de cette borne est refusée. Les IDs d’axes et
d’options sont uniques dans leur liste respective et au moins une option existe
dès qu’une question d’évaluation est présente.

Coefficients :

- nombres finis positifs ou nuls ;
- valeur maximale 100 000 pour éviter les débordements ;
- la somme des coefficients ne doit pas être nulle pour produire un score ;
- aucune normalisation en pourcentage n’est stockée : les poids sont relatifs.

### 9.3 Question d’évaluation

```json
{
  "id": "6cf58f2f-77be-4dbb-8785-9b172046b96d",
  "kind": "question",
  "type": "form.question.evaluation",
  "label": "Je sais utiliser l’outil",
  "required": true,
  "config": {
    "axis_id": "autonomy",
    "coefficient": 2,
    "hidden_policy": {
      "coefficient": 0,
      "answer": {
        "mode": "fixed",
        "option_id": "unknown"
      }
    }
  }
}
```

Une question d’évaluation visible est toujours obligatoire : `required=true` est
imposé. L’option « Ne sais pas » ou une option équivalente exprime l’incertitude
sans introduire un troisième état de calcul.

Sa réponse est l’ID d’une option standard, jamais directement un score fourni par
le client.

### 9.4 Politique de masquage

`hidden_policy` contient :

- `coefficient` : poids effectif lorsque la question est masquée ;
- `answer.mode = fixed` : utiliser `option_id` ;
- `answer.mode = inherit` : hériter de `question_id`, explicitement configuré.

Exemple d’héritage :

```json
{
  "coefficient": 1,
  "answer": {
    "mode": "inherit",
    "question_id": "0b5bc8a7-9913-42ea-bfe4-e80f37de53a1"
  }
}
```

Règles :

- le parent est explicitement désigné ; ne pas le déduire de la règle active ;
- le parent doit être une question d’évaluation de la même version ;
- l’héritage utilise la réponse effective du parent, y compris sa propre politique
  de masquage ;
- les chaînes sont résolues récursivement ; self-référence et cycles sont refusés à
  la publication ;
- le parent ne doit pas être supprimé sans corriger la politique ;
- une question masquée avec coefficient `0` est ignorée dans les sommes ;
- la politique de masquage ne s’applique pas à une question visible.

### 9.5 Calcul d’un axe

Pour chaque question de l’axe, déterminer :

- `w_i` : coefficient visible ou coefficient de masquage ;
- `s_i` : score de l’option effective ;
- `c_i` : confiance de l’option effective.

Si `Σw_i > 0` :

```text
axis_score      = Σ(w_i × s_i) / Σw_i
axis_confidence = Σ(w_i × c_i) / Σw_i
axis_adjusted   = axis_score × axis_confidence
```

Si `Σw_i = 0`, les trois valeurs sont `null`. Un axe non évalué n’est pas un axe
à score zéro.

### 9.6 Score global

Pour chaque axe disposant d’un `axis_adjusted` non nul et d’un coefficient d’axe
strictement positif :

```text
global_score = Σ(axis_coefficient × axis_adjusted)
               / Σ(axis_coefficient)
```

Les axes nuls sont exclus du numérateur et du dénominateur. Si aucun axe n’est
éligible, `global_score = null`.

Aucun arrondi intermédiaire n’est appliqué. Les comparaisons de tests utilisent
une tolérance numérique, pas une égalité de flottants formatés.

### 9.7 Exemple de référence

Axe A, coefficient d’axe 2 :

- Q1, poids 2 : score 1, confiance 1 ;
- Q2, poids 1 : score 0, confiance 0.

```text
score A      = (2×1 + 1×0) / 3 = 2/3
confiance A  = (2×1 + 1×0) / 3 = 2/3
ajusté A     = 2/3 × 2/3 = 4/9
```

Axe B, coefficient d’axe 1 : Q3, poids 1, score 0,5 et confiance 1.

```text
ajusté B = 0,5
score global = (2 × 4/9 + 1 × 0,5) / 3 = 25/54 ≈ 0,462963
```

Sur 100, l’affichage est environ `46,30`. Cet exemple confirme que l’option de
confiance nulle intervient à la fois dans le score moyen et dans la confiance,
conformément au modèle retenu.

### 9.8 Instantané persisté

```json
{
  "algorithm_version": 1,
  "axes": {
    "autonomy": {
      "score": 0.6666666666666666,
      "confidence": 0.6666666666666666,
      "adjusted_score": 0.4444444444444444,
      "question_weight_sum": 3,
      "axis_coefficient": 2
    },
    "communication": {
      "score": 0.5,
      "confidence": 1,
      "adjusted_score": 0.5,
      "question_weight_sum": 1,
      "axis_coefficient": 1
    }
  },
  "global": {
    "score": 0.4629629629629629,
    "axis_coefficient_sum": 3
  }
}
```

Le snapshot contient les IDs, valeurs et version d’algorithme, pas les libellés.
Le libellé est retrouvé dans la version liée. Le futur radar consommera ce snapshot
et la même version, sans recalcul silencieux.

L’instantané est recalculé :

- à la première soumission ;
- à chaque modification d’une réponse ;
- lors d’une migration `migrate`.

Il n’est pas recalculé lorsque les réponses restent sur l’ancienne version.

---

## 10. Runtime de saisie et soumission

### 10.1 Modes du renderer

Le composant réutilisable accepte quatre modes :

| Mode | Comportement |
| --- | --- |
| `create` | Valeurs initiales, saisie et soumission ; l’hôte décide si une réponse est persistée avant la soumission. |
| `edit` | Charge une réponse autorisée, permet sa modification et recalcule l’évaluation. |
| `preview` | Mêmes rendus et règles, mais aucun appel réel de soumission, captcha ou automatisation. |
| `readonly` | Affichage des valeurs et résultats sans contrôle éditable. |

Le renderer ne reçoit jamais une ACL du client comme preuve. Les boutons et modes
améliorent l’UI ; le WF refait tous les contrôles.

### 10.2 Navigation

- La première page effectivement visible est affichée à l’ouverture.
- « Suivant » valide côté client les questions visibles de la page courante avant
  de continuer.
- « Précédent » conserve les valeurs et n’est pas bloqué par une obligation de la
  page courante.
- Les pages masquées sont ignorées.
- Si la page courante devient masquée, le renderer choisit la page visible
  précédente la plus proche, sinon la première page visible.
- La dernière page structurelle et, s’il existe, le bouton de soumission
  respectent l’invariant de la section 6.8 : une page finale visible est
  toujours déterminée.
- La soumission valide toutes les questions visibles de toutes les pages, pas
  seulement la page courante.
- Le serveur recalcule intégralement la navigation logique et les obligations.

### 10.3 Initialisation des réponses

Ordre serveur :

1. charger la version autorisée ;
2. construire le contexte fiable : Space, langue, fuseau, utilisateur de session,
   hôte et valeurs initiales déclarées par l’hôte ;
3. préparer les options dynamiques éventuelles ;
4. appliquer les défauts de la version ;
5. appliquer les valeurs d’une réponse existante autorisée ;
6. réinjecter les valeurs cachées de contexte côté serveur ;
7. projeter les textes localisés ;
8. retirer toute configuration secrète ou callback ;
9. produire la projection publique.

La définition projetée est une donnée de présentation. Elle n’est jamais acceptée
comme définition de confiance lors du POST.

### 10.4 Normalisation d’un POST

Le WF :

1. vérifie CSRF, taille du payload, jeton de soumission et captcha éventuel ;
2. recharge formulaire, version, hôte et Space réel ;
3. vérifie publication, état actif, authentification et cardinalité éventuelle ;
4. reconstruit les options dynamiques ;
5. refuse toute clé de réponse inconnue ;
6. normalise les valeurs selon les types serveur ;
7. calcule conditions, valeurs contrôlées et visibilité ;
8. met à `null` les questions ordinaires masquées ;
9. valide les questions visibles et les règles de type ;
10. calcule l’évaluation ;
11. consomme atomiquement le captcha éventuel, puis persiste la réponse et son
    binding dans la même transaction ;
12. émet les événements d’automatisation configurés ;
13. retourne un succès sans renvoyer les réponses sensibles.

Avant l’étape 11, la vérification du captcha contrôle sa signature, son contexte,
son expiration, sa difficulté et l’absence de consommation, sans le consommer.
Toute exception technique après la consommation annule celle-ci avec la réponse.

Le payload est limité à 512 Kio avant décodage, hors amélioration future explicitement
validée. Les limites de chaque type restent appliquées après décodage.

### 10.5 Erreurs de validation

Format destiné à l’interface :

```json
{
  "question_uuid": [
    "required",
    "invalid_option"
  ]
}
```

Le contrôleur retourne ces erreurs dans une `ApiResponse` HTTP 422 avec
`submitted=false`, plutôt qu’une `ExceptionResponse` : il s’agit d’un résultat de
validation attendu et la transaction ne doit contenir aucune écriture de réponse.
Les refus CSRF, ACL, jeton invalide ou captcha invalide suivent leurs réponses de
sécurité normales.

Le client traduit les codes stables avec ses messages localisés. Les détails de
SQL, exceptions, fournisseurs distants et scénarios ne sont jamais renvoyés comme
messages publics.

En cas d’erreur de validation, la réponse n’est pas marquée `submitted`, aucune
automatisation de succès n’est émise, le jeton de soumission reste utilisable et
le challenge PoW n’est pas consommé. Le client peut donc corriger sa saisie avec
le même challenge tant qu’il n’a pas expiré.

### 10.6 Brouillons et modifications

- Le composant de page public crée directement une réponse `submitted` ; il ne
  crée pas de brouillon SQL à chaque frappe.
- Une extension hôte peut créer une `FormResponse` `draft`, puis appeler la
  soumission depuis son propre WF.
- Une réponse soumise peut être modifiée si l’hôte ou la permission
  `RESPONSE_EDIT` l’autorise.
- Modifier une réponse soumise ne réémet pas `form.response.submitted` et ne
  change pas `submitted_at`.
- Un trigger `form.response.updated` n’est pas livré dans les premiers lots.

### 10.7 Jeton public et idempotence

Le composant de page fournit un jeton signé contenant uniquement :

- un ID aléatoire non devinable ;
- formulaire et version ;
- contexte de page ;
- expiration fixée à deux heures après sa création ;
- empreinte du contexte de session sans révéler son identifiant.

Le jeton est vérifié avec une clé dérivée du secret de configuration. Il ne
contient ni réponses ni données personnelles. Son hash est enregistré uniquement
lorsque la soumission réussit. L’unicité de `submission_token_hash` empêche les
doublons en cas de double clic ou retry réseau.

Un jeton expiré ou lié à une version qui n’est plus publiée est refusé ; le client
recharge la version courante. Le jeton ne donne aucun droit de lecture sur une
réponse. Son empreinte est aussi conservée dans `form_consumed_tokens` : après
la suppression d’une réponse, un jeton encore valide reste consommé et ne peut
pas recréer de réponse. Cette table ne contient aucune valeur de formulaire.

---

## 11. API PHP réutilisable par les extensions hôtes

### 11.1 Principe de sécurité

Les services publics de `plg_form` ne remplacent pas le WF de l’extension hôte.
L’hôte :

- possède le document ou contexte ;
- vérifie l’utilisateur et ses ACL ;
- appelle les services de préparation, validation et persistance ;
- fournit ses propres endpoints avec CSRF ;
- ne laisse pas le navigateur choisir un `space_id`, un propriétaire ou une
  permission.

Il ne faut pas créer un endpoint public générique
`/form/responses/{id}/update` utilisable par n’importe quelle extension ou page.

### 11.2 Services exposés

Les contrats sont dans `ExtensionApi/V1/Runtime`. La façade `FormServices`,
liée par `plg_form`, est résolue par
`getExtensionService(FormServices::class)`. Les adaptateurs V1 sont dans
`ExtensionApiAdapter/V1`, la logique interne dans `Runtime`, et le mapping ORM → DTO
dans `Mapper/V1`.

| Contrat | Responsabilité | Ce qu’il ne fait pas |
| --- | --- | --- |
| `FormServices` | Expose le runtime public, le moteur, le service de réponses et le lecteur de versions. | Ne vérifie ni ACL ni transaction. |
| `FormVersions` | Lit la version publiée courante et une version précise par identifiants. | Ne vérifie ni ACL ni cycle de vie. |
| `FormPublicRuntime` | Prépare une projection de version et les valeurs initiales pour un contexte fiable. | Ne décide pas de l’ACL et ne persiste pas une réponse. |
| `FormRuntimeEngine` | Normalise les réponses, applique les règles et valide selon une version. | Ne lit ni Request ni SQL. |
| `FormResponseService` | Crée/lit/modifie les réponses et bindings par identifiants, après autorisation du WF appelant. | N’accorde aucun droit, n’ouvre aucune transaction. |

`FormVersionContentProjector` reste un service interne utilisé par `FormPublicRuntime`.
`FormVersionView` porte le contenu, les identifiants, le Space et les statuts de
définition et de version ; `FormResponseView` porte les métadonnées de réponse,
les valeurs étant lues par `readAnswers(int $responseId)`. L’évaluation et les
autres services internes ne sont pas encore exposés par V1.
Les helpers de persistence restent internes tant qu’un contrat public n’est pas
nécessaire. Ne pas exposer les modèles ORM complets aux extensions : les services
publics reçoivent et retournent des DTO ou tableaux validés, pas un modèle ORM.
Les types cités par les signatures publiques sont placés dans `ExtensionApi`.

### 11.3 Séquence d’intégration création par un hôte

1. L’hôte charge son document et vérifie le droit de créer une réponse.
2. Il résout `FormServices` et lit la version publiée courante avec
   `versions()->publishedVersion($formId)`. Il vérifie que le `space_id` est
   autorisé, que la définition est active et que la version est publiée ; une
   version historique peut être lue avec `versions()->version($formId, $versionId)`
   si l’hôte l’autorise explicitement.
3. Il appelle `publicRuntime()->prepare($version->content, ...)` avec un contexte
   serveur.
4. Son frontend monte le renderer résolu par le registre et garde son propre store.
5. Au POST de l’hôte, son WF revérifie les droits et appelle
   `runtimeEngine()->normalize(...)`.
6. Il appelle `responses()->createSubmitted(...)` avec `$version->form_id`,
   `$version->version_id`, les valeurs validées et le binding.
7. La transaction reste celle du runner de la route hôte.

### 11.4 Séquence d’intégration modification

1. L’hôte retrouve le binding puis la réponse.
2. Il vérifie ses droits sur son document et sur la réponse.
3. Il lit `responses()->findById($responseId)`, puis `readAnswers($responseId)`.
4. Il charge la version exacte de la réponse avec
   `versions()->version($response->form_id, $response->version_id)`, pas
   automatiquement la dernière publiée.
5. Il valide la modification avec cette version.
6. Il met à jour réponses et snapshot d’évaluation via
   `responses()->updateAnswers($responseId, ...)`.
7. Il ne change pas la version sans la migration atomique prévue.

---

## 12. Extensibilité des types de question

### 12.1 Registre PHP dédié

Le registre appartient à `plg_form` et ne réutilise pas `FormFactory`.
L’interface de fournisseur expose :

```php
public function formOnRegisterQuestionTypes(
    FormQuestionTypes $registry
): void;
```

`plg_form` collecte les fournisseurs après le chargement de toutes les extensions
et avant l’enregistrement des routes. Une extension qui peut fonctionner sans
`plg_form` contrôle `isset($app->getExtensions()['plg_form'])` avant de charger sa
classe de fournisseur. Sa classe `Plugin` principale n’implémente pas directement
une interface potentiellement absente. Une extension dont la dépendance est
obligatoire doit documenter ce prérequis et présenter un diagnostic contrôlé,
jamais une erreur de classe PHP introuvable.

Une définition de type contient au minimum :

- ID qualifié ;
- propriétaire réel de l’extension ;
- libellé et catégorie pour l’éditeur ;
- schéma de configuration ;
- schéma de valeur ;
- classe de handler ;
- limites de taille et capacités : options, localisation, évaluation éventuelle.

Le handler porte les opérations :

```php
getDefaultConfig(): array
getDefaultAnswer(object $question): mixed
normalizeConfig(array $config): array
normalizeAnswer(mixed $answer, FormQuestionContext $context): mixed
validateAnswer(mixed $answer, FormQuestionContext $context): array
getPublicConfig(object $question, FormQuestionContext $context): array
```

Les signatures exactes peuvent être adaptées aux types PHP du projet, mais les
responsabilités doivent rester séparées. `validateAnswer` retourne des codes
stables et ne lève pas une ACL. Le contexte contient la question et le contenu de
version normalisés — pas les modèles ORM —, le mode
`create/edit/preview/readonly`, la locale et les données serveur explicitement
autorisées.

Le registre :

- refuse IDs invalides, collisions et classes non concrètes ;
- associe le propriétaire réel comme `PageComponentRegistry` ;
- n’exécute aucune requête métier pendant l’enregistrement ;
- n’accepte jamais une classe fournie dans le JSON ou par HTTP ;
- préserve les contenus dont un type devient indisponible.

### 12.2 Registres Vue dédiés

`@tycms/api/v1` doit exposer des fonctions distinctes du système technique :

```js
registerUserFormQuestionComponents(typeId, {
    editor,
    input,
    readonly,
})

resolveUserFormQuestionComponent(typeId, 'input')

registerUserFormRuntimeComponent('response-renderer', component)
resolveUserFormRuntimeComponent('response-renderer')
```

Règles :

- `typeId` correspond exactement à l’ID PHP ;
- les composants sont enregistrés sous identifiants logiques, jamais chemins
  d’import dynamiques ;
- les doublons sont refusés ;
- `editor` configure la question dans l’administration ;
- `input` émet `update:modelValue` et reçoit question, valeur, contexte et erreurs ;
- `readonly` ne doit pas simplement rendre un input actif avec un attribut
  `disabled` si cela expose une interaction ;
- le renderer de réponse peut être résolu par une extension installée sans import
  privé du Core ;
- si `plg_form` est désactivé, le resolver signale une indisponibilité contrôlée ;
  l’hôte vérifie aussi `conf.getExtensions()` et ne monte pas une racine vide ou une
  erreur JavaScript.

Les noms ne doivent pas être remplacés par `registerFormFieldComponent`, qui
appartient à l’autre système.

### 12.3 Type absent ou extension désactivée

- Le brouillon conserve le nœud et sa configuration brute validée structurellement.
- L’éditeur affiche un avertissement et interdit la publication tant que le type
  manque.
- Une ancienne version publiée reste consultable administrativement.
- Les anciennes réponses restent lisibles avec leurs valeurs brutes.
- Le renderer public ne substitue pas un autre type et ne supprime pas la question
  de la validation.
- Si le type requis est absent, les nouvelles soumissions de cette version sont
  refusées avec un message générique.

---

## 13. Composant de page « Formulaire utilisateur »

### 13.1 Contrat PHP

Classe cible : `Form\PageComponents\UserForm`.

- ID : `form.user-form` ;
- catégorie : « Formulaires » ;
- propriété principale : `form_id` ;
- aucune copie des questions dans le JSON de page ;
- aucune zone enfant dans les premiers lots ;
- aperçu/canevas inerte ;
- rendu public Vue en création seule.

Le contexte d’édition propose les formulaires publiés du même Space que la page.
Le WF de page revérifie la référence à la sauvegarde. Le rendu public relit la
version publiée actuelle ; il ne fige pas la version dans le document de page.

Une page déjà publiée pointe donc vers la version courante du formulaire. Les
réponses antérieures restent sur leur propre version.

### 13.2 Props publiques

Les props contiennent uniquement :

- ID public nécessaire à la soumission ;
- projection localisée de la version publiée ;
- options dynamiques autorisées ;
- valeurs initiales non sensibles ;
- jeton de soumission signé et expirant ;
- configuration captcha publique sans challenge préconsommé ;
- message de succès et libellés ;
- options générales (largeur, fond, couleur du texte) et comportement après
  soumission.

Elles ne contiennent ni réponses antérieures, ni secrets de scénario, ni données
de runs, ni configuration d’administration.

`render()` doit produire un conteneur non vide afin que `PageRenderer` ajoute
correctement la racine `data-page-vue`. Les modes `PREVIEW` et `CANVAS` ne montent
pas une soumission active et ne fournissent pas de jeton.

### 13.3 Soumission publique

Route cible : `POST /form/api/submissions`, API avec CSRF.

Entrées :

- jeton de soumission ;
- objet `answers` JSON ;
- preuve captcha si configurée.

Le contrôleur ne fait aucune règle métier. `WFFormSubmission` reconstruit tout le
contexte. La réponse HTTP de succès contient seulement :

```json
{
  "submitted": true,
  "message": "Merci, votre réponse a été enregistrée."
}
```

Le composant public applique ensuite `settings.after_submit` : afficher le
message, vider les champs, ou rediriger le navigateur vers le chemin interne
configuré. Le serveur ne redirige jamais lui-même et ne renvoie pas d’URL
externe.

Aucun ID séquentiel, aucune réponse à une question et aucun résultat d’automatisation
ne sont renvoyés par défaut. Une évaluation publique devra faire l’objet d’une
option et d’un contrat de confidentialité séparés.

---

## 14. Administration et interfaces Vue

### 14.1 Liste des formulaires

Fonctions :

- filtre par Space autorisé ;
- titre, présence d’un brouillon, version publiée, date de modification ;
- création, duplication, archivage ;
- accès à l’éditeur et aux réponses selon les permissions ;
- pagination serveur si le volume le nécessite.

La duplication d’un formulaire copie uniquement la version source dans un nouveau
brouillon, avec nouveaux IDs de définition/version. Elle ne copie jamais les
réponses. Les UUID internes peuvent être conservés dans la copie indépendante,
mais les références de scénarios sont revalidées pour le Space cible.

L’administration utilise les routes hash `/forms`, `/forms/{id}/edit` et
`/forms/{id}/responses`. Le garde-fou de navigation demande confirmation avant de
quitter un brouillon ou une modification de réponse non enregistrés.

### 14.2 Éditeur

Zones recommandées :

1. **Structure** : arbre Pages / Sections / Éléments, ajout, déplacement,
   duplication, suppression ;
2. **Propriétés** : inspecteur du nœud sélectionné, nom technique, options de
   présentation (largeur de colonne, taille, texte d’invite, lignes, disposition,
   classe CSS) ;
3. **Paramètres** : titre, authentification, cardinalité, messages, navigation,
   largeur maximale, couleur de fond, couleur du texte et comportement après
   soumission ;
4. **Conditions** : écran séparé de règles « SI / ALORS », ordre explicite ;
5. **Aperçu** : renderer réutilisable en mode `preview`, reflétant la largeur et
   les couleurs de la version.

L’onglet Conditions est actif. L’onglet Évaluation est retiré tant que le lot 4
est en standby.

L’éditeur affiche clairement brouillon, version publiée et modifications non
enregistrées. Il réutilise :

- `ctrl-s` pour enregistrer sans fermer ;
- `esc` pour fermer avec confirmation si le brouillon a changé ;
- modales d’attente, succès, erreur et confirmation communes ;
- stores Pinia pour API et état partagé ;
- `LocalizedTextField` pour les textes multilingues.

### 14.3 Accessibilité

- tout contrôle possède un label associé ;
- radio et cases multiples utilisent les regroupements sémantiques adaptés ;
- les erreurs sont reliées au champ et résumées sans divulguer de détail serveur ;
- navigation et règles ne dépendent pas uniquement de la couleur ;
- focus déplacé vers le titre de page lors d’un changement de page, sans piéger le
  clavier ;
- étoiles et slider restent utilisables au clavier ;
- les sections visibles ont une délimitation et un titre optionnel accessible.

### 14.4 Réponses

L’écran **Réponses** est accessible depuis la liste ou l’éditeur selon
`plg_form__RESPONSE_READ`. Il fournit :

- une liste paginée par formulaire, filtrée par statut et période ;
- le détail des valeurs, des libellés localisés et de la liaison d’hôte ;
- la modification selon `plg_form__RESPONSE_EDIT`, avec validation contre la
  version liée et conservation de `submitted_at` ;
- la suppression selon `plg_form__RESPONSE_DELETE`, avec suppression de la
  liaison dans la même transaction ;
- le refus de modifier une réponse ou une version évaluée tant que le lot
  Évaluation est en standby.

Le détail ne renvoie jamais les réponses par un endpoint public ni par un
identifiant numérique non autorisé. Les valeurs de texte riche sont purifiées
avant affichage.

### 14.5 Publication depuis l’UI

La boîte de publication présente le résultat de validation et force la migration
des réponses vers la nouvelle version. Elle affiche le rapport de précontrôle, les
pertes à confirmer et l’interdiction de poursuivre si une incompatibilité non
confirmée existe. La conservation n’est pas proposée à l’auteur ; elle reste
accessible par l’API comme voie technique de secours.

---

## 15. Permissions et ACL

Permissions natives :

| Permission | Usage | Prérequis |
| --- | --- | --- |
| `plg_form__VIEW` | Consulter les formulaires et versions du Space. | — |
| `plg_form__EDIT` | Créer et modifier les brouillons. | `VIEW` |
| `plg_form__PUBLISH` | Publier, archiver et choisir la migration des réponses. | `EDIT` |
| `plg_form__RESPONSE_READ` | Consulter les réponses du Space. | — |
| `plg_form__RESPONSE_EDIT` | Modifier une réponse. | `RESPONSE_READ` |
| `plg_form__RESPONSE_DELETE` | Supprimer une réponse selon le périmètre autorisé. | `RESPONSE_READ` |

Règles :

- les permissions sont globales au Space dans les premiers lots ; pas de seconde
  ACL d’instance spécifique aux formulaires ;
- ROOT reçoit les permissions par migration sans recevoir automatiquement les
  autres permissions d’autres extensions ;
- chaque WF contrôle le Space réel de la ressource, y compris en lecture ;
- `VIEW` est requis pour sélectionner un nouveau formulaire dans l’éditeur de page ;
- la sauvegarde d’une page ne donne pas le droit de créer ou publier un formulaire ;
- la création publique ne nécessite aucune permission administrative mais dépend
  des paramètres de la version ;
- la lecture/modification par une extension hôte dépend d’abord de ses ACL, puis de
  ses appels aux services autorisés ;
- les actions d’automatisation qui relisent des réponses exigent
  `RESPONSE_READ` sur le Space réel du formulaire.

---

## 16. Automatisation à la soumission

### 16.1 Déclencheur

ID : `form.response.submitted`.

Le formulaire déclare un seul `submission_scenario`, clé d’un scénario publié du
même Space et de ce trigger. L’éditeur réutilise l’endpoint `scenario-choices`
avec les ACL Automation et Form. Une valeur nulle signifie qu’aucune
automatisation n’est configurée et qu’aucun événement n’est émis.

L’émission utilise `AutomationTrigger::emit()` puis `drainEvent()` dans la
transaction de la route. Le scénario s’exécute donc de façon synchrone et son
résultat peut compléter le message de succès ou signaler une erreur. La réponse
reste valide si le scénario échoue ; l’erreur est affichée au visiteur. Les effets
externes déjà partis ne peuvent pas être annulés par un rollback. Ce n’est pas un
worker asynchrone garanti.

Les actions de cycle de vie et de réponse émettent aussi des événements métier
`form.definition.created`, `form.definition.published`,
`form.definition.archived`, `form.response.submitted`, `form.response.updated`
et `form.response.deleted`. Le cycle de vie vise `plg_form__VIEW` ; les réponses
visent `plg_form__RESPONSE_READ`. L’auteur de l’action n’est pas auto-notifié.
La charge utile ne contient que le Space, le titre d’administration et les IDs
techniques, jamais une valeur de réponse ou une donnée personnelle.

### 16.2 Payload minimal

```json
{
  "space_id": 2,
  "form_id": 14,
  "version_id": 37,
  "response_id": 1024,
  "locale": "fr",
  "owner_extension": "plg_form",
  "owner_type": "page-component",
  "owner_id": "page:28;node:uuid"
}
```

Le payload porte toujours `answers`, une map indexée par nom technique stable,
que le formulaire enregistre les réponses ou non. Ces valeurs sont conservées
dans l’événement, le run et les steps d’automatisation ; l’éditeur affiche cette
conséquence. Aucune adresse ni valeur de champ n’est ajoutée ailleurs dans le
payload.

Lorsque `settings.store_responses` vaut `false`, le formulaire ne crée aucune
ligne `form_responses` ni liaison. Le scénario utilise `$input->answers` de la
même façon. Les actions `form::getAnswer` et `form::getAnswers` restent
disponibles uniquement pour une réponse effectivement enregistrée.

Pour lire les valeurs, le scénario utilise des actions dédiées :

- `form::getAnswer(responseId, questionRef)` ;
- `form::getAnswers(responseId, questionRefs)`, limité à 50 références explicites ;
- `form::getEvaluation(responseId)` appartient au lot Évaluation, en standby.

Aucune action `getResponse` retournant indistinctement toutes les valeurs n’est
fournie dans les premiers lots.

Ces actions :

- valident leurs paramètres ;
- rechargent la ressource et son Space ;
- acceptent l’UUID de question ou son `technical_name` ;
- exigent la permission `RESPONSE_READ` avec le principal d’exécution ;
- excluent toute valeur secrète ;
- retournent des valeurs sûres et bornées pour le langage ;
- ne font pas de SQL dans le scénario.

Une lecture ciblée ou une valeur de `$input->answers` peut placer une donnée
personnelle dans la sortie ou les steps persistés du run. Le scénario ne demande
donc que les champs indispensables et suit la rétention Automation existante. Le
formulaire ne doit pas être présenté comme une garantie que les runs ne
contiendront aucune donnée personnelle.

### 16.3 Échecs et disponibilité

Le scénario est émis puis drainé dans la requête. Son échec n’annule pas la
réponse : le formulaire affiche l’erreur, mais la réponse et les écritures SQL
validées restent enregistrées. Les effets externes déjà partis ne peuvent pas être
annulés. L’interface ne doit pas annoncer que les actions externes ont réussi.

Si `plg_automation` est désactivé ou si aucun événement ne peut être émis, la
réponse reste valide et un log technique `FORM_AUTOMATION_UNAVAILABLE` est émis
avec Space et IDs techniques autorisés, sans contenu. Cette limite doit être visible
dans la documentation utilisateur.

Une future option « automatisation obligatoire et transactionnelle » ne doit pas
être simulée avec `emit()`. Elle demanderait une conception distincte, notamment
pour les effets externes non transactionnels.

---

## 17. Préparation dynamique de l’affichage

### 17.1 Besoin

Le formulaire peut sélectionner un scénario `display_scenario`, déclenché par
`form.display.prepare` à chaque affichage public. Il prépare les options d’une
question à choix, le contenu d’un élément texte, un libellé, une aide ou un
placeholder. Une liste dépendant d’une autre réponse demandera un contrat
ultérieur.

### 17.2 Exécution sans trace

La préparation est exécutée par `AutomationServices::runner()` :

- scénario publié, actif, associé au déclencheur et en mode Auteur ;
- actions pures ou de lecture uniquement ; toute écriture ou action externe est
  exclue à la compilation et refusée par le répartiteur de simulation ;
- aucun run, step, événement outbox, notification ou écriture SQL de suivi ;
- budgets réduits et budget temps coopératif ;
- cache en mémoire par version, locale, contexte d’hôte et visiteur ;
- `triggerNow()` et le dry-run administratif ne sont pas utilisés.

L’exécution utilise une session Auteur isolée, jamais la session du visiteur.
Toutes les actions pures ou de lecture sont autorisées, sans liste blanche : un
scénario peut donc exposer des données du Space dans les patches publics. Cette
capacité doit rester réservée aux administrateurs de confiance qui peuvent
sélectionner et publier le scénario. Aucune action d’écriture ou externe n’est
exécutée.

### 17.3 Entrée

```json
{
  "space_id": 2,
  "form_id": 14,
  "version_id": 37,
  "locale": "fr",
  "owner_extension": "plg_form",
  "owner_type": "page-component",
  "owner_id": "page:28;node:uuid",
  "visitor_user_id": null
}
```

Aucune réponse utilisateur n’est transmise.

### 17.4 Sortie

```json
{
  "patches": [
    {
      "target": "nom_technique",
      "kind": "options",
      "options": [
        { "value": "event_1", "label": "12 janvier 2027 à 18 h", "disabled": false }
      ]
    },
    { "target": "nom_technique", "kind": "label", "value": "Nouveau libellé" },
    { "target": "nom_technique", "kind": "help", "value": "Nouvelle aide" },
    { "target": "nom_technique", "kind": "placeholder", "value": "Nouvelle invite" },
    { "target": "UUID", "kind": "text", "value": "Texte préparé" }
  ]
}
```

`target` est soit l’UUID d’un élément, soit le `technical_name` d’une question ;
aucun préfixe n’est nécessaire. Bornes : 100 patches au plus. `options` accepte
0 à 100 options, valeurs uniques de 1 à 255 caractères, libellés simples de
200 caractères, `disabled` booléen.
`label`, `help` et `placeholder` sont des chaînes simples. `text` concerne un
élément statique et reste purifié si son type est HTML. Aucune cible inconnue,
aucune propriété arbitraire, aucun callback, URL ou HTML dans les libellés.

### 17.5 Application

Le serveur applique les patches à une **copie** du contenu : le stockage et le
hash de version ne changent pas. Les options préparées deviennent une source
statique sur cette copie. La projection et la validation de soumission utilisent
la même copie ; une option disparue entre l’affichage et la soumission est
refusée et le visiteur doit choisir une nouvelle valeur.

### 17.6 Échec de préparation

Si le scénario échoue, dépasse son budget ou retourne une sortie invalide :

- pas de champ libre ni d’options arbitraires ;
- formulaire indisponible avec un message générique ;
- diagnostic administratif selon les permissions ;
- log `FORM_PREPARATION_FAILED` ou `FORM_PREPARATION_INVALID`, sans contenu
  distant ni valeur de champ.

Aucun cache persistant ni « dernière bonne liste » n’est introduit.

---

## 18. Captcha de preuve de travail dans `plg_core`

### 18.1 Contrat général

`plg_core` fournit un contrat réutilisable de captcha et un premier fournisseur
PoW. `plg_form` consomme ce contrat sans connaître les détails cryptographiques.
Le module fonctionnel est placé sous `Core/Captcha`, avec uniquement ses contrats
publics dans `Core/ExtensionApi/V1/Captcha` : interface de fournisseur, challenge et
résultat de vérification. Le fournisseur PoW et sa persistance restent internes.

Opérations :

- créer un challenge pour un `purpose` et un contexte technique ;
- vérifier une réponse et consommer le challenge ;
- refuser expiration, mauvais contexte, difficulté invalide ou rejeu.

Le contrat doit rester assez petit pour accueillir ultérieurement un autre
fournisseur sans imposer sa présence.

### 18.2 Challenge PoW

Principe type Hashcash :

1. le serveur crée un ID aléatoire et un challenge aléatoire d’au moins 128 bits ;
2. il lie le challenge à `form-submission`, formulaire, version, contexte de page,
   session et expiration ;
3. il signe ces métadonnées avec HMAC et conserve le minimum nécessaire à
   l’anti-rejeu ;
4. le navigateur calcule dans un Web Worker un nonce tel que
   `SHA-256(challenge + ":" + nonce)` possède le nombre requis de bits initiaux à
   zéro ;
5. le serveur revérifie le hash, toutes les liaisons et l’usage unique.

Le challenge est transmis en base64url ASCII et le nonce en décimal ASCII sans
zéro initial, sauf la valeur `0`. Le hash porte sur les octets ASCII exacts de la
chaîne `challenge + ":" + nonce`. Le contrôle des bits initiaux couvre aussi les
bits partiels du dernier octet lorsque la difficulté n’est pas un multiple de 8.
Le challenge expire après 10 minutes.

Difficulté initiale proposée : 18 bits, configurable par code/config autorisée dans
une borne de 12 à 24 bits. Elle doit être mesurée sur appareils modestes ; elle ne
constitue pas une preuve d’humanité.

Le calcul ne doit pas bloquer le thread principal. Le Worker n’embarque aucune
dépendance externe et ne reçoit que challenge et difficulté.

### 18.3 Routes et consommation

- `POST /core/api/captcha/pow/challenge` pour créer un challenge, avec CSRF ;
- `POST /form/api/submissions` pour vérifier et consommer, avec CSRF.

Ne pas créer de challenge dans `PageComponent::render()` ou `getPublicProps()` :
ces méthodes ne doivent pas produire de mutation.

Le challenge est consommé uniquement lorsque toutes les validations métier ont
réussi et que la réponse est prête à être persistée. Une erreur de saisie ne le
consomme pas. Une exception technique annule sa consommation avec la transaction.
Deux soumissions concurrentes valides ne peuvent cependant pas aboutir avec le même
challenge.

La consommation utilise une requête atomique du type
`UPDATE ... WHERE id = ... AND consumed_at IS NULL`, immédiatement avant
l’insertion de la réponse et dans la même transaction. Si cette mise à jour ne
modifie aucune ligne, la soumission est refusée et le client demande un nouveau
challenge.

### 18.4 Limitation de débit complémentaire

Le PoW ne remplace pas l’anti-abus. La soumission publique doit aussi appliquer :

- taille maximale du corps et des champs ;
- expiration et unicité du jeton de soumission ;
- limitation des créations de challenges et tentatives par formulaire et par
  empreinte d’IP sur une fenêtre courte ;
- stockage d’une empreinte HMAC expirante, pas de l’IP brute ;
- refus générique sans détail permettant d’optimiser une attaque ;
- logs techniques bornés sans adresse, réponse ou contenu.

Les seuils initiaux sont 30 challenges et 10 tentatives de soumission par
formulaire et par empreinte d’IP sur 10 minutes. Ils sont centralisés dans une
configuration serveur bornée, pas éditables par page. Les utilisateurs derrière un
même réseau peuvent partager cette limite ; elle devra être ajustée si un cas réel
le demande.

L’adresse utilisée vient du contexte HTTP fiable du framework. Un en-tête
`X-Forwarded-For` ou équivalent n’est jamais pris en compte sans configuration
explicite de proxy de confiance. L’empreinte incorpore la fenêtre temporelle pour
éviter une corrélation durable, et les compteurs expirent avec elle. Les erreurs
de validation attendues sont renvoyées comme réponses API normales afin que les
compteurs techniques ne dépendent pas d’un rollback d’`ExceptionResponse`.

---

## 19. Sécurité et confidentialité

### 19.1 Entrées non fiables

Sont toujours non fiables :

- IDs de formulaire, version, réponse, page ou document reçus par HTTP ;
- `space_id`, utilisateur, rôle, permission et contexte hôte ;
- définition JSON, types de question et options renvoyés par le navigateur ;
- champs cachés ;
- valeurs contrôlées ou visibilité calculées par Vue ;
- clés de scénario et sorties d’automatisation ;
- réponses PoW.

Le serveur recharge les ressources et recalcule toutes les décisions.

### 19.2 HTML et rendu

- HTML statique et message de succès purifiés à l’enregistrement du brouillon
  et avant projection ;
- texte riche de réponse purifié avant persistance ;
- libellés et aides ordinaires rendus comme texte ;
- aucun `v-html` sur une option, un message d’erreur ou une réponse brute ;
- URLs validées par type et échappées ;
- aucun style inline dans `ui` ; une seule classe CSS validée, appliquée au
  conteneur de l’élément ;
- aucun iframe vidéo arbitraire.

### 19.3 CSRF, transactions et rejouement

- tous les POST d’API utilisent le CSRF commun ;
- le runner porte la transaction ;
- un helper n’ouvre pas sa propre transaction ;
- la réponse et les événements outbox sont atomiques ;
- les effets après commit ne sont pas annoncés comme transactionnels ;
- jetons de soumission et challenges sont à usage unique ;
- les doubles clics ne créent pas de doublons.

### 19.4 Données personnelles

- pas de réponses dans les logs applicatifs ;
- pas de réponses dans le payload Automation ;
- pas de profil utilisateur complet transmis aux scénarios de préparation ;
- pas de réponse publique relisible par ID ;
- pas de secret dans les props Vue ;
- pas de purge automatique des réponses sans future politique de rétention validée.

Codes de logs proposés :

- `FORM_AUTOMATION_UNAVAILABLE` ;
- `FORM_OPTIONS_PREPARATION_FAILED` ;
- `FORM_CAPTCHA_UNAVAILABLE` ;
- `FORM_SUBMISSION_THROTTLED`.

Les incompatibilités de migration et les types absents sont présentés dans le
diagnostic administratif, sans devenir des logs répétitifs. Les validations
ordinaires ne produisent pas de log. Ne jamais journaliser le JSON d’une version ou
d’une réponse.

### 19.5 Désactivation d’un fournisseur

La désactivation de `plg_form` retire ses routes : les composants publics ne doivent
pas exposer une réponse ou une erreur technique. La désactivation d’un type de
question suit la section 12.3. La désactivation de `plg_automation` ne supprime
aucune réponse mais désactive les post-traitements et préparations associés ; une
version nécessitant des options dynamiques devient indisponible au lieu de
présenter une liste falsifiée.

---

## 20. API d’administration indicatives

Les noms exacts peuvent suivre les conventions du contrôleur, mais les
responsabilités et contrôles restent obligatoires.

| Route | Action |
| --- | --- |
| `GET /administrator/api/forms` | Liste filtrée par Space et droits. |
| `POST /administrator/api/forms` | Création définition + premier brouillon. |
| `GET /administrator/api/forms/{id}` | Lecture autorisée de la définition et du brouillon demandé. |
| `POST /administrator/api/forms/{id}/draft` | Sauvegarde du brouillon validé structurellement. |
| `POST /administrator/api/forms/{id}/draft/from-published` | Création d’un brouillon depuis la version publiée. |
| `POST /administrator/api/forms/{id}/publish/preflight` | Validation et rapport de migration sans écriture métier. |
| `POST /administrator/api/forms/{id}/publish` | Publication `keep` ou `migrate` atomique. |
| `POST /administrator/api/forms/{id}/archive` | Archivage sans suppression des données. |
| `GET /administrator/api/forms/{id}/responses` | Liste avec `RESPONSE_READ`. |
| `GET /administrator/api/form-responses/{id}` | Lecture avec `RESPONSE_READ` et Space réel. |
| `POST /administrator/api/form-responses/{id}` | Modification avec `RESPONSE_EDIT` et validation de la version liée. |
| `POST /administrator/api/form-responses/{id}/delete` | Suppression avec `RESPONSE_DELETE`, liaison comprise. |

Un endpoint de preflight annoncé « sans écriture métier » ne doit pas préempter un
jeton, consommer un captcha ou écrire une migration. Les lectures de verrouillage
nécessaires à la publication réelle sont refaites dans la transaction de
publication.

---

## 21. Stratégie de tests

### 21.1 Tests purs PHP

- validateur de contenu : formes valides, propriétés inconnues, doublons, bornes ;
- chaque type natif : défaut, normalisation, succès, refus, taille ;
- champ caché : impossibilité de choisir une valeur cliente ;
- conditions : opérateurs, vide, ordre, ancêtres, actions, dépendances interdites ;
- évaluation : coefficients, confiance, axes nuls, global, héritage et cycles ;
- migration : compatibilités, rejet atomique, nouvelle obligation, suppression
  confirmée, brouillon incomplet ;
- jeton public : signature, expiration, contexte, rejeu ;
- PoW : bits initiaux, nonce invalide, expiration, contexte et consommation
  concurrente ;
- résultats d’automatisation : sortie d’options valide et chaque forme de refus.

### 21.2 Fixtures partagées PHP / JavaScript

Un même jeu JSON teste conditions et évaluation dans les deux langages. Les
fixtures ne contiennent aucune donnée personnelle réelle. Elles couvrent aussi les
cas où Vue affiche une chose mais PHP doit recalculer un autre résultat après
falsification.

### 21.3 Tests d’intégration ciblés

Sur base dédiée uniquement :

- migration initiale et migration depuis la version précédemment livrée ;
- ACL sur Space réel et absence de fuite inter-Space ;
- publication et immutabilité ;
- conservation/migration des réponses ;
- concurrence de double soumission ;
- consommation PoW unique ;
- réponse et binding d’une extension hôte ;
- événement outbox et absence de réponses dans son payload ;
- absence de run/step pendant une préparation d’options ;
- fournisseur de type absent et extension désactivée.

### 21.4 Tests frontend et build

- tests Node du moteur de conditions et de l’évaluation ;
- tests du registre de types et des refus de doublons ;
- tests de navigation : pages masquées, retour, page courante masquée ;
- build Vite après modification frontend ;
- pas de test navigateur complexe sans besoin.

### 21.5 Essais manuels proposés au mainteneur

- création et organisation d’un formulaire dans l’éditeur ;
- réouverture d’un brouillon et confirmation de fermeture ;
- publication avec choix `keep` puis `migrate` ;
- formulaire public sur mobile et au clavier ;
- message d’erreur de validation et réutilisation du challenge PoW non expiré ;
- intégration fictive dans un document hôte ;
- affichage d’un résultat d’évaluation et vérification des coefficients.

---

## 22. Découpage en lots

Chaque lot doit laisser le dépôt cohérent. Une fonction non livrée n’est pas
présentée dans l’UI comme disponible.

### Lot 1 — Socle vertical et contrats d’extension

Contenu :

- chargement `plg_form`, migration, tables et permissions ;
- définition, versions brouillon/publiées et réponses ;
- validateur de contenu et projection localisée ;
- registres PHP/Vue des types et du renderer ;
- types statiques texte/titre/séparateur ;
- questions text, textarea, email, number, select, radio, checkbox ;
- éditeur Structure minimal et aperçu ;
- renderer create/edit/preview/readonly avec navigation sans conditions ;
- composant de page en création seule, jeton public anti-rejeu et limitation de
  débit minimale ;
- services PHP d’intégration hôte et bindings ;
- publication `keep` uniquement ;
- tests du cycle vertical et de sécurité.

Exclusions :

- migration `migrate`, conditions, évaluation, automatisations et captcha ;
- options dynamiques ;
- types spécialisés non listés.

Critère d’acceptation : un formulaire publié peut être rempli sur une page, une
réponse est liée à sa version, et une fixture d’extension tierce déclare un type
sans modifier le Core. Le jeton public, la limitation de taille et la limitation de
débit minimale font partie de ce socle. Sans le PoW du lot 2, cette tranche reste
une base de développement et ne doit pas être présentée comme un formulaire
anonyme durci pour la production.

### Lot 2 — Catalogue natif et PoW

Contenu :

- tous les éléments statiques natifs ;
- téléphone, URL, caché, date/heure, légal, riche, notation, slider, couleur,
  pays ;
- élément captcha et bouton technique final ;
- contrat Core PoW, Worker, anti-rejeu et limitation de débit ;
- durcissement des payloads et erreurs.

Exclusion : mot de passe.

Critère d’acceptation : chaque type possède ses tests entrée/sortie/refus et aucun
captcha ne peut être rejoué.

### Lot 3 — Conditions et migration des réponses

Contenu :

- écran Conditions ;
- moteur PHP/Vue et fixtures partagées ;
- actions show/hide/set/copy ;
- navigation avec pages et sections masquées ;
- publication `migrate`, précontrôle, confirmations et atomicité ;
- tests de falsification client.

Critère d’acceptation : PHP ignore toute visibilité ou valeur contrôlée falsifiée,
et une incompatibilité ne migre aucune réponse.

### Lot 4 — Évaluation

**Statut : en standby. L’onglet Évaluation est retiré de l’éditeur ; la
migration d’une version évaluée reste refusée jusqu’à la reprise du lot.**

Contenu :

- axes, options standard et coefficients ;
- question d’évaluation ;
- politiques de masquage et héritage explicite ;
- calculs score/confiance/ajusté/global ;
- snapshot persisté et projection publique pour extension hôte ;
- tests de l’exemple normatif et des cas nuls.

Exclusion : radar graphique.

Critère d’acceptation : les résultats sont identiques en PHP et Vue et une ancienne
réponse conserve son résultat tant qu’elle n’est pas migrée ou modifiée.

### Lot 5 — Automatisations

Contenu :

- trigger `form.response.submitted` et actions de lecture autorisées ;
- sélection d’un scénario dans l’éditeur ;
- préparation d’options en lecture seule sans persistance ;
- allowlist, budgets et validation des sorties ;
- comportements d’indisponibilité et logs sans contenu.

Critère d’acceptation : aucune préparation publique ne crée de run/step/outbox et
aucune réponse n’est copiée dans le payload de soumission.

Statut : **livré**. Le scénario de soumission est unique, synchrone et peut
afficher un message ou une erreur. Un formulaire peut désactiver l'enregistrement
des réponses ; les valeurs passent alors dans `$input->answers` et sont conservées
par l'historique Automation. Le scénario d'affichage applique ses patches sur une
copie et ne crée aucune trace. `form::getEvaluation` reste reporté au lot 4.

### Lot 6 — Administration des réponses et durcissement

Contenu :

- liste, filtres et détail des réponses ;
- modification et suppression selon ACL ;
- intégration document hôte de démonstration ;
- revue confidentialité, volumes, migrations et accessibilité ;
- documentation utilisateur et guides techniques finaux.

Statut : **livré**. La liste des réponses est paginée et indexée, le détail et
la modification sont bornés par la version liée, la suppression retire la
liaison dans la même transaction. `form_consumed_tokens` conserve l’empreinte
SHA-256 des jetons après suppression d’une réponse : un jeton encore valide ne
peut pas recréer une réponse effacée. L’écran Réponses est navigable au clavier
et le document hôte de démonstration est décrit dans `Docs/EXTENSIONS.md`.

Les exports CSV, la rétention automatique et le radar ne sont ajoutés que s’ils
font l’objet d’un périmètre explicite avec le mainteneur. La purge des empreintes de
jetons expirées suivra la même règle de rétention explicite.

---

## 23. Checklist de revue avant de considérer un lot terminé

### Architecture

- [ ] Le code ne réutilise pas `FormRenderer` comme moteur utilisateur.
- [ ] Les WF contrôlent toutes les actions et lectures protégées.
- [ ] Les helpers portent SQL/ORM ; les moteurs purs restent sans HTTP/SQL.
- [ ] Les traits et services partagés suivent les conventions PHP 8.4 du projet.
- [ ] Les commentaires expliquent les étapes métier en français.

### Versions et réponses

- [ ] Une version publiée est immuable.
- [ ] Une réponse utilise toujours sa `version_id`.
- [ ] La migration est tout ou rien.
- [ ] Aucun mot de passe ou secret n’est persisté.
- [ ] Le snapshot d’évaluation porte `algorithm_version`.

### Conditions et évaluation

- [ ] PHP et Vue passent les mêmes fixtures.
- [ ] `0`, `false`, `'0'` ne sont pas considérés comme vides.
- [ ] Une question ordinaire masquée est stockée à `null`.
- [ ] Un héritage d’évaluation désigne explicitement son parent.
- [ ] Un dénominateur nul produit `null`, pas zéro.

### Sécurité

- [ ] CSRF sur tous les POST.
- [ ] Space réel relu côté WF.
- [ ] Aucun type, callback, chemin ou scénario arbitraire accepté du client.
- [ ] HTML purifié et textes échappés.
- [ ] Soumission et captcha à usage unique.
- [ ] Aucun contenu de réponse ou réponse distante brute dans les logs.

### Extensibilité

- [ ] Un type tiers possède un propriétaire réel et un ID qualifié.
- [ ] Les composants Vue tiers passent par des registres logiques.
- [ ] Une extension hôte conserve son WF et ses ACL.
- [ ] Un type absent ne provoque ni perte de données ni substitution silencieuse.

### Documentation et vérification

- [ ] Tests unitaires des succès et refus réellement exécutés.
- [ ] Tests d’intégration sur base dédiée si schéma/ACL/transaction.
- [ ] Build frontend si Vue/JS modifié.
- [ ] `git diff --check` et revue du diff.
- [ ] Guides techniques et état du projet mis à jour selon le lot.
- [ ] Les essais visuels restants sont explicitement confiés au mainteneur.

---

## 24. Résumé des décisions à ne pas réinterpréter

1. `FormResponse` est la donnée ; la soumission est l’action.
2. Le moteur technique `Form` / `FormRenderer` n’est pas réutilisé.
3. Les pages, sections, éléments, règles et évaluations sont dans le JSON d’une
   version.
4. Une version publiée est immuable ; les anciennes réponses gardent leur version.
5. La migration des réponses est complète ou annulée, jamais partielle.
6. Les conditions sont un arbre JSON borné, jamais un mini-langage.
7. PHP recalcule visibilité, valeurs contrôlées, validation et évaluation.
8. Le terme d’évaluation est « confiance » ; les calculs internes sont entre 0 et 1.
9. Une question masquée hérite d’un parent explicitement configuré.
10. Le type mot de passe est reporté.
11. La préparation Automation est en lecture seule et sans run persisté ;
    `triggerNow()` n’est pas utilisé à l’affichage.
12. Les événements de soumission contiennent des IDs, pas les réponses.
13. Le captcha initial est un PoW Core à usage unique, complété par une limitation
    de débit.
14. Une extension hôte garde ses endpoints et ses ACL ; aucun endpoint générique de
    modification publique n’est créé.
15. Les nouveaux types de question passent par des registres PHP/Vue dédiés et non
    par le registre des formulaires techniques.
