# Lot 09 — Rendus HTML, aperçus et contenus éditoriaux

Passage ciblé de détection terminé à la révision
`01308ea56cba0f693144e38b1ba8f4d33595f55f`. La comparaison avec
la révision de détection du lot 07 ne relève aucun changement sous
`src`. Le lot reste ouvert.

| Fiche | Observation statique | Limite de la preuve |
| --- | --- | --- |
| [SEC-056](../Findings/UnderReview/SEC-056.md) | Le contrôle du contenu SVG est absent lors d'un renommage vers ce type. | Prioritaire. Le risque navigateur dépend de la diffusion des fichiers statiques. |
| [SEC-057](../Findings/UnderReview/SEC-057.md) | Le validateur SVG ne contrôle pas les attributs de la racine par liste blanche et ne rejette pas explicitement les instructions XML. | Aucun effet navigateur établi. |
| [SEC-058](../Findings/UnderReview/SEC-058.md) | La liste des scénarios demande `VIEW`. La validation du document ne différencie pas ajout et conservation d'une référence. | La sortie et l'audience prévues du scénario déterminent l'impact. |
| [SEC-059](../Findings/UnderReview/SEC-059.md) | Les budgets des scénarios sont appliqués par composant, sans compteur agrégé de rendu. | Temps et concurrence non mesurés. |
| [SEC-060](../Findings/UnderReview/SEC-060.md) | Le CSS de la page publiée couvre aussi les nœuds masqués et peut révéler leurs URL d'images de fond. | Les médias sont publics par URL. Le contenu HTML masqué reste filtré. |

## Sources et rendus de pages

Le parcours `WFPage` → `PageHelper` impose ROOT pour le HTML de
type 1, avec purification au stockage et au rendu. Les documents
structurés de type 2 passent par le registre des composants à
l'entrée, notamment lors de la sauvegarde, du collage validé et
de l'aperçu. Le rendu s'appuie sur le contenu enregistré, avec une
normalisation dédiée, et omet les versions structurées antérieures
au format actuel. Les surcharges de traduction de `WFLanguage`
sont purifiées avant stockage.

`PageRenderer` filtre le statut en mode public et filtre les rôles,
langues et conteneurs dans le HTML public et l'aperçu fidèle. Le
canevas conserve volontairement l'accès éditorial aux nœuds
conditionnés par rôle. L'historique passe par la permission
`PAGE_READ` sur le Space réel et relit une version dans la page
demandée. Les propriétés des composants Vue publics sont
sérialisées en JSON puis échappées dans l'attribut HTML, et le
bootstrap du template encode les caractères de contexte HTML.

Les styles communs passent par des valeurs contrôlées. Le SCSS
d'auteur est enveloppé par le sélecteur de page et ses imports
utilisent le répertoire média du Space. L'analyse de la portée de
toutes les règles produites reste partielle. Le CSS publié n'applique
pas le filtre de visibilité du rendu HTML (SEC-060).

## Aperçus, shortcodes et SVG

- **Aperçu fidèle et fragments d'atelier.** Une iframe
  `sandbox="allow-scripts"` sans `allow-same-origin` contient
  le fragment PHP. Sa CSP limite scripts, connexions, formulaires
  et sources de médias. Le pont de mesure vérifie la fenêtre
  source, l'origine opaque, le jeton et la hauteur. Le canevas
  HTML direct utilise DOMPurify. La liste de fichiers réinjecte
  le HTML d'un renderer serveur et reste à compléter par la revue
  de chaque variante de présentation.
- **Shortcodes et Mermaid.** Les shortcodes interviennent après
  purification et protègent les attributs et certains sous-arbres
  avant la substitution. Les données utilisateur sont échappées.
  Le runtime Mermaid active `strict`, borne le texte et les arêtes
  et protège certains réglages de l'auteur. Il injecte le SVG de
  la bibliothèque dans le DOM. Les transitives embarquées, la
  conversion graphique et les cas navigateur restent à examiner.
- **SVG.** Les diagrammes rééditables sont vérifiés par
  `DrawioSvg` et rendus comme images. Le pont diagrams.net contrôle
  l'origine et la fenêtre. La chaîne des médias SVG publics
  présente deux écarts distincts de validation (SEC-056 et SEC-057).
  L'application des en-têtes statiques reste au lot 16.

## Scénarios, Form et restitutions administratives

Le composant HTML de scénario vérifie le Space, le déclencheur et
la version publiée. Il exécute sous le principal Auteur avec
les actions pures ou de lecture et purifie la chaîne HTML finale.
Cela laisse la sélection du scénario et la confidentialité de
sa sortie comme conditions de publication (SEC-058). Le coût
agrégé du rendu reste à borner (SEC-059).

Le service de préparation Form exécute aussi un scénario en
mode Auteur. Il applique à une copie des patches bornés, limite
les champs modifiables et purifie le texte lorsqu'il doit être
traité en HTML. Les options et textes préparés restent des
données restituées aux visiteurs. Le choix du scénario et les
données que les formulaires hébergés peuvent projeter restent
à rapprocher de [SEC-032](../Findings/UnderReview/SEC-032.md).

Les réponses riches et les rendus Markdown examinés passent
par DOMPurify, dont une liste de balises dédiée dans le Markdown
IA. Les modèles et corps d'e-mails sont affichés en iframe
sandboxée. Le journal des e-mails autorise les images distantes
selon son contrat documenté. La lecture statique ne vérifie pas
les chargements que le navigateur et la CSP du site autorisent
effectivement. Les autres rendus d'extensions et les journaux
restent partiellement couverts.

## Scripts JavaScript personnalisés

Relecture statique du commit `c05a8c6cc20c5e699de1171525fc5d4f1b2cb3b5`
sur `68192e7024f19b72e250b8cadb25588f1a33f9dd`. Le réglage
`plg_core.custom_js_directory` passe par les routes existantes de configuration
d'extension. `WFExtensions` applique ROOT à Core, sur le Space demandé, et le
POST de sauvegarde suit le CSRF du runner. Le helper relit la valeur de Core
pour le Space courant, après résolution de la route. Une valeur vide désactive
l'inclusion. [Guide frontend](../../../FRONTEND.md#scripts-publics-personnalisés) · [ACL de configuration](LOT-04.md#configuration-des-extensions)

| Surface | Détection statique |
| --- | --- |
| Sélection et fichiers | Chemin relatif borné à 200 octets, segments contrôlés. Le helper résout le dossier sous la racine publique, refuse les liens et contrôle que le dossier ne recouvre pas la racine des médias. Seuls les fichiers `.js` lisibles présents directement dans le dossier, hors liens et fichiers cachés, sont retenus. |
| Rendu | `IPageScriptProvider` et `MainTemplate::pageScriptTags()` insèrent les balises en fin de document. Les segments de l'URL sont encodés et l'attribut est échappé. Le paramètre de version dérive de la date de modification. Les scripts sont des ressources de même origine admises par `script-src 'self'`. |
| Frontière de publication | Le dossier est choisi par ROOT et géré sur le serveur. Toute personne capable d'écrire un fichier `.js` directement dans le dossier peut modifier le JavaScript servi. Le contrôle des médias compare à leur racine installée. Les racines de Space déjà résolues hors de cette racine relèvent de SEC-061. |
| Administration | L'exclusion cible le chemin `/administrator`. Le cas d'une entrée d'accueil qui change de type reste ouvert. [SEC-078](../Findings/UnderReview/SEC-078.md) |
| Distribution | La sélection du build inclut le helper Core et exclut le dossier `src/public/scripts` de l'exemple. L'Updater vise les assets de versions et du moteur. Un dossier indépendant comme `public/scripts` reste hors de ces cibles. [SEC-082](../Findings/UnderReview/SEC-082.md) |

L'exclusion d'une vue d'administration réduit la diffusion des scripts sur
cette vue. Les scripts retenus s'exécutent avec les droits de l'origine de la
page qui les charge. La protection des droits d'écriture du dossier et sa
diffusion statique restent des conditions de déploiement. Aucun
JavaScript ni contournement testé. Les tests existants ont été relus pour les
chemins, liens, médias, suffixes et l'encodage des URL. Ils ne couvrent pas la
décision de rendu sur une route de menu vers l'administration.
[Helper](../../../../src/releases/vdev/core_extensions/Core/Helper/Frontend/CustomScriptsHelper.php) · [Tests unitaires](../../../../src/tests/Unit/Plugins/Core/CustomScriptsHelperTest.php) · [Sélection de build](../../../../build/functions.php#L21)

## Contrôles et suite

Lecture statique du code et des protections documentées.
Aucun test applicatif, rendu navigateur, scénario ni appel
à la production n'a été exécuté. Les cinq fiches restent
**UnderReview**. SEC-056 est prioritaire pour la phase de
confirmation distincte, avec les conditions détaillées dans
la fiche. Le [point de reprise](CONTINUATION.md) décrit le
passage suivant.
